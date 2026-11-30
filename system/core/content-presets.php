<?php
require_once __DIR__.'/blocks.php';
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/theme-contract.php';
require_once __DIR__.'/content-layout.php';

// Creation and restoration share the same deployment-owned defaults.
// A presentation preset must never modify identity, selection, ACL or feed delivery.
function cms_content_typical_output(string $mode): array {
    $views=cms_theme_collection_contracts();
    if (!isset($views[$mode])) throw new InvalidArgumentException('Invalid content view.');
    return ['view'=>$mode,'size'=>20,'order'=>$mode==='gallery'?'position':'newest','sort_field'=>'',
        'comment_size'=>30,'show_fields'=>in_array('fields',$views[$mode][2],true)?1:0]+cms_content_layout_config([]);
}
function cms_content_typical_forms(bool $output,string $prefix='config',array $fields=[]): array {
    if (!$output) {
        $values=[];
        foreach(cms_content_input_modes(CMS_CONTENT_AUTHOR_PROFILE) as $key=>$mode) $values['author_profile['.$key.']']=$mode;
        foreach(cms_content_input_editable_fields($fields) as $key=>$field)
            foreach(cms_content_input_default_field_modes() as $name=>$mode)
                $values['input_fields['.$key.']['.$name.']']=$mode;
        return ['system'=>['label'=>cms_t('content_author_input'),'values'=>$values]];
    }
    $out=[];
    foreach(cms_content_presets() as $key=>$mode) {
        $values=[];foreach(cms_content_typical_output($mode) as $name=>$value) $values[$prefix.'['.$name.']']=$value;
        $out[$mode]=['label'=>cms_t('ctype_'.$key),'values'=>$values];
    }
    return $out;
}

function cms_content_preset_model(PDO $db): array {
    $out=[];$types=cms_content_types($db,true);
    $presets=cms_content_presets();
    foreach($types as $key=>$type) {
        $view=$presets[$key]??'list';
        $out[$key]=['title'=>cms_content_type_title($type),'view'=>$view,
            'label'=>cms_t(cms_content_view_labels()[$view])];
    }
    return $out;
}
function cms_content_view_labels(): array {
    return array_map(static fn(array $contract)=>$contract[0],cms_theme_collection_contracts());
}
function cms_content_preset_create(PDO $db,string $uid,array $post): array {
    if (($post['complete']??null)!=='1') throw new InvalidArgumentException('Incomplete preset form.');
    $preset=cms_content_key($post['preset']??null);
    $requested=$post['view']??'';$mode=$requested===''?(cms_content_presets()[$preset]??'list'):$requested;
    if (!is_string($mode)||!isset(cms_content_view_labels()[$mode])) throw new InvalidArgumentException('Invalid content view.');
    $title=cms_plain_text($post['title']??'',4096,true);
    $write=static function(PDO $db) use($uid,$post,$preset,$mode,$title): array {
        $type=cms_content_type($db,$preset);
        if (!$type||!(int)$type['enabled']) throw new DomainException('Preset type unavailable.');
        $key=$preset;$name=$title!==''?$title:$type['title'];
        if (isset($post['independent_type'])) {
            $key=substr($preset,0,46).'-'.bin2hex(random_bytes(8));
            // Copy only the definition and field schema, never data, users or rights.
            cms_query($db,'INSERT INTO core_content_types(type_key,title,title_i18n,enabled,comments,moderated,allow_create,submit_moderated,author_profile,catalog_required)
                SELECT ?,?,?,1,comments,moderated,allow_create,submit_moderated,author_profile,catalog_required FROM core_content_types WHERE type_key=?',
                [$key,$title!==''?$title:$type['title'],$title!==''?'{}':$type['title_i18n'],$preset]);
            cms_query($db,'INSERT INTO core_content_fields(type_key,field_key,title,field_type,required,public,searchable,archived,position,author_input,target_type,title_i18n,parameter_key,reply_input)
                SELECT ?,field_key,title,field_type,required,public,searchable,archived,position,author_input,CASE WHEN target_type=? THEN ? ELSE target_type END,title_i18n,parameter_key,reply_input FROM core_content_fields WHERE type_key=?',
                [$key,$preset,$key,$preset]);
            cms_query($db,'INSERT INTO core_content_choice_options(type_key,field_key,option_key,title,title_i18n,position)
                SELECT ?,field_key,option_key,title,title_i18n,position FROM core_content_choice_options WHERE type_key=?',[$key,$preset]);
        }
        $set='';
        if (isset($post['independent_catalog'])) {
            $set='catalog-'.bin2hex(random_bytes(16));
            cms_query($db,"INSERT INTO core_content_sets(set_key,title,kind,title_i18n) VALUES(?,?,'catalog',?)",[$set,$name,$title!==''?'{}':$type['title_i18n']]);
        }
        $position=(int)cms_query($db,'SELECT coalesce(max(position)+1,0) FROM core_page_blocks WHERE page_uid=?',[$uid])->fetchColumn();
        $config=['type'=>$key,'set'=>$set,'title'=>$title,'accept_entries'=>(int)$type['allow_create']]+cms_content_typical_output($mode);
        $input=['page_uid'=>$uid,'module_id'=>'@content','position'=>$position,'config'=>$config];
        if (isset($post['enabled'])) $input['enabled']=1;
        $block=cms_block_save_inside($db,$input);
        return ['block_id'=>$block,'type'=>$key,'set'=>$set];
    };
    return $db->inTransaction()?$write($db):cms_transaction($db,$write);
}
