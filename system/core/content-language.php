<?php
require_once __DIR__.'/content-input.php';
require_once __DIR__.'/operation-events.php';
// Pure projection helper: absent translations fall back field by field.
function cms_content_localize_row(array $row): array {
    $lang=$row['translation_locale']??null;
    foreach(['title','summary','body'] as $field) {
        if (array_key_exists($field,$row)) {
            $value=$row['translation_'.$field]??'';
            $translated=$lang!==null&&$value!=='';
            if ($translated) $row[$field]=$value;
            $row[$field.'_locale']=$translated?$lang:$row['locale'];
        }
        unset($row['translation_'.$field]);
    }
    unset($row['translation_locale']);
    return $row;
}
function cms_content_translation_columns(bool $body): string {
    return ',tr.locale AS translation_locale,tr.title AS translation_title,tr.summary AS translation_summary'.
        ($body?',tr.body AS translation_body':'');
}
// One ordered projection of live translations and, when needed, memberships.
// Header and field rows are separate: a long translated body is never repeated
// for every parameter. All branches use the same record identity and indexes.
function cms_content_translation_context(PDO $db,string $id,?string $locale=null,bool $withSets=false): array {
    $id=cms_content_id($id);$filter=$locale===null?'':' AND locale=?';
    $bind=$locale===null?[$id]:[$id,cms_language($locale)];
    $parts=[];$args=[];
    if ($withSets) {
        $parts[]='SELECT 0 AS kind,set_key AS code,NULL AS field_key,NULL AS title,NULL AS summary,NULL AS body,NULL AS value FROM core_content_members WHERE entry_id=?';
        $args[]=$id;
    }
    $parts[]='SELECT 1 AS kind,locale AS code,NULL AS field_key,title,summary,body,NULL AS value FROM core_content_translations WHERE entry_id=?'.$filter;
    $parts[]='SELECT 2 AS kind,locale AS code,field_key,NULL AS title,NULL AS summary,NULL AS body,value FROM core_content_value_translations WHERE entry_id=?'.$filter;
    array_push($args,...$bind,...$bind);
    $sets=$translations=[];
    foreach(cms_query($db,implode(' UNION ALL ',$parts).' ORDER BY kind,code,field_key',$args) as $row) {
        $code=$row['code'];
        if ((int)$row['kind']===0) $sets[]=$code;
        elseif ((int)$row['kind']===1) $translations[$code]=array_intersect_key($row,array_flip(['title','summary','body']))+['values'=>[]];
        else {
            if (!isset($translations[$code])) throw new LogicException('Translation header unavailable.');
            $translations[$code]['values'][$row['field_key']]=$row['value'];
        }
    }
    return compact('sets','translations');
}
function cms_content_translation(PDO $db,string $id,string $locale): array {
    $locale=cms_language($locale);
    return cms_content_translation_context($db,$id,$locale)['translations'][$locale]??['title'=>'','summary'=>'','body'=>'','values'=>[]];
}
function cms_content_translatable_projection(array $fields,array $values): array {
    return array_filter(array_intersect_key($fields,$values),static fn($f)=>!(int)$f['archived']&&in_array($f['field_type'],['text','textarea'],true));
}
function cms_content_translatable_fields(PDO $db,array $entry): array {
    return cms_content_translatable_projection(cms_content_fields($db,$entry['type_key']),cms_content_values($db,$entry['type_key'],$entry['entry_id']));
}
// One transactional live projection supplies both the immutable history and
// the current media candidates. No decoded historical snapshot is used here.
function cms_content_history_capture(PDO $db,string $id): array {
    if (!$db->inTransaction()) throw new LogicException('Content history requires a transaction.');
    $entry=cms_content_object($db,$id);
    if (!$entry) throw new DomainException('Content unavailable.');
    $fields=cms_content_values($db,$entry['type_key'],$id);
    $context=cms_content_translation_context($db,$id,null,true);
    $snapshot=['entry'=>$entry,'sets'=>$context['sets'],'values'=>array_column($fields,'value','field_key'),'translations'=>$context['translations']];
    return compact('snapshot','fields');
}
function cms_content_history_store(PDO $db,array $snapshot): void {
    if (!$db->inTransaction()) throw new LogicException('Content history requires a transaction.');
    $entry=$snapshot['entry'];
    cms_query($db,'INSERT INTO core_content_history(entry_id,revision,snapshot,created_at) VALUES(?,?,?,?)',
        [$entry['entry_id'],(int)$entry['revision'],json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),(int)$entry['updated_at']]);
}
function cms_content_history_append(PDO $db,string $id): void {
    cms_content_history_store($db,cms_content_history_capture($db,$id)['snapshot']);
}
function cms_content_finalize(PDO $db,string $id): void {
    require_once __DIR__.'/content-media.php';
    $capture=cms_content_history_capture($db,$id);$snapshot=$capture['snapshot'];
    $site=defined('DR')?DR:dirname(__DIR__,2);
    $refs=cms_content_media_projection($snapshot['entry'],$capture['fields'],array_column($snapshot['translations'],'body'),$site);
    cms_content_media_sync_refs($db,$id,$refs);
    cms_content_history_store($db,$snapshot);
}
// All values have already passed the current type's complete form validation.
// Archived translations remain untouched unless the whole language is cleared.
function cms_content_write_translation(PDO $db,string $key,string $id,string $locale,array $system,array $fields,array $values,bool $clear=false): void {
    if (!$db->inTransaction()) throw new LogicException('Translation transaction required.');
    if ($clear) {
        cms_query($db,'DELETE FROM core_content_translations WHERE entry_id=? AND locale=?',[$id,$locale]);return;
    }
    $stored=cms_content_translation_context($db,$id,$locale)['translations'][$locale]??null;
    $before=$stored['values']??[];
    $remove=array_intersect_key(array_diff_key($before,$values),$fields);
    $remaining=array_replace(array_diff_key($before,$remove),$values);
    if (!$remaining&&$system['title']===''&&$system['summary']===''&&$system['body']==='') {
        if ($stored!==null) cms_query($db,'DELETE FROM core_content_translations WHERE entry_id=? AND locale=?',[$id,$locale]);
        return;
    }
    if ($stored===null||array_intersect_key($stored,$system)!==$system)
        cms_query($db,'INSERT INTO core_content_translations(entry_id,locale,title,summary,body) VALUES(?,?,?,?,?)
            ON CONFLICT(entry_id,locale) DO UPDATE SET title=excluded.title,summary=excluded.summary,body=excluded.body',
            [$id,$locale,$system['title'],$system['summary'],$system['body']]);
    foreach(array_chunk(array_keys($remove),797) as $batch)
        cms_query($db,'DELETE FROM core_content_value_translations WHERE type_key=? AND entry_id=? AND locale=? AND field_key IN ('.implode(',',array_fill(0,count($batch),'?')).')',[$key,$id,$locale,...$batch]);
    $rows=[];
    foreach($values as $field=>$value) if (($before[$field]??null)!==$value) $rows[]=[$key,$id,$field,$locale,$value];
    cms_insert_batches($db,'INSERT INTO core_content_value_translations(type_key,entry_id,field_key,locale,value) VALUES',$rows,
        ' ON CONFLICT(type_key,entry_id,field_key,locale) DO UPDATE SET value=excluded.value');
}
function cms_content_translation_save(PDO $db,array $post): string {
    $id=cms_content_id($post['entry_id']??null);$locale=cms_language($post['translation_locale']??null);
    $revision=cms_content_revision($post['revision']??null,1);$schema=cms_content_revision($post['type_revision']??null,1);
    ['title'=>$title,'summary'=>$summary,'body'=>$body]=cms_content_editor_record($post,true);
    $input=$post['values']??[];$clear=($post['delete_language']??null)==='1';
    if (($post['complete']??null)!=='1'||!is_array($input)) throw new InvalidArgumentException('Incomplete translation form.');
    return cms_transaction($db,static function(PDO $db) use($id,$locale,$revision,$schema,$title,$summary,$body,$input,$clear) {
        $entry=cms_content_entry($db,$id);
        if (!$entry||(int)$entry['revision']!==$revision||$entry['locale']===$locale) throw new DomainException('Entry or language changed.');
        $key=$entry['type_key'];$type=cms_content_type($db,$key);
        if (!$type||(int)$type['revision']!==$schema) throw new DomainException('Content type changed.');
        $fields=cms_content_translatable_fields($db,$entry);
        $values=cms_material_value_map($fields,$input);
        $wasPublic=$entry['state']==='published'&&cms_core_event_public_material($db,$id);
        cms_content_write_translation($db,$key,$id,$locale,compact('title','summary','body'),$fields,$values,$clear);
        if (cms_query($db,'UPDATE core_content_entries SET updated_at=?,revision=revision+1 WHERE entry_id=? AND revision=?',[time(),$id,$revision])->rowCount()!==1)
            throw new DomainException('Content changed.');
        cms_content_finalize($db,$id);
        if ($entry['state']==='published') cms_core_event_public_material_changed($db,$id,$wasPublic);
        return $id;
    });
}
