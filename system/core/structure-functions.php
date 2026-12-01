<?php
// The matrix uses the same presentation and policy keys as the structure editor.
function cms_structure_function_catalog(): array {
    $out=[];
    foreach (cms_presentation_catalog()['fields'] as $name=>[$label,$flag,$default]) {
        if ($name==='fields') $out['show_fields']=['label'=>$label,'kind'=>'attributes'];
        elseif ($flag===null) $out['field_'.$name]=['label'=>$label,'kind'=>'field','field'=>$name];
        else $out[$flag]=['label'=>$label,'kind'=>'layout','default'=>$default];
    }
    foreach (cms_content_output_functions() as $name=>[$flag,$label,,,$default])
        $out[$flag??$name]=['label'=>$label,'kind'=>$flag===null?'required':'layout','default'=>$default];
    foreach (cms_content_system_fields() as $key=>$field)
        $out['input_'.$key]=['label'=>$field['label'],'kind'=>'input','field'=>$key];
    foreach (['comments'=>'content_comments','moderated'=>'content_moderated','allow_create'=>'content_allow_create',
        'submit_moderated'=>'content_submit_moderated'] as $key=>$label) $out[$key]=['label'=>$label,'kind'=>'rule'];
    foreach (['rss'=>'RSS','json'=>'JSON Feed'] as $key=>$name) $out[$key]=['name'=>$name,'kind'=>'feed'];
    $out['feed_attachments']=['label'=>'content_feed_attachments','kind'=>'attachments'];
    return $out;
}
function cms_structure_function_states(array $row,array $catalog,bool $typical=false): array {
    $mode=$typical?(cms_content_presets()[$row['preset']]??$row['view']):$row['view'];
    $settings=$typical?cms_content_typical_output($mode)+cms_structure_rule_defaults($row['preset'])+cms_content_feed_config([]):$row;
    $inputs=cms_content_input_modes($typical?cms_content_typical_input($row['preset']):(int)$row['author_profile']);
    $detail=cms_theme_content_view(['mode'=>$mode,'detail'=>true]);$states=[];
    foreach ($catalog as $key=>$spec) $states[$key]=match($spec['kind']) {
        'input'=>$inputs[$spec['field']],
        'rule','attributes','attachments'=>(bool)($settings[$key]??0),
        'layout'=>cms_content_layout_flag($settings,$key,cms_presentation_default($spec['default'],$mode)),
        'feed'=>in_array($settings['feed_format']??'off',[$key,'both'],true),
        'field'=>cms_theme_slot_context($spec['field'],$mode,$mode,false,$settings)||cms_theme_slot_context($spec['field'],$detail,$mode,true,$settings),
        'required'=>true
    };
    return $states;
}
function cms_structure_save_functions(PDO $db,array $post): void {
    cms_transaction($db,static function(PDO $db) use ($post) {
        $row=cms_structure_row($db,$post['section_uid']??null,$post['token']??null);
        $catalog=cms_structure_function_catalog();
        $editable=array_filter($catalog,static fn($s)=>!in_array($s['kind'],['required','field','input'],true));
        $checked=$post['features']??[];
        if (($post['complete']??'')!=='1'||!is_array($checked)||array_diff_key($checked,$editable)
            ||array_filter($checked,static fn($v)=>$v!=='1')) throw new InvalidArgumentException(cms_t('request_rejected'));
        $profile=cms_content_input_profile($post['inputs']??null);
        $config=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        $current=cms_structure_function_states($row+$config,$catalog);
        $reset=($post['typical']??'')==='1';
        $next=$config;$rules=[];
        foreach ($editable as $key=>$spec) {
            $on=isset($checked[$key]);
            switch ($spec['kind']) {
                case 'layout':
                    if ($reset||$on!==$current[$key]) {
                        $default=cms_presentation_default($spec['default'],$config['view']);
                        $next[$key]=$reset&&$on===$default?'auto':($on?'1':'0');
                    }
                    break;
                case 'rule': $rules[$key]=(int)$on;break;
                case 'attributes': case 'attachments':
                    if ($on!==$current[$key]) $next[$key]=(int)$on;
                    break;
            }
        }
        if ($rules['allow_create']!==(int)$row['allow_create']) $next['accept_entries']=$rules['allow_create'];
        $format=isset($checked['rss'],$checked['json'])?'both':(isset($checked['rss'])?'rss':(isset($checked['json'])?'json':'off'));
        if ($format!==($config['feed_format']??'off')) $next['feed_format']=$format;
        if ($next!==$config) cms_query($db,'UPDATE core_page_blocks SET config_json=?,revision=revision+1 WHERE id=?',
            [json_encode($next,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$row['block_id']]);
        if ($profile!==(int)$row['author_profile']||array_filter($rules,static fn($value,$key)=>$value!==(int)$row[$key],ARRAY_FILTER_USE_BOTH))
            cms_query($db,'UPDATE core_content_types SET comments=?,moderated=?,allow_create=?,submit_moderated=?,author_profile=?,revision=revision+1 WHERE type_key=?',
                [$rules['comments'],$rules['moderated'],$rules['allow_create'],$rules['submit_moderated'],$profile,$row['type_key']]);
    });
}
