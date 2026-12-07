<?php
// Internal companion of content.php; loaded by its existing entry.
function cms_content_field_save(PDO $db,array $post): string {
    $key=cms_content_key($post['type_key']??null);$field=cms_content_key($post['field_key']??null);
    $revision=cms_content_revision($post['type_revision']??null,1);
    $title=cms_plain_text($post['title']??null,4096);$type=$post['field_type']??null;
    $parameter=isset($post['parameter_key'])?cms_content_parameter_key($post['parameter_key']):null;
    $position=cms_content_revision($post['position']??0);
    $required=isset($post['required'])?1:0;$public=isset($post['public'])?1:0;
    $searchable=isset($post['searchable'])?1:0;$archived=isset($post['archived'])?1:0;$authorInput=isset($post['author_input'])?1:0;
    $replyInput=cms_content_revision($post['reply_input']??0);
    if ($replyInput>2||!in_array($type,cms_content_field_types(),true)||(($searchable||$authorInput||$replyInput)&&!$public)||($searchable&&(cms_content_media_type($type)||cms_content_reference_type($type)))) throw new InvalidArgumentException('Invalid field definition.');
    $target=$post['target_type']??'';
    $target=$target===''?null:cms_content_key($target);
    if ($target!==null&&!cms_content_reference_type($type)) throw new InvalidArgumentException('Target type requires a reference field.');
    return cms_transaction($db,static function(PDO $db) use($key,$field,$revision,$title,$type,$position,$required,$public,$searchable,$archived,$authorInput,$target,$post,$parameter,$replyInput) {
        if ($target!==null&&!cms_content_type($db,$target)) throw new DomainException('Target type unavailable.');
        if ($target!==null&&cms_query($db,'SELECT 1 FROM core_content_links v JOIN core_content_entries e ON e.entry_id=v.target_id
            WHERE v.type_key=? AND v.field_key=? AND e.type_key<>? LIMIT 1',[$key,$field,$target])->fetchColumn()!==false)
            throw new DomainException('Existing references have a different type.');
        if (cms_query($db,'UPDATE core_content_types SET revision=revision+1 WHERE type_key=? AND revision=?',[$key,$revision])->rowCount()!==1)
            throw new DomainException('Content type changed.');
        $old=cms_content_field($db,$key,$field);
        if ($parameter!==null) {
            if ($old) throw new DomainException('Field key already assigned.');
            if (cms_content_parameter($db,$parameter)['field_type']!==$type)
                throw new InvalidArgumentException('Parameter kind mismatch.');
            if (cms_query($db,'SELECT 1 FROM core_content_fields WHERE type_key=? AND parameter_key=?',[$key,$parameter])->fetchColumn()!==false)
                throw new DomainException('Parameter already assigned to this type.');
        }
        $binding=$old['parameter_key']??$parameter;
        $labels=array_key_exists('translations',$post)?cms_text_versions_encode($post['translations'],4096):($old['title_i18n']??'{}');
        if ($old&&$old['field_type']!==$type) throw new DomainException('Create a new field for a different data type.');
        if ($required&&!$archived&&cms_query($db,"SELECT 1 FROM core_content_entries e WHERE e.type_key=? AND e.thread_id IS NULL AND e.state='published'
            AND NOT EXISTS(SELECT 1 FROM core_content_values v WHERE v.type_key=e.type_key AND v.entry_id=e.entry_id AND v.field_key=?)
            AND NOT EXISTS(SELECT 1 FROM core_content_links l WHERE l.type_key=e.type_key AND l.entry_id=e.entry_id AND l.field_key=?)
            AND NOT EXISTS(SELECT 1 FROM core_content_choice_values cv WHERE cv.type_key=e.type_key AND cv.entry_id=e.entry_id AND cv.field_key=?) LIMIT 1",[$key,$field,$field,$field])->fetchColumn()!==false)
            throw new DomainException('Populate this field before making it required.');
        cms_query($db,'INSERT INTO core_content_fields(type_key,field_key,title,field_type,required,public,searchable,archived,position,author_input,target_type,title_i18n,parameter_key,reply_input) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ON CONFLICT(type_key,field_key) DO UPDATE SET title=excluded.title,required=excluded.required,public=excluded.public,
            searchable=excluded.searchable,archived=excluded.archived,position=excluded.position,author_input=excluded.author_input,target_type=excluded.target_type,title_i18n=excluded.title_i18n,reply_input=excluded.reply_input',
            [$key,$field,$title,$type,$required,$public,$searchable,$archived,$position,$authorInput,$target,$labels,$binding,$replyInput]);
        if (cms_content_choice_type($type)) {
            $options=array_key_exists('options_text',$post)?cms_content_choice_parse($post['options_text']):($old['options']??[]);
            if (!$options) throw new InvalidArgumentException('Define at least one choice option.');
            cms_content_choice_options_write_inside($db,$key,$field,$old['options']??[],$options);
        } elseif (cms_plain_text($post['options_text']??'',262144,true)!=='') throw new InvalidArgumentException('Options require a choice field.');
        return $field;
    });
}
function cms_content_sets(PDO $db): array {
    return array_column($db->query('SELECT * FROM core_content_sets ORDER BY title,set_key')->fetchAll(),null,'set_key');
}
// Validate selected identities/revisions, not the entire grouping catalogue.
function cms_content_group_revisions(PDO $db,array $keys): array {
    $keys=array_values(array_unique(array_map('cms_content_key',$keys)));$out=[];
    foreach(array_chunk($keys,800) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));
        foreach(cms_query($db,"SELECT set_key,revision FROM core_content_sets WHERE set_key IN ($in)",$batch) as $row)
            $out[$row['set_key']]=(int)$row['revision'];
    }
    return $out;
}
function cms_content_set_save(PDO $db,array $post): string {
    $key=cms_content_key($post['set_key']??null);$title=cms_plain_text($post['title']??null,4096);
    $revision=cms_content_revision($post['revision']??null);$parent=$post['parent_key']??'';
    $parent=$parent===''?null:cms_content_key($parent);$kind=$post['kind']??null;
    if (!in_array($kind,['catalog','category'],true)) throw new InvalidArgumentException('Invalid grouping.');
    return cms_transaction($db,static function(PDO $db) use($key,$title,$revision,$parent,$kind,$post) {
        $sets=cms_content_sets($db);$old=$sets[$key]??null;
        $public=cms_content_policy_flag($post['public']??($old['public']??1));
        $labels=array_key_exists('translations',$post)?cms_text_versions_encode($post['translations'],4096):($old['title_i18n']??'{}');
        cms_material_parent_valid(array_column($sets,'parent_key','set_key'),$key,$parent);
        if ($parent!==null&&$sets[$parent]['kind']!==$kind) throw new DomainException('Grouping kinds cannot be mixed.');
        if ($revision===0) {
            if ($old) throw new DomainException('Grouping already exists.');
            cms_query($db,'INSERT INTO core_content_sets(set_key,title,kind,parent_key,title_i18n,public) VALUES(?,?,?,?,?,?)',[$key,$title,$kind,$parent,$labels,$public]);
        } else {
            if (!$old||$old['kind']!==$kind) throw new DomainException('Grouping kind cannot be changed.');
            if (cms_query($db,'UPDATE core_content_sets SET title=?,parent_key=?,title_i18n=?,public=?,revision=revision+1 WHERE set_key=? AND revision=?',
                [$title,$parent,$labels,$public,$key,$revision])->rowCount()!==1) throw new DomainException('Grouping changed.');
        }
        return $key;
    });
}
// Remove only an unused definition. Content and historical revisions are never cascaded.
function cms_content_set_delete(PDO $db,array $post): void {
    $key=cms_content_key($post['set_key']??null);$rev=cms_content_revision($post['revision']??null,1);
    if (($post['confirm_remove']??null)!=='1') throw new InvalidArgumentException('Confirm grouping removal.');
    cms_transaction($db,static function(PDO $db) use($key,$rev) {
        $setSql=cms_database_json_text_sql($db,'b.config_json','set');
        if (cms_query($db,"SELECT 1 FROM core_content_members WHERE set_key=? UNION ALL
            SELECT 1 FROM core_content_sets WHERE parent_key=? UNION ALL
            SELECT 1 FROM core_site_sections WHERE set_key=? UNION ALL
            SELECT 1 FROM core_page_blocks b WHERE b.module_id='@content' AND $setSql=? LIMIT 1",[$key,$key,$key,$key])->fetchColumn()!==false)
            throw new DomainException('Grouping is still in use.');
        if (cms_query($db,'DELETE FROM core_content_sets WHERE set_key=? AND revision=?',[$key,$rev])->rowCount()!==1)
            throw new DomainException('Grouping changed.');
    });
}
