<?php
require_once __DIR__.'/content-field-schema.php';
require_once __DIR__.'/content-object-values.php';
require_once __DIR__.'/content-object-write.php';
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
function cms_content_fields_many(PDO $db,array $keys,?string $onlyField=null): array {
    if($onlyField!==null) $onlyField=cms_content_key($onlyField);
    $out=[];foreach($keys as $key) $out[cms_content_key($key)]=[];
    if (!$out) return [];
    $read=static function(PDO $db) use($out,$onlyField): array {
        $filter=$onlyField===null?'':' AND field_key=?';$fieldArgs=$onlyField===null?[]:[$onlyField];
        foreach(array_chunk(array_keys($out),400) as $batch) {
            $bind=implode(',',array_fill(0,count($batch),'?'));$choices=[];
            foreach(cms_query($db,"SELECT * FROM core_content_fields WHERE type_key IN ($bind)$filter ORDER BY type_key,position,field_key",[...$batch,...$fieldArgs]) as $f) {
                $type=$f['type_key'];$field=$f['field_key'];
                if (cms_content_choice_type($f['field_type'])) {$f['options']=[];$choices[$type]=$type;}
                $out[$type][$field]=$f;
            }
            if (!$choices) continue;
            $bind=implode(',',array_fill(0,count($choices),'?'));
            foreach(cms_query($db,"SELECT type_key,field_key,option_key,title,title_i18n,position FROM core_content_choice_options WHERE type_key IN ($bind)$filter ORDER BY type_key,field_key,position,option_key",[...array_values($choices),...$fieldArgs]) as $o) {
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

// A point editor uses the same catalogue projection, not unrelated choices.
function cms_content_field(PDO $db,string $key,string $field): ?array {
    return cms_content_fields_many($db,[$key],$field)[$key][$field]??null;
}
