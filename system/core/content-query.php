<?php
require_once __DIR__.'/content.php';

// A selection is data. Rendering mode and pagination never grant access.
// Each criterion uses fixed SQL and bound values.
function cms_content_selection(array $input): array {
    $type=$input['type']??'';$set=$input['set']??'';$order=$input['order']??'newest';
    if ($type!=='') cms_content_key($type);
    if ($set!=='') cms_content_key($set);
    if (!in_array($order,['newest','oldest','title'],true)) throw new InvalidArgumentException('Invalid order.');
    $filters=$input['filters']??null;
    if ($filters===null) {
        $raw=cms_plain_text($input['filter_text']??'',262144,true);$filters=[];
        foreach(preg_split('/\R/u',$raw,-1,PREG_SPLIT_NO_EMPTY) as $line) {
            $parts=explode('=',$line,2);
            if (count($parts)!==2) throw new InvalidArgumentException('Use field=value for each condition.');
            $key=cms_content_key(trim($parts[0]));
            if (isset($filters[$key])) throw new InvalidArgumentException('Duplicate field condition.');
            $filters[$key]=trim($parts[1]);
        }
    }
    if (!is_array($filters)||($filters&&$type==='')) throw new InvalidArgumentException('Field filters require a type.');
    foreach($filters as $key=>$value) {
        cms_content_key($key);cms_plain_text($value,16384);
    }
    ksort($filters,SORT_STRING);
    return compact('type','set','order','filters');
}
function cms_content_selection_scope(array $input): string {
    $s=cms_content_selection($input);unset($s['order']);
    return hash('sha256',json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function cms_content_predicate(PDO $db,array $selection,bool $public=true,?string $id=null): array {
    $s=cms_content_selection($selection);$args=[];$where=[];
    if ($public) {$where[]="t.enabled=1 AND e.state='published' AND e.publish_at<=?";$args[]=time();}
    if ($s['type']!=='') {$where[]='e.type_key=?';$args[]=$s['type'];}
    if ($s['set']!=='') {
        $where[]='EXISTS (WITH RECURSIVE tree(key) AS (
            SELECT set_key FROM core_content_sets WHERE set_key=?
            UNION SELECT c.set_key FROM core_content_sets c JOIN tree t ON c.parent_key=t.key
        ) SELECT 1 FROM core_content_members m JOIN tree t ON t.key=m.set_key WHERE m.entry_id=e.entry_id)';
        $args[]=$s['set'];
    }
    if ($id!==null) {$where[]='e.entry_id=?';$args[]=cms_content_id($id);}
    if ($s['filters']) {
        $fields=cms_content_fields($db,$s['type']);
        foreach($s['filters'] as $key=>$value) {
            $f=$fields[$key]??null;
            if (!$f||(int)$f['archived']||($public&&(!(int)$f['public']||!(int)$f['searchable']))) return ['0',[]];
            $value=cms_material_value($f['field_type'],$value);
            if ($value==='') return ['0',[]];
            $where[]='EXISTS (SELECT 1 FROM core_content_values v WHERE v.entry_id=e.entry_id AND v.type_key=e.type_key AND v.field_key=? AND v.value=?)';
            $args[]=$key;$args[]=$value;
        }
    }
    return [$where?implode(' AND ',$where):'1',$args];
}
function cms_content_from(PDO $db,array $selection,bool $public=true,?string $id=null): array {
    [$where,$args]=cms_content_predicate($db,$selection,$public,$id);
    return [' FROM core_content_entries e JOIN core_content_types t ON t.type_key=e.type_key WHERE '.$where,$args];
}
function cms_content_public_entry(PDO $db,array $selection,string $id): ?array {
    [$from,$args]=cms_content_from($db,$selection,true,$id);
    return cms_query($db,'SELECT e.*,t.comments,t.moderated'.$from,$args)->fetch()?:null;
}
function cms_content_page(PDO $db,array $selection,int $number,int $size,bool $public=true,?string $id=null): array {
    if ($size<1) throw new InvalidArgumentException('Invalid page size.');
    $s=cms_content_selection($selection);[$from,$args]=cms_content_from($db,$s,$public,$id);
    $total=(int)cms_query($db,'SELECT count(*)'.$from,$args)->fetchColumn();
    $pages=max(1,(int)ceil($total/$size));$number=max(1,min($number,$pages));
    $order=match($s['order']) {
        'oldest'=>'e.publish_at,e.created_at,e.entry_id',
        'title'=>'e.title COLLATE NOCASE,e.entry_id',
        default=>'e.publish_at DESC,e.created_at DESC,e.entry_id'
    };
    $cols='e.entry_id,e.type_key,e.title,e.summary,e.locale,e.author_id,e.state,e.publish_at,e.created_at,e.updated_at,e.revision,e.discussion_closed';
    if ($id!==null) $cols.=',e.body';
    $items=cms_query($db,'SELECT '.$cols.',t.comments,t.moderated,t.title AS type_title,t.title_i18n,(SELECT login FROM core_accounts WHERE id=e.author_id) AS author'.$from.' ORDER BY '.$order.' LIMIT ? OFFSET ?',
        [...$args,$size,($number-1)*$size])->fetchAll();
    return compact('items','total','pages','number');
}
function cms_content_public_entries(PDO $db,array $selection): iterable {
    [$from,$args]=cms_content_from($db,$selection);
    yield from cms_query($db,'SELECT e.*'.$from.' ORDER BY e.entry_id',$args);
}
// The current configuration and visibility decide whether a file can be
// delivered. No cached placement or stored public flag is sufficient.
function cms_content_has_public_placement(PDO $db,string $id): bool {
    $id=cms_content_id($id);
    foreach($db->query("SELECT b.scope_key,b.config_json FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
        WHERE b.module_id='@content' AND b.enabled=1 AND p.access=1 AND p.published=1 AND p.module='no/module'") as $b) {
        try {
            $c=json_decode($b['config_json'],true,32,JSON_THROW_ON_ERROR);
            if (cms_content_selection_scope($c)!==$b['scope_key']) continue;
            if (cms_content_public_entry($db,$c,$id)) return true;
        } catch(InvalidArgumentException|JsonException $e) {continue;}
    }
    return false;
}
