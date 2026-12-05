<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/revision-records.php';
require_once __DIR__.'/content-conditions.php';
require_once __DIR__.'/localized-text.php';
require_once __DIR__.'/content-language.php';
require_once __DIR__.'/content-discussion.php';
require_once __DIR__.'/operation-events.php';
require_once __DIR__.'/content-access.php';
require_once __DIR__.'/content-order.php';
require_once __DIR__.'/content-parameters.php';
require_once __DIR__.'/content-input.php';
require_once __DIR__.'/content-values.php';
require_once __DIR__.'/content-groups.php';
require_once __DIR__.'/media-identity.php';

// Trusted core API. HTTP controllers authenticate and authorize before writes.
function cms_content_key($value): string {return cms_material_field_key($value);}
function cms_content_revision($value,int $min=0): int {
    $n=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min]]);
    if ($n===false) throw new InvalidArgumentException('Invalid revision.');
    return $n;
}
function cms_content_field_types(): array {return array_keys(cms_presentation_material_types());}
function cms_content_media_type(string $type): bool {return cms_presentation_material_kind($type)==='media';}
function cms_content_reference_type(string $type): bool {return cms_presentation_material_kind($type)==='reference';}
function cms_content_reference_ids(string $type,$value): array {
    if (!cms_content_reference_type($type)||!is_string($value)||!preg_match('//u',$value))
        throw new InvalidArgumentException('Invalid content references.');
    if ($value==='') return [];
    $ids=$type==='reference'?[$value]:preg_split('/\R/u',$value,-1,PREG_SPLIT_NO_EMPTY);
    $out=[];
    foreach($ids as $id) {
        $id=cms_content_id(trim($id));
        if (isset($out[$id])) throw new InvalidArgumentException('Duplicate content reference.');
        $out[$id]=true;
    }
    return array_keys($out);
}
function cms_content_field_value(string $type,$value): string {
    if (cms_content_reference_type($type)) return implode("\n",cms_content_reference_ids($type,$value));
    if (cms_content_choice_type($type)) return implode("\n",cms_content_choice_ids($type,$value));
    if (!cms_content_media_type($type)) return cms_material_value($type,$value);
    if ($value==='') return '';
    require_once __DIR__.'/file-references.php';
    return cms_file_reference($value,$type);
}
function cms_content_initialize(PDO $db): void {
    require_once __DIR__.'/content-pages.php';
    foreach([...cms_content_preset_keys(),...cms_content_page_type_keys()] as $key) {
        $labels=[];
        foreach(cms_languages() as $locale=>$name) $labels[$locale]=cms_t('ctype_'.$key,$locale);
        $rules=cms_structure_rule_defaults($key);
        cms_query($db,'INSERT INTO core_content_types(type_key,title,title_i18n,comments,moderated,allow_create,submit_moderated,author_profile) VALUES(?,?,?,?,?,?,?,?)',
            [$key,$labels['en'],cms_text_versions_encode($labels,4096),...array_values($rules),cms_content_typical_input($key)]);
    }
    // Initial parameters are declarations of the profile, not a separate gallery schema.
    $parameters=[];
    foreach(cms_presentation_catalog()['presets'] as $key=>$profile) foreach($profile['fields'] as $field) {
        $labels=[];foreach(cms_languages() as $locale=>$name) $labels[$locale]=cms_t($field['label'],$locale);
        $translations=cms_text_versions_encode($labels,4096);$parameter=$field['parameter'];
        $definition=[$field['key'],$labels['en'],$translations,$field['type']];
        if (isset($parameters[$parameter])&&$parameters[$parameter]!==$definition) throw new RuntimeException('Conflicting initial parameter.');
        if (!isset($parameters[$parameter])) {
            cms_query($db,'INSERT INTO core_content_parameters(parameter_key,suggested_key,title,title_i18n,field_type) VALUES(?,?,?,?,?)',[$parameter,...$definition]);
            $parameters[$parameter]=$definition;
        }
        cms_query($db,'INSERT INTO core_content_fields(type_key,field_key,title,title_i18n,field_type,required,public,parameter_key) VALUES(?,?,?,?,?,?,?,?)',
            [$key,...$definition,$field['required'],$field['public'],$parameter]);
    }
}
function cms_content_type(PDO $db,string $key): ?array {
    return cms_query($db,'SELECT * FROM core_content_types WHERE type_key=?',[cms_content_key($key)])->fetch()?:null;
}
function cms_content_type_title(array $row,?string $locale=null): string {
    return cms_text_version($row['title'],$row['title_i18n'],$locale??cms_locale(),4096);
}
function cms_content_types(PDO $db,bool $enabled=false): array {
    $out=[];
    foreach($db->query('SELECT * FROM core_content_types'.($enabled?' WHERE enabled=1':'').' ORDER BY type_key') as $row)
        $out[$row['type_key']]=$row;
    return $out;
}
function cms_content_policy_flag($value): int {
    if (!in_array($value,[0,1,'0','1'],true)) throw new InvalidArgumentException('Invalid content flag.');
    return (int)$value;
}
// Caller authorizes the operation and owns the transaction; type revision
// is shared by the matrix, constructor and delegated settings forms.
function cms_content_type_rules_write_inside(PDO $db,string $key,int $revision,array $rules,?int $profile=null): void {
    if (!$db->inTransaction()) throw new LogicException('Content rules transaction required.');
    $args=array_values(cms_content_rule_values($rules));
    $sql='UPDATE core_content_types SET comments=?,moderated=?,allow_create=?,submit_moderated=?';
    if ($profile!==null) {cms_content_input_modes($profile);$sql.=',author_profile=?';$args[]=$profile;}
    if (cms_query($db,$sql.',revision=revision+1 WHERE type_key=? AND revision=?',
        [...$args,cms_content_key($key),$revision])->rowCount()!==1) throw new DomainException('Content type changed.');
}
function cms_content_type_save(PDO $db,array $post): string {
    $key=cms_content_key($post['type_key']??null);
    $title=cms_plain_text($post['title']??null,4096);
    $revision=cms_content_revision($post['revision']??null);
    $enabled=isset($post['enabled'])?1:0;$rules=cms_content_rule_values($post,true);
    $profile=array_key_exists('author_profile',$post)?cms_content_input_profile($post['author_profile']):null;
    $fieldProfile=array_key_exists('input_fields_complete',$post)||array_key_exists('input_fields',$post);
    if ($fieldProfile&&($revision===0||($post['input_fields_complete']??null)!=='1'))
        throw new InvalidArgumentException('Incomplete additional input parameters.');
    return cms_transaction($db,static function(PDO $db) use($key,$title,$revision,$enabled,$rules,$post,$profile,$fieldProfile) {
        $old=cms_content_type($db,$key);$profile??=(int)($old['author_profile']??CMS_CONTENT_AUTHOR_PROFILE);
        $catalog=cms_content_policy_flag($post['catalog_required']??($old['catalog_required']??0));
        if ($revision===0) {
            if ($old) throw new DomainException('Content type already exists.');
            $translations=cms_text_versions_encode($post['translations']??[],4096);
            cms_query($db,'INSERT INTO core_content_types(type_key,title,title_i18n,enabled,comments,moderated,allow_create,submit_moderated,author_profile,catalog_required) VALUES(?,?,?,?,?,?,?,?,?,?)',
                [$key,$title,$translations,$enabled,...array_values($rules),$profile,$catalog]);
        } else {
            if (!$old||(int)$old['revision']!==$revision) throw new DomainException('Content type changed.');
            $fieldModes=$fieldProfile?cms_content_input_field_profile(cms_content_fields($db,$key),$post['input_fields']??[]):[];
            $translations=array_key_exists('translations',$post)?cms_text_versions_encode($post['translations'],4096):$old['title_i18n'];
            if (cms_query($db,'UPDATE core_content_types SET title=?,title_i18n=?,enabled=?,comments=?,moderated=?,allow_create=?,submit_moderated=?,author_profile=?,catalog_required=?,revision=revision+1 WHERE type_key=? AND revision=?',
                [$title,$translations,$enabled,...array_values($rules),$profile,$catalog,$key,$revision])->rowCount()!==1) throw new DomainException('Content type changed.');
            foreach($fieldModes as $field=>$mode)
                cms_query($db,'UPDATE core_content_fields SET author_input=?,reply_input=? WHERE type_key=? AND field_key=?',
                    [$mode['author_input'],$mode['reply_input'],$key,$field]);
        }
        return $key;
    });
}
// One definition reader for individual types and catalogs. Chunking bounds
// statement size; it does not limit the number of types or options returned.
function cms_content_fields_many(PDO $db,array $keys): array {
    $out=[];foreach($keys as $key) $out[cms_content_key($key)]=[];
    if (!$out) return [];
    $read=static function(PDO $db) use($out): array {
        foreach(array_chunk(array_keys($out),400) as $batch) {
            $bind=implode(',',array_fill(0,count($batch),'?'));$choices=[];
            foreach(cms_query($db,"SELECT * FROM core_content_fields WHERE type_key IN ($bind) ORDER BY type_key,position,field_key",$batch) as $f) {
                $type=$f['type_key'];$field=$f['field_key'];
                if (cms_content_choice_type($f['field_type'])) {$f['options']=[];$choices[$type]=$type;}
                $out[$type][$field]=$f;
            }
            if (!$choices) continue;
            $bind=implode(',',array_fill(0,count($choices),'?'));
            foreach(cms_query($db,"SELECT type_key,field_key,option_key,title,title_i18n,position FROM core_content_choice_options WHERE type_key IN ($bind) ORDER BY type_key,field_key,position,option_key",array_values($choices)) as $o) {
                $type=$o['type_key'];unset($o['type_key']);$field=$o['field_key'];
                if (isset($out[$type][$field]['options'])) $out[$type][$field]['options'][$o['option_key']]=$o;
            }
        }
        return $out;
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
function cms_content_fields(PDO $db,string $key): array {
    return cms_content_fields_many($db,[$key])[$key];
}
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
        $old=cms_content_fields($db,$key)[$field]??null;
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
            foreach($old['options']??[] as $option=>$o) if (!isset($options[$option])) {
                if (cms_query($db,'SELECT 1 FROM core_content_choice_values WHERE type_key=? AND field_key=? AND option_key=? LIMIT 1',[$key,$field,$option])->fetchColumn()!==false)
                    throw new DomainException('Choice option is in use: '.$option);
                cms_query($db,'DELETE FROM core_content_choice_options WHERE type_key=? AND field_key=? AND option_key=?',[$key,$field,$option]);
            }
            $pos=0;
            foreach($options as $option=>$o)
                cms_query($db,'INSERT INTO core_content_choice_options(type_key,field_key,option_key,title,title_i18n,position) VALUES(?,?,?,?,?,?)
                    ON CONFLICT(type_key,field_key,option_key) DO UPDATE SET title=excluded.title,title_i18n=excluded.title_i18n,position=excluded.position',
                    [$key,$field,$option,$o['title'],$o['title_i18n'],$pos++]);
        } elseif (cms_plain_text($post['options_text']??'',262144,true)!=='') throw new InvalidArgumentException('Options require a choice field.');
        return $field;
    });
}
function cms_content_sets(PDO $db): array {
    return array_column($db->query('SELECT * FROM core_content_sets ORDER BY title,set_key')->fetchAll(),null,'set_key');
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
        if (cms_query($db,"SELECT 1 FROM core_content_members WHERE set_key=? UNION ALL
            SELECT 1 FROM core_content_sets WHERE parent_key=? UNION ALL
            SELECT 1 FROM core_site_sections WHERE set_key=? UNION ALL
            SELECT 1 FROM core_page_blocks WHERE module_id='@content' AND json_extract(config_json,'$.set')=? LIMIT 1",[$key,$key,$key,$key])->fetchColumn()!==false)
            throw new DomainException('Grouping is still in use.');
        if (cms_query($db,'DELETE FROM core_content_sets WHERE set_key=? AND revision=?',[$key,$rev])->rowCount()!==1)
            throw new DomainException('Grouping changed.');
    });
}
// Root editors never obtain a reply merely by guessing its object ID.
function cms_content_object(PDO $db,string $id,bool $rootOnly=false): ?array {
    return cms_query($db,'SELECT * FROM core_material_document_rows WHERE entry_id=?'.($rootOnly?' AND thread_id IS NULL':''),[cms_content_id($id)])->fetch()?:null;
}
function cms_content_entry(PDO $db,string $id): ?array {return cms_content_object($db,$id,true);}
function cms_content_members(PDO $db,string $id): array {
    return cms_query($db,'SELECT set_key FROM core_content_members WHERE entry_id=? ORDER BY set_key',[cms_content_id($id)])->fetchAll(PDO::FETCH_COLUMN);
}
// Update the same membership relation without rewriting unchanged rows.
// The caller validates group identities and authority within this transaction.
function cms_content_write_members(PDO $db,string $id,array $sets,?array $old=null): bool {
    if (!$db->inTransaction()) throw new LogicException('Material transaction required.');
    $old??=cms_content_members($db,$id);
    $sets=array_values(array_unique($sets));
    if (!array_diff($old,$sets)&&!array_diff($sets,$old)) return false;
    foreach(array_chunk(array_values(array_diff($old,$sets)),799) as $batch)
        cms_query($db,'DELETE FROM core_content_members WHERE entry_id=? AND set_key IN ('.implode(',',array_fill(0,count($batch),'?')).')',[$id,...$batch]);
    cms_insert_batches($db,'INSERT INTO core_content_members(set_key,entry_id) VALUES',
        array_map(static fn($set)=>[$set,$id],array_values(array_diff($sets,$old))));
    return true;
}
// One definition and validation path for creating, editing and publishing.
function cms_content_active_fields(PDO $db,string $key): array {
    return array_filter(cms_content_fields($db,$key),static fn($f)=>!(int)$f['archived']);
}
function cms_content_validate_values(PDO $db,array $fields,$values,bool $published,string $id='',bool $complete=true): array {
    $normalized=cms_material_value_map($fields,$values,$published,$complete,'cms_content_field_value');
    $references=[];
    foreach($normalized as $key=>$value) {
        $f=$fields[$key];$kind=$f['field_type'];
        if (cms_content_choice_type($kind)) cms_content_choice_validate($f,$value);
        if (cms_content_reference_type($kind)) foreach(cms_content_reference_ids($kind,$value) as $related) {
            if ($related===$id) throw new DomainException('Invalid related object.');
            $references[$related][]=$f['target_type'];
        }
    }
    // All references still require a live root record and matching type.
    // Repeated targets across fields are checked in one indexed batch.
    foreach(array_chunk(array_keys($references),800) as $batch) {
        $found=[];
        foreach(cms_query($db,'SELECT entry_id,type_key FROM core_content_entries WHERE thread_id IS NULL AND entry_id IN ('.implode(',',array_fill(0,count($batch),'?')).')',$batch) as $target)
            $found[$target['entry_id']]=$target['type_key'];
        foreach($batch as $related) {
            if (!isset($found[$related])) throw new DomainException('Invalid related object.');
            foreach($references[$related] as $expected) if ($expected!==null&&$found[$related]!==$expected)
                throw new DomainException('Invalid related object.');
        }
    }
    return $normalized;
}
// Only anonymous-public targets may be copied into an author's publication.
// A private/assigned reader grant must not become a public publication grant.
function cms_content_author_check_targets(array $fields,array $values,callable $publicEntries,callable $publicFiles): void {
    $paths=$ids=[];
    foreach($values as $key=>$value) {
        $kind=$fields[$key]['field_type'];
        if (cms_content_reference_type($kind)) foreach(cms_content_reference_ids($kind,$value) as $id) $ids[$id]=true;
        if (cms_content_media_type($kind)) $paths[cms_media_reference_key($value)]=true;
    }
    if ($ids) {
        $visible=$publicEntries(array_keys($ids));
        foreach($ids as $id=>$_) if (empty($visible[$id])) throw new DomainException('Related object unavailable.');
    }
    if ($paths) {
        $marks=$publicFiles(array_keys($paths));
        foreach($paths as $path=>$_) if (($marks[$path]??false)!==true) throw new DomainException('Library file unavailable.');
    }
}
function cms_content_author_validate_values(PDO $db,array $fields,$input,bool $published): array {
    if (!$db->inTransaction()) throw new LogicException('Author validation requires the write transaction.');
    $values=cms_content_validate_values($db,$fields,$input,$published);
    require_once __DIR__.'/content-query.php';
    require_once dirname(__DIR__).'/storage/media-access.php';
    cms_content_author_check_targets($fields,$values,
        static fn($ids)=>cms_content_public_locations($db,$ids),
        static fn($paths)=>sps_media_reference_marks(DR,array_map(static fn($p)=>rawurldecode(substr($p,7)),$paths),$db));
    return $values;
}
function cms_content_scoped_fields(array $fields): array {
    return array_filter($fields,static fn($f)=>!(int)$f['archived']&&(int)$f['public']&&!cms_content_media_type($f['field_type'])&&!cms_content_reference_type($f['field_type']));
}
function cms_content_author_fields(array $fields,bool $reply=false): array {
    $out=[];
    foreach(cms_content_input_editable_fields($fields) as $key=>$f) {
        $mode=(int)$f[$reply?'reply_input':'author_input'];
        if (!$mode) continue;
        if ($reply) $f['required']=$mode===2?1:0;
        $out[$key]=$f;
    }
    return $out;
}
function cms_content_reply_fields(PDO $db,string $type): array {
    return cms_content_author_fields(cms_content_active_fields($db,$type),true);
}
// The same physical insertion path sets identity, author, state and times
// for root materials and replies. Only trusted, validated core callers use it.
function cms_content_insert_object(PDO $db,string $key,?int $author,array $row): string {
    if (!$db->inTransaction()) throw new LogicException('Material transaction required.');
    $id='c-'.bin2hex(random_bytes(16));$now=time();
    cms_query($db,'INSERT INTO core_content_entries(entry_id,type_key,title,summary,locale,author_id,state,publish_at,created_at,updated_at,discussion_closed,position,thread_id,reply_no,parent_reply)
        VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$id,$key,$row['title']??'',$row['summary']??'',$row['locale'],$author,$row['state'],$row['publish_at']??0,$now,$now,$row['discussion_closed']??0,$row['position']??0,$row['thread_id']??null,$row['reply_no']??null,$row['parent_reply']??null]);
    cms_document_write_inside($db,$id,$row['body']??'',true);
    return $id;
}
// Trusted creation callers supply only their validated values; the selected
// type owns identity and schema revision. Editing remains a complete form.
function cms_content_create(PDO $db,array $type,array $input,?int $author=null): string {
    return cms_content_save($db,['type_key'=>$type['type_key'],'type_revision'=>$type['revision'],'entry_id'=>'','revision'=>0]+$input+['state'=>'draft'],$author,true);
}
function cms_content_save(PDO $db,array $post,?int $author=null,bool $sparse=false,?array $page=null): string {
    $key=cms_content_key($post['type_key']??null);$id=$post['entry_id']??'';
    $revision=cms_content_revision($post['revision']??null);$schema=cms_content_revision($post['type_revision']??null,1);
    if ($revision===0&&$id!=='') throw new InvalidArgumentException('Invalid new entry identity.');
    if ($revision!==0) {
        if ($sparse) throw new InvalidArgumentException('Sparse values are creation only.');
        cms_content_id($id);
    }
    ['title'=>$title,'summary'=>$summary,'body'=>$body]=cms_content_editor_record($post);
    $locale=cms_language($post['locale']??null);
    $state=$post['state']??null;$date=cms_content_revision($post['publish_at']??0);$position=cms_content_revision($post['position']??0);$closed=isset($post['discussion_closed'])?1:0;
    $values=$post['values']??[];$sets=$post['sets']??[];
    if (!is_array($values)||!is_array($sets)||!array_is_list($sets)||!in_array($state,['draft','pending','published','archived'],true))
        throw new InvalidArgumentException('Invalid content data.');
    $sets=cms_material_keys($sets,'cms_content_key',false);
    $write=static function(PDO $db) use($key,$id,$revision,$schema,$title,$body,$summary,$locale,$state,$date,$values,$author,$sets,$closed,$position,$sparse,$page) {
        $type=cms_content_type($db,$key);
        if (!$type||(int)$type['revision']!==$schema) throw new DomainException('Content type changed. Reopen editor.');
        if (array_diff($sets,array_keys(cms_content_sets($db)))) throw new DomainException('Grouping no longer exists.');
        $active=cms_content_active_fields($db,$key);
        $normalized=cms_content_validate_values($db,$active,$values,$state==='published',$id,!$sparse);
        if ($revision!==0&&cms_query($db,'SELECT 1 FROM core_content_translations WHERE entry_id=? AND locale=?',[$id,$locale])->fetchColumn()!==false)
            throw new DomainException('Clear the translation before changing the source language.');
        $previous=$revision===0?null:cms_content_entry($db,$id);
        $wasPublic=$previous&&$previous['state']==='published'&&cms_core_event_public_material($db,$id);
        $now=time();
        if ($revision===0) {
            $id=cms_content_insert_object($db,$key,$author,compact('title','body','summary','locale','state','position')+['publish_at'=>$date,'discussion_closed'=>$closed]);
        } else cms_revision_record_write_inside($db,'material',['entry_id'=>$id,'type_key'=>$key,'thread_id'=>null],$revision,
            compact('title','body','summary','locale','state','position')+['publish_at'=>$date,'updated_at'=>$now,'discussion_closed'=>$closed]);
        cms_content_write_values($db,$key,$id,$active,$normalized);
        cms_content_write_members($db,$id,$sets);
        // Only a trusted domain caller can supply page settings explicitly.
        // The material and its address form one transaction and one signal.
        if ($page!==null) {
            require_once __DIR__.'/content-pages.php';
            if (cms_content_page_bool($page['enabled']??null)) cms_content_page_store_inside($db,$id,$page);
            elseif (cms_content_page_binding($db,$id)) throw new DomainException('Hide the existing page instead of detaching its address.');
        }
        // All related placement writes have succeeded. Capture the one
        // resulting material snapshot, reconcile references and signal once.
        cms_content_finalize($db,$id,$wasPublic||$state==='published'?(bool)$wasPublic:null);
        return $id;
    };
    return $db->inTransaction()?$write($db):cms_transaction($db,$write);
}
// Permanent deletion is an explicit owner operation, after archival.
function cms_content_delete(PDO $db,array $post): string {
    $id=cms_content_id($post['entry_id']??null);$rev=cms_content_revision($post['revision']??null,1);
    if (($post['confirm_remove']??null)!=='1') throw new InvalidArgumentException('Confirm permanent removal.');
    return cms_transaction($db,static function(PDO $db) use($id,$rev) {
        $entry=cms_content_entry($db,$id);
        if (!$entry||$entry['state']!=='archived'||(int)$entry['revision']!==$rev) throw new DomainException('Archive the current object before removing it.');
        if (cms_query($db,"SELECT 1 FROM core_content_pages WHERE entry_id=? UNION ALL
            SELECT 1 FROM core_content_links l JOIN core_content_entries e ON e.entry_id=l.entry_id WHERE l.target_id=? AND (e.thread_id IS NULL OR e.thread_id<>?) UNION ALL
            SELECT 1 FROM core_page_blocks WHERE module_id='@content' AND (json_extract(config_json,'$.entry')=? OR instr(char(10)||coalesce(json_extract(config_json,'$.pin'),'')||char(10),char(10)||?||char(10))>0) LIMIT 1",[$id,$id,$id,$id,$id])->fetchColumn()!==false)
            throw new DomainException('Remove the object references first.');
        require_once __DIR__.'/media-references.php';
        // Outgoing links from doomed replies must not restrict deletion of their own root.
        cms_query($db,'DELETE FROM core_content_links WHERE entry_id IN (SELECT entry_id FROM core_content_entries WHERE thread_id=?)',[$id]);
        cms_media_content_purge_inside($db,$id);
        cms_revision_record_write_inside($db,'material',['entry_id'=>$id,'thread_id'=>null],$rev,null);
        return $entry['type_key'];
    });
}
// Count visible threads in one query for an entire result page.
function cms_content_reply_stats(PDO $db,array $ids): array {
    if (!$ids) return [];
    $ids=array_map('cms_content_id',array_values(array_unique($ids)));
    $bind=implode(',',array_fill(0,count($ids),'?'));
    return array_column(cms_query($db,cms_content_reply_stats_sql($bind),$ids)->fetchAll(),null,'entry_id');
}
function cms_content_reply_counts(PDO $db,array $ids): array {
    if (!$ids) return [];
    $ids=array_map('cms_content_id',array_values(array_unique($ids)));
    $bind=implode(',',array_fill(0,count($ids),'?'));
    $visible=cms_content_comment_tree(cms_content_comment_root("thread_id IN ($bind)"));
    return cms_query($db,"WITH RECURSIVE $visible SELECT entry_id,count(*) FROM visible GROUP BY entry_id",$ids)->fetchAll(PDO::FETCH_KEY_PAIR);
}
function cms_content_visible_comments(PDO $db,string $id,int $number=1,int $size=30): array {
    return cms_content_discussion_page($db,$id,$number,$size,true);
}
function cms_content_comment_inside(PDO $db,array $selection,string $id,int $actor,?int $parent,$body,?string $locale=null,array $input=[],?int $schema=null): int {
    if (!$db->inTransaction()) throw new LogicException('Comment transaction required.');
    require_once __DIR__.'/content-query.php';
    require_once __DIR__.'/content-layout.php';
    if (!cms_content_author_action_available($selection,'content_comment',cms_function_policy($db,true))) throw new DomainException('Discussion unavailable.');
    $body=cms_content_plain_input(cms_content_input_fields(CMS_CONTENT_REPLY_PROFILE),['body'=>$body])['body'];
    $entry=cms_content_public_entry($db,$selection,$id,$actor);
    if (!$entry||!(int)$entry['comments']||(int)$entry['discussion_closed']) throw new DomainException('Discussion unavailable.');
    $key=$entry['type_key'];cms_content_selection_require($db,$actor,$selection,'comment',$id);
    if ($schema!==null&&(int)cms_content_type($db,$key)['revision']!==$schema) throw new DomainException('Reply form changed.');
    $fields=cms_content_reply_fields($db,$key);
    $values=cms_content_author_validate_values($db,$fields,$input,true);
    if ($parent!==null&&cms_query($db,cms_content_parent_visible_sql(),[$parent,$id,$id])->fetchColumn()!=1)
        throw new DomainException('Parent comment unavailable.');
    $number=(int)$db->query('UPDATE core_content_reply_counter SET last_no=last_no+1 WHERE singleton=1 RETURNING last_no')->fetchColumn();
    $object=cms_content_insert_object($db,$entry['type_key'],$actor,[
        'body'=>$body,'locale'=>cms_language($locale??$entry['locale']),'state'=>(int)$entry['moderated']?'pending':'published',
        'thread_id'=>$id,'reply_no'=>$number,'parent_reply'=>$parent]);
    cms_content_write_values($db,$key,$object,$fields,$values);
    cms_content_finalize($db,$object);
    return $number;
}
