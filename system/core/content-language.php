<?php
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
function cms_content_translation(PDO $db,string $id,string $locale): array {
    $row=cms_query($db,'SELECT title,summary,body FROM core_content_translations WHERE entry_id=? AND locale=?',
        [cms_content_id($id),cms_language($locale)])->fetch()?:['title'=>'','summary'=>'','body'=>''];
    $row['values']=array_column(cms_query($db,'SELECT field_key,value FROM core_content_value_translations
        WHERE entry_id=? AND locale=? ORDER BY field_key',[$id,$locale])->fetchAll(),'value','field_key');
    return $row;
}
function cms_content_translatable_fields(PDO $db,array $entry): array {
    $fields=cms_content_fields($db,$entry['type_key']);
    $values=cms_content_values($db,$entry['type_key'],$entry['entry_id']);
    return array_filter(array_intersect_key($fields,$values),static fn($f)=>!(int)$f['archived']&&in_array($f['field_type'],['text','textarea'],true));
}
function cms_content_history_append(PDO $db,string $id): void {
    if (!$db->inTransaction()) throw new LogicException('Content history requires a transaction.');
    $entry=cms_content_object($db,$id);
    if (!$entry) throw new DomainException('Content unavailable.');
    $translations=[];
    foreach(cms_query($db,'SELECT locale,title,summary,body FROM core_content_translations WHERE entry_id=? ORDER BY locale',[$id]) as $r) {
        $locale=$r['locale'];unset($r['locale']);$translations[$locale]=$r+['values'=>[]];
    }
    foreach(cms_query($db,'SELECT locale,field_key,value FROM core_content_value_translations WHERE entry_id=? ORDER BY locale,field_key',[$id]) as $r)
        $translations[$r['locale']]['values'][$r['field_key']]=$r['value'];
    $snapshot=['entry'=>$entry,'sets'=>cms_content_members($db,$id),
        'values'=>array_column(cms_content_values($db,$entry['type_key'],$id),'value','field_key'),'translations'=>$translations];
    cms_query($db,'INSERT INTO core_content_history(entry_id,revision,snapshot,created_at) VALUES(?,?,?,?)',
        [$id,(int)$entry['revision'],json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),(int)$entry['updated_at']]);
}
function cms_content_translation_save(PDO $db,array $post): string {
    $id=cms_content_id($post['entry_id']??null);$locale=cms_language($post['translation_locale']??null);
    $revision=cms_content_revision($post['revision']??null,1);$schema=cms_content_revision($post['type_revision']??null,1);
    $title=cms_plain_text($post['title']??'',4096,true);$summary=cms_plain_text($post['summary']??'',16384,true);
    $body=$post['body']??'';
    require_once dirname(__DIR__).'/editor-html.php';
    sps_editor_html_validate($body);
    $input=$post['values']??[];$clear=($post['delete_language']??null)==='1';
    if (($post['complete']??null)!=='1'||!is_array($input)) throw new InvalidArgumentException('Incomplete translation form.');
    return cms_transaction($db,static function(PDO $db) use($id,$locale,$revision,$schema,$title,$summary,$body,$input,$clear) {
        $entry=cms_content_entry($db,$id);
        if (!$entry||(int)$entry['revision']!==$revision||$entry['locale']===$locale) throw new DomainException('Entry or language changed.');
        $key=$entry['type_key'];$type=cms_content_type($db,$key);
        if (!$type||(int)$type['revision']!==$schema) throw new DomainException('Content type changed.');
        $fields=cms_content_translatable_fields($db,$entry);
        if (array_diff_key($input,$fields)||array_diff_key($fields,$input)) throw new InvalidArgumentException('Incomplete translated fields.');
        $values=[];
        foreach($fields as $field=>$f) {
            $v=cms_material_value($f['field_type'],$input[$field]);
            if ($v!=='') $values[$field]=$v;
        }
        if ($clear) {
            cms_query($db,'DELETE FROM core_content_translations WHERE entry_id=? AND locale=?',[$id,$locale]);
        } else {
            cms_query($db,'INSERT INTO core_content_translations(entry_id,locale,title,summary,body) VALUES(?,?,?,?,?)
                ON CONFLICT(entry_id,locale) DO UPDATE SET title=excluded.title,summary=excluded.summary,body=excluded.body',
                [$id,$locale,$title,$summary,$body]);
            foreach($fields as $field=>$f) {
                if (isset($values[$field])) cms_query($db,'INSERT INTO core_content_value_translations(type_key,entry_id,field_key,locale,value) VALUES(?,?,?,?,?)
                    ON CONFLICT(type_key,entry_id,field_key,locale) DO UPDATE SET value=excluded.value',[$key,$id,$field,$locale,$values[$field]]);
                else cms_query($db,'DELETE FROM core_content_value_translations WHERE type_key=? AND entry_id=? AND field_key=? AND locale=?',[$key,$id,$field,$locale]);
            }
            cms_query($db,"DELETE FROM core_content_translations WHERE entry_id=? AND locale=? AND title='' AND summary='' AND body=''
                AND NOT EXISTS(SELECT 1 FROM core_content_value_translations v WHERE v.entry_id=? AND v.locale=?)",[$id,$locale,$id,$locale]);
        }
        if (cms_query($db,'UPDATE core_content_entries SET updated_at=?,revision=revision+1 WHERE entry_id=? AND revision=?',[time(),$id,$revision])->rowCount()!==1)
            throw new DomainException('Content changed.');
        require_once __DIR__.'/content-media.php';
        cms_content_media_sync($db,$id,$entry['body'],$key);
        cms_content_history_append($db,$id);
        return $id;
    });
}
