<?php
require_once __DIR__.'/material-value.php';
require_once dirname(__DIR__).'/database/adapter.php';
function cms_content_id($value): string {
    if (!is_string($value)||!preg_match('/^c-[a-f0-9]{32}$/D',$value)) throw new InvalidArgumentException('Invalid content identity.');
    return $value;
}
function cms_content_order_modes(): array {
    return cms_presentation_catalog()['order_modes'];
}
function cms_content_pin_ids($raw): array {
    if (!is_string($raw)) throw new InvalidArgumentException('Invalid pinned content.');
    $ids=[];
    foreach(preg_split('/[\s,]+/u',trim($raw),-1,PREG_SPLIT_NO_EMPTY) as $id) $ids[cms_content_id($id)]=true;
    return array_keys($ids);
}
function cms_content_order_config(array $input): array {
    $defaults=cms_collection_defaults();
    $order=$input['order']??$defaults['order'];$field=$input['sort_field']??$defaults['sort_field'];$pin=$input['pin']??'';
    if (!is_string($order)||!isset(cms_content_order_modes()[$order])||!is_string($field)||!is_string($pin))
        throw new InvalidArgumentException('Invalid content order.');
    if ($field!==''&&!preg_match('/^@p-[a-f0-9]{32}$/D',$field)) cms_material_field_key($field);
    if (str_starts_with($order,'field_')&&$field==='') throw new InvalidArgumentException('Select a sort field.');
    $pin=implode("\n",cms_content_pin_ids($pin));
    return ['order'=>$order,'sort_field'=>$field,'pin'=>$pin];
}
function cms_content_sort_field_valid(?array $field): bool {
    return $field!==null&&isset($field['archived'],$field['public'],$field['field_type'])
        &&in_array($field['archived'],[0,'0',false],true)&&in_array($field['public'],[1,'1',true],true)
        &&in_array($field['field_type'],['date','number'],true);
}
// Resolve shared sorting against any public, active binding of the same
// parameter. The correlated order clause still checks each result's binding.
function cms_content_sort_field(PDO $db,array $s): ?array {
    if (!str_starts_with($s['order'],'field_')) return null;
    $key=$s['sort_field'];
    // Only the sort field's declared kind and public/archived state are used.
    // Do not load an entire field dictionary and all unrelated choice options.
    if (!str_starts_with($key,'@'))
        return cms_query($db,'SELECT type_key,field_key,parameter_key,field_type,public,archived FROM core_content_fields WHERE type_key=? AND field_key=?',
            [cms_content_key($s['type']),cms_material_field_key($key)])->fetch()?:null;
    $sql="SELECT type_key,field_key,parameter_key,field_type,public,archived FROM core_content_fields WHERE parameter_key=? AND public=1 AND archived=0 AND field_type IN ('date','number')";
    $args=[cms_content_parameter_key(substr($key,1))];
    if ($s['type']!=='') {$sql.=' AND type_key=?';$args[]=$s['type'];}
    return cms_query($db,$sql.' LIMIT 1',$args)->fetch()?:null;
}
// Use the same recursive visibility rule as the topic itself. A reply beneath
// a moderated parent must not move that topic up the public index.
function cms_content_activity_order(): string {
    require_once __DIR__.'/content-discussion.php';
    $visible=cms_content_comment_tree(cms_content_comment_root('thread_id=e.entry_id'));
    $opening='coalesce(nullif(e.publish_at,0),e.created_at)';
    // Only a newer visible reply can change the opening timestamp. The
    // scalar aggregate is portable and the join retains the thread identity.
    $reply="(WITH RECURSIVE $visible SELECT max(r.created_at) FROM visible v JOIN core_content_entries r
        ON r.reply_no=v.id AND r.thread_id=v.entry_id WHERE r.created_at>$opening)";
    return "coalesce(CASE WHEN t.comments=1 THEN $reply END,$opening) DESC,e.created_at DESC,e.entry_id";
}
// Only fixed identifiers and SQL expressions; keys and pins are bound values.
// A revoked/archived sort field falls back to publication order, never leaks a private value.
function cms_content_order_clause(array $config,bool $localized,?array $field=null,?array $policy=null,?PDO $db=null): array {
    $c=cms_content_order_config($config);$args=[];
    if ($c['order']==='activity'&&isset($config['view'])) {
        require_once __DIR__.'/content-layout.php';
        if (!cms_content_output_enabled($config,$config['view'],'discussion',$policy)) $c['order']='newest';
    }
    $base=match($c['order']) {
        'activity'=>cms_content_activity_order(),
        'oldest'=>'e.publish_at,e.created_at,e.entry_id',
        'position'=>'e.position,e.entry_id',
        'title'=>($localized?cms_database_ascii_order_sql($db,'tr.title','e.title'):cms_database_ascii_order_sql($db,'e.title')).',e.entry_id',
        default=>'e.publish_at DESC,e.created_at DESC,e.entry_id'
    };
    $prefix='';
    $pins=cms_content_pin_ids($c['pin']);
    if (count($pins)===1) {$prefix='CASE WHEN e.entry_id=? THEN 0 ELSE 1 END,';$args[]=$pins[0];}
    elseif ($pins) {
        $prefix=cms_database_list_order_sql($db,'e.entry_id',count($pins)).',';
        $args[]=json_encode($pins,JSON_THROW_ON_ERROR);
    }
    if (str_starts_with($c['order'],'field_')&&cms_content_sort_field_valid($field)) {
        // Field type remains part of the authorization when combining selections
        // of different content types. NULL sorts last in either direction.
        $shared=str_starts_with($c['sort_field'],'@');
        $binding=$shared?'f.parameter_key':'f.field_key';
        $prefix.="(SELECT v.order_key FROM core_content_values v JOIN core_content_fields f USING(type_key,field_key)
            WHERE v.entry_id=e.entry_id AND v.type_key=e.type_key AND f.public=1 AND f.archived=0 AND ".$binding."=? AND f.field_type=?) ".
            ($c['order']==='field_asc'?'ASC':'DESC').' NULLS LAST,';
        $args[]=$shared?substr($c['sort_field'],1):$c['sort_field'];$args[]=$field['field_type'];
    }
    return [$prefix.$base,$args];
}
