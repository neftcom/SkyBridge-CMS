<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__).'/database/adapter.php';
// One ordered projection and one writer for the three canonical value stores.
// A batch contains distinct (type_key, entry_id) pairs from the caller's
// already authorized selection. Chunking bounds SQLite bind variables, not the result set.
// Stream already authorized rows without loading a whole search result into memory.
function cms_content_read_batches(iterable $rows,int $size=32): iterable {
    if ($size<1) throw new InvalidArgumentException('Invalid read batch size.');
    $batch=[];
    foreach($rows as $row) {
        $batch[]=$row;
        if (count($batch)===$size) {yield $batch;$batch=[];}
    }
    if ($batch) yield $batch;
}
function cms_content_value_batches(array $entries): iterable {
    $seen=[];$batch=[];
    foreach($entries as $entry) {
        if (!is_array($entry)||!is_string($type=$entry['type_key']??null)||!is_string($id=$entry['entry_id']??null))
            throw new InvalidArgumentException('Invalid value batch identity.');
        if (isset($seen[$type][$id])) continue;
        $seen[$type][$id]=true;$batch[]=[$type,$id];
        if (count($batch)===400) {yield $batch;$batch=[];}
    }
    if ($batch) yield $batch;
}
function cms_content_value_query(array $pairs,bool $public=false,bool $search=false,?string $locale=null,bool $mediaOnly=false): array {
    if ($mediaOnly&&$search) throw new InvalidArgumentException('Conflicting value projections.');
    if (!$pairs) throw new InvalidArgumentException('Empty value batch.');
    $args=array_merge(...$pairs);$value='v.value';$join='';
    if ($locale!==null) {
        $args[]=cms_language($locale);$value='coalesce(tr.value,v.value)';
        $join=' LEFT JOIN core_content_value_translations tr ON tr.type_key=v.type_key AND tr.entry_id=v.entry_id AND tr.field_key=v.field_key AND tr.locale=?';
    }
    $sql='WITH selected(type_key,entry_id) AS (VALUES '.cms_database_values(count($pairs),['string','string']).'), data(type_key,entry_id,field_key,value,pos) AS (
        SELECT v.type_key,v.entry_id,v.field_key,'.$value.',0 FROM selected s JOIN core_content_values v USING(type_key,entry_id)'.$join;
    if (!$mediaOnly) $sql.=' UNION ALL SELECT c.type_key,c.entry_id,c.field_key,c.option_key,c.position FROM selected s JOIN core_content_choice_values c USING(type_key,entry_id)';
    if (!$search&&!$mediaOnly) $sql.=' UNION ALL SELECT l.type_key,l.entry_id,l.field_key,l.target_id,l.position FROM selected s JOIN core_content_links l USING(type_key,entry_id)';
    $sql.=' ) SELECT d.type_key,d.entry_id,d.field_key,d.value,f.title,f.title_i18n,f.field_type,f.parameter_key,'.($mediaOnly?'NULL AS option_title,NULL AS option_i18n':'o.title AS option_title,o.title_i18n AS option_i18n').'
        FROM data d JOIN core_content_fields f ON f.type_key=d.type_key AND f.field_key=d.field_key';
    if (!$mediaOnly) $sql.=' LEFT JOIN core_content_choice_options o ON o.type_key=f.type_key AND o.field_key=f.field_key AND o.option_key=d.value';
    $sql.=' WHERE 1=1';
    if ($mediaOnly) {
        $types=array_values(array_filter(cms_content_field_types(),'cms_content_media_type'));
        $sql.=$types?' AND f.field_type IN ('.implode(',',array_fill(0,count($types),'?')).')':' AND 1=0';
        array_push($args,...$types);
    }
    if ($public||$search) $sql.=' AND f.public=1 AND f.archived=0';
    if ($search) $sql.=' AND f.searchable=1';
    return [$sql.' ORDER BY d.type_key,d.entry_id,f.position,d.field_key,d.pos',$args];
}
function cms_content_value_models(iterable $rows,bool $search=false,?string $locale=null): array {
    $out=[];
    foreach($rows as $r) {
        $type=$r['type_key'];$id=$r['entry_id'];$key=$r['field_key'];$choice=cms_content_choice_type($r['field_type']);
        $label=$choice?($locale===null?$r['option_title']:cms_text_version($r['option_title'],$r['option_i18n'],$locale,4096)):null;
        $value=$choice&&$search?$label:$r['value'];
        if (!isset($out[$type][$id][$key])) {
            if ($locale!==null) $r['title']=cms_text_version($r['title'],$r['title_i18n'],$locale,4096);
            unset($r['type_key'],$r['entry_id'],$r['title_i18n'],$r['option_title'],$r['option_i18n']);
            $r['value']=$value;$out[$type][$id][$key]=$r;
        } else $out[$type][$id][$key]['value'].="\n".$value;
        if ($choice) $out[$type][$id][$key]['choice_labels'][]=$label;
    }
    return $out;
}
function cms_content_values_many(PDO $db,array $entries,bool $public=false,bool $search=false,?string $locale=null,bool $mediaOnly=false): array {
    $out=[];
    foreach(cms_content_value_batches($entries) as $pairs) {
        [$sql,$args]=cms_content_value_query($pairs,$public,$search,$locale,$mediaOnly);
        foreach(cms_content_value_models(cms_query($db,$sql,$args),$search,$locale) as $type=>$records)
            $out[$type]=($out[$type]??[])+$records;
    }
    return $out;
}
// Media consumers share the same ordered row projection and visibility policy.
// Do not read reference/choice tables or return non-media field values for attachments.
function cms_content_media_values_many(PDO $db,array $entries,bool $public=false,?string $locale=null): array {
    return cms_content_values_many($db,$entries,$public,false,$locale,true);
}
function cms_content_values(PDO $db,string $key,string $id,bool $public=false,bool $search=false,?string $locale=null): array {
    return cms_content_values_many($db,[['type_key'=>$key,'entry_id'=>$id]],$public,$search,$locale)[$key][$id]??[];
}
function cms_content_write_values(PDO $db,string $key,string $id,array $active,array $normalized): void {
    if (!$db->inTransaction()) throw new LogicException('Material transaction required.');
    if (!$active) return;
    // Read stored values once, without localized labels or field definitions.
    // The active schema and normalized values came from the same write transaction.
    $stores=['scalar'=>['core_content_values','value','order_key', '0'],
        'reference'=>['core_content_links','target_id','NULL','position'],
        'choice'=>['core_content_choice_values','option_key','NULL','position']];
    $kindOf=static fn(string $kind)=>cms_content_reference_type($kind)?'reference':(cms_content_choice_type($kind)?'choice':'scalar');
    $used=[];foreach($active as $f) $used[$kindOf($f['field_type'])]=true;
    $queries=$args=[];
    foreach($stores as $kind=>[$table,$column,$order,$position]) {
        if (!isset($used[$kind])) continue;
        $queries[]="SELECT '$kind' AS kind,field_key,$column AS value,$order AS order_key,$position AS pos FROM $table WHERE type_key=? AND entry_id=?";
        array_push($args,$key,$id);
    }
    $before=[];
    foreach(cms_query($db,implode(' UNION ALL ',$queries).' ORDER BY kind,field_key,pos',$args) as $row) {
        $field=$row['field_key'];$kind=$row['kind'];
        if (!isset($active[$field])||$kindOf($active[$field]['field_type'])!==$kind) continue;
        if ($kind==='scalar') $before[$kind][$field]=[$row['value'],$row['order_key']];
        else $before[$kind][$field][]=$row['value'];
    }
    $remove=$insert=[];
    foreach($active as $field=>$f) {
        $kind=$f['field_type'];$store=$kindOf($kind);$value=$normalized[$field]??'';
        if ($store==='scalar') {
            $old=$before[$store][$field]??null;
            if ($value==='') {if ($old!==null) $remove[$store][]=$field;continue;}
            $next=[$value,cms_content_order_key($kind,$value)];
            if ($old!==$next) $insert[$store][]=[$key,$id,$field,...$next];
            continue;
        }
        $next=$store==='reference'?cms_content_reference_ids($kind,$value):cms_content_choice_ids($kind,$value);
        $old=$before[$store][$field]??[];
        if ($old===$next) continue;
        if ($old) $remove[$store][]=$field;
        foreach($next as $pos=>$item) $insert[$store][]=[$key,$id,$field,$item,$pos];
    }
    // Remove only changed fields. Unchanged scalars retain translations and
    // unchanged ordered lists retain their rows. Archived fields are untouched.
    foreach($stores as $kind=>[$table,$column]) {
        foreach(array_chunk($remove[$kind]??[],798) as $fields) {
            cms_query($db,"DELETE FROM $table WHERE type_key=? AND entry_id=? AND field_key IN (".implode(',',array_fill(0,count($fields),'?')).')',[$key,$id,...$fields]);
        }
        $tail=$kind==='scalar'?'order_key':'position';
        $conflict=$kind==='scalar'?' ON CONFLICT(type_key,entry_id,field_key) DO UPDATE SET value=excluded.value,order_key=excluded.order_key':'';
        cms_insert_batches($db,"INSERT INTO $table(type_key,entry_id,field_key,$column,$tail) VALUES",$insert[$kind]??[],$conflict);
    }
}
