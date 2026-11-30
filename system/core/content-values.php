<?php
// SPDX-License-Identifier: MIT
// One ordered projection and one writer for the three canonical value stores.
function cms_content_value_query(string $type,string $id,bool $public=false,bool $search=false,?string $locale=null): array {
    $args=[$type,$id];$value='v.value';$join='';
    if ($locale!==null) {
        $args[]=cms_language($locale);$value='coalesce(tr.value,v.value)';
        $join=' LEFT JOIN core_content_value_translations tr ON tr.type_key=v.type_key AND tr.entry_id=v.entry_id AND tr.field_key=v.field_key AND tr.locale=?';
    }
    $sql='WITH selected(type_key,entry_id) AS (VALUES (?,?)), data(field_key,value,pos) AS (
        SELECT v.field_key,'.$value.',0 FROM selected s JOIN core_content_values v USING(type_key,entry_id)'.$join.'
        UNION ALL SELECT c.field_key,c.option_key,c.position FROM selected s JOIN core_content_choice_values c USING(type_key,entry_id)';
    if (!$search) $sql.=' UNION ALL SELECT l.field_key,l.target_id,l.position FROM selected s JOIN core_content_links l USING(type_key,entry_id)';
    $sql.=") SELECT d.field_key,d.value,f.title,f.title_i18n,f.field_type,f.parameter_key,o.title AS option_title,o.title_i18n AS option_i18n
        FROM selected s JOIN data d ON 1 JOIN core_content_fields f ON f.type_key=s.type_key AND f.field_key=d.field_key
        LEFT JOIN core_content_choice_options o ON o.type_key=f.type_key AND o.field_key=f.field_key AND o.option_key=d.value
        WHERE 1";
    if ($public||$search) $sql.=' AND f.public=1 AND f.archived=0';
    if ($search) $sql.=' AND f.searchable=1';
    return [$sql.' ORDER BY f.position,d.field_key,d.pos',$args];
}
function cms_content_value_model(iterable $rows,bool $search=false,?string $locale=null): array {
    $out=[];
    foreach($rows as $r) {
        $key=$r['field_key'];$choice=cms_content_choice_type($r['field_type']);
        $label=$choice?($locale===null?$r['option_title']:cms_text_version($r['option_title'],$r['option_i18n'],$locale,4096)):null;
        $value=$choice&&$search?$label:$r['value'];
        if (!isset($out[$key])) {
            if ($locale!==null) $r['title']=cms_text_version($r['title'],$r['title_i18n'],$locale,4096);
            unset($r['title_i18n'],$r['option_title'],$r['option_i18n']);
            $r['value']=$value;$out[$key]=$r;
        } else $out[$key]['value'].="\n".$value;
        if ($choice) $out[$key]['choice_labels'][]=$label;
    }
    return $out;
}
function cms_content_values(PDO $db,string $key,string $id,bool $public=false,bool $search=false,?string $locale=null): array {
    [$sql,$args]=cms_content_value_query($key,$id,$public,$search,$locale);
    return cms_content_value_model(cms_query($db,$sql,$args),$search,$locale);
}
function cms_content_write_values(PDO $db,string $key,string $id,array $active,array $normalized): void {
    if (!$db->inTransaction()) throw new LogicException('Material transaction required.');
    foreach($active as $field=>$f) {
        $kind=$f['field_type'];$args=[$key,$id,$field];$value=$normalized[$field]??'';
        // Table and column names are selected exclusively from fixed core constants.
        if (cms_content_reference_type($kind)||cms_content_choice_type($kind)) {
            [$table,$column,$next]=cms_content_reference_type($kind)?
                ['core_content_links','target_id',cms_content_reference_ids($kind,$value)]:
                ['core_content_choice_values','option_key',cms_content_choice_ids($kind,$value)];
            $where=' WHERE type_key=? AND entry_id=? AND field_key=?';
            $before=cms_query($db,'SELECT '.$column.' FROM '.$table.$where.' ORDER BY position',$args)->fetchAll(PDO::FETCH_COLUMN);
            if ($before!==$next) {
                cms_query($db,'DELETE FROM '.$table.$where,$args);
                foreach($next as $pos=>$item) cms_query($db,'INSERT INTO '.$table.'(type_key,entry_id,field_key,'.$column.',position) VALUES(?,?,?,?,?)',[...$args,$item,$pos]);
            }
        } elseif ($value!=='')
            cms_query($db,'INSERT INTO core_content_values(type_key,entry_id,field_key,value,order_key) VALUES(?,?,?,?,?)
                ON CONFLICT(type_key,entry_id,field_key) DO UPDATE SET value=excluded.value,order_key=excluded.order_key',
                [...$args,$value,cms_content_order_key($kind,$value)]);
        else cms_query($db,'DELETE FROM core_content_values WHERE type_key=? AND entry_id=? AND field_key=?',$args);
    }
}
