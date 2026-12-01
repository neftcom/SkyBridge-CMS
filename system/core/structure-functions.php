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
    $out['accept_entries']=['label'=>'content_submit_here','kind'=>'placement'];
    foreach (['rss'=>'RSS','json'=>'JSON Feed'] as $key=>$name) $out[$key]=['name'=>$name,'kind'=>'feed'];
    $out['feed_attachments']=['label'=>'content_feed_attachments','kind'=>'attachments'];
    $out['search_index']=['label'=>'search','kind'=>'discovery','default'=>true];
    $out['sitemap']=['label'=>'sitemap','kind'=>'page'];
    foreach (cms_presentation_module_blocks() as $id=>[$view,,$slots]) {
        $ready=cms_presentation_provider_ready($id);
        $out['provider:'.$id]=['kind'=>'provider','owner'=>$id,'name'=>is_callable(['Module','registry'])?(Module::registry()[$id]['title']??$id):$id,'ready'=>$ready];
        $settings=cms_module_setting_bindings($id);
        foreach ($slots as $slot=>[$label,$kind,$target]) {
            $fields=array_keys(array_filter($settings,static fn($required)=>in_array($slot,$required,true)));
            $out[cms_module_output_key($id,$slot)]=['kind'=>'module','owner'=>$id,'slot'=>$slot,'output'=>[$kind,$target],'settings_fields'=>$fields,
                'name'=>$id.' · '.cms_presentation_module_label($id,$label),'ready'=>$ready];
        }
    }
    foreach ($out as &$spec) {
        $spec['owner']??='@core';
        $spec['section_modes']=match($spec['kind']) {
            'input'=>['0','1','2'],
            'layout','discovery','module','provider','feed'=>['auto','0','1'],
            'rule','attributes','attachments','placement','page'=>['0','1'],
            default=>[]
        };
        $spec['site_modes']=match($spec['kind']) {
            'layout','module','provider','discovery','feed'=>['auto','0','1','deny'],
            default=>[]
        };
    }
    unset($spec);
    return $out;
}
function cms_structure_function_states(array $row,array $catalog,bool $typical=false,?array $policy=null): array {
    $policy??=cms_function_policy();
    $mode=$typical?(cms_content_presets()[$row['preset']]??$row['view']):$row['view'];
    $settings=$typical?cms_content_typical_output($mode)+cms_structure_rule_defaults($row['preset'])+cms_content_feed_config([]):$row;
    if ($typical) {
        $settings['accept_entries']=$settings['allow_create'];
        $settings['feed_inherit']=['rss','json'];
    }
    $inputs=cms_content_input_modes($typical?cms_content_typical_input($row['preset']):(int)$row['author_profile']);
    $detail=cms_theme_content_view(['mode'=>$mode,'detail'=>true]);$states=[];
    foreach ($catalog as $key=>$spec) $states[$key]=match($spec['kind']) {
        'input'=>$inputs[$spec['field']],
        'rule','attributes','attachments','placement'=>(bool)($settings[$key]??0),
        'layout'=>cms_content_layout_flag($settings,$key,cms_presentation_default($spec['default'],$mode),$policy),
        'feed'=>in_array($key,cms_content_feed_formats($settings,$policy),true),
        'field'=>cms_theme_slot_context($spec['field'],$mode,$mode,false,$settings,$policy)||cms_theme_slot_context($spec['field'],$detail,$mode,true,$settings,$policy),
        'provider'=>$spec['ready']&&cms_module_placement_allowed($settings['module_output']??[],$spec['owner'],$policy),
        'module'=>$spec['ready']&&cms_module_output_allowed($settings['module_output']??[],$spec['owner'],$spec['slot'],$policy),
        'discovery'=>cms_function_effective($key,$settings[$key]??'auto',true,$policy),
        'page'=>$typical||!empty($row[$key]),
        'required'=>true
    };
    return $states;
}
// The function catalog is also the source of the context's provider choices.
function cms_structure_provider_choices(array $modes,array $policy,?array $catalog=null): array {
    $out=[];
    foreach($catalog??cms_structure_function_catalog() as $spec)
        if ($spec['kind']==='provider'&&$spec['ready']&&cms_module_placement_allowed($modes,$spec['owner'],$policy))
            $out[$spec['owner']]=$spec['name'];
    return $out;
}
// Return a stable reason for an unavailable choice. The native form and its
// server-side write handler use the same rules, including the parent provider.
function cms_structure_function_blocked(string $key,array $spec,array $settings,array $policy): ?string {
    if (($policy[$key]??null)==='deny') return 'blocked';
    if (($spec['ready']??true)===false) return 'unavailable';
    if ($spec['kind']==='module'&&!cms_module_placement_allowed($settings['module_output']??[],$spec['owner'],$policy)) return 'module_off';
    return null;
}
// The section token covers persisted values. The catalog token also invalidates a
// form when the provider or the allowed modes change between reading and saving.
function cms_structure_catalog_token(array $catalog,?array $policy=null): string {
    return hash('sha256',json_encode([$catalog,$policy??cms_function_policy()],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function cms_structure_save_functions(PDO $db,array $post): void {
    cms_transaction($db,static function(PDO $db) use ($post) {
        $policy=cms_function_policy($db,true);
        $row=cms_structure_row($db,$post['section_uid']??null,$post['token']??null);
        $catalog=cms_structure_function_catalog();
        if (!is_string($post['catalog']??null)||!hash_equals(cms_structure_catalog_token($catalog,$policy),$post['catalog']))
            throw new DomainException(cms_t('mt_stale'));
        $changes=$post['features']??null;
        if (($post['complete']??null)!=='1'||!is_array($changes)||!$changes||array_diff_key($changes,$catalog))
            throw new InvalidArgumentException(cms_t('request_rejected'));
        $config=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        $next=$config;$sitemap=(int)$row['sitemap'];
        $rules=array_map('intval',array_intersect_key($row,cms_structure_rule_defaults($row['preset'])));
        $inputs=cms_content_input_modes((int)$row['author_profile']);
        $formats=array_fill_keys(cms_content_feed_selection($config),true);
        $inherit=array_fill_keys($config['feed_inherit']??[],true);
        foreach ($changes as $key=>$value) {
            $spec=$catalog[$key];
            if (cms_structure_function_blocked($key,$spec,$config,$policy)!==null||!in_array($value,$spec['section_modes'],true))
                throw new InvalidArgumentException(cms_t('request_rejected'));
            switch ($spec['kind']) {
                case 'input': $inputs[$spec['field']]=(int)$value;break;
                case 'rule': $rules[$key]=(int)$value;break;
                case 'discovery':
                case 'layout':
                    if (($config[$key]??'auto')!==$value) $next[$key]=$value;
                    break;
                case 'page': $sitemap=(int)$value;break;
                case 'provider':
                case 'module':
                    if ($value==='auto') {
                        unset($next['module_output'][$key]);
                        if (empty($next['module_output'])) unset($next['module_output']);
                    } else $next['module_output'][$key]=$value;
                    break;
                case 'feed':
                    if ($value==='auto') $inherit[$key]=true;
                    else {unset($inherit[$key]);$formats[$key]=$value==='1';}
                    break;
                default:
                    if ((int)($config[$key]??0)!==(int)$value) $next[$key]=(int)$value;
            }
        }
        if ($inherit) $next['feed_inherit']=array_keys($inherit); else unset($next['feed_inherit']);
        $format=cms_content_feed_mode(!empty($formats['rss']),!empty($formats['json']));
        if ($format!==($config['feed_format']??'off')) $next['feed_format']=$format;
        if ($next!==$config) cms_query($db,'UPDATE core_page_blocks SET config_json=?,revision=revision+1 WHERE id=?',
            [json_encode($next,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$row['block_id']]);
        if ($sitemap!==(int)$row['sitemap']) cms_query($db,'UPDATE core_pages SET sitemap=?,revision=revision+1 WHERE uid=?',[$sitemap,$row['page_uid']]);
        $profile=cms_content_input_profile($inputs);
        if ($profile!==(int)$row['author_profile']||array_filter($rules,static fn($value,$key)=>$value!==(int)$row[$key],ARRAY_FILTER_USE_BOTH))
            cms_query($db,'UPDATE core_content_types SET comments=?,moderated=?,allow_create=?,submit_moderated=?,author_profile=?,revision=revision+1 WHERE type_key=?',
                [$rules['comments'],$rules['moderated'],$rules['allow_create'],$rules['submit_moderated'],$profile,$row['type_key']]);
    });
}

function cms_structure_save_site_policy(PDO $db,array $post): void {
    cms_transaction($db,static function(PDO $db) use ($post) {
        $policy=cms_function_policy($db,true);
        $catalog=cms_structure_function_catalog();
        if (!is_string($post['catalog']??null)||!hash_equals(cms_structure_catalog_token($catalog,$policy),$post['catalog']))
            throw new DomainException(cms_t('mt_stale'));
        $changes=$post['policy']??null;
        if (($post['complete']??null)!=='1'||!is_array($changes)||!$changes||array_diff_key($changes,$catalog))
            throw new InvalidArgumentException(cms_t('request_rejected'));
        $next=$policy;
        foreach ($changes as $key=>$value) {
            if (!in_array($value,$catalog[$key]['site_modes'],true)) throw new InvalidArgumentException(cms_t('request_rejected'));
            if ($value==='auto') unset($next[$key]);
            else $next[$key]=$value;
        }
        if ($next===$policy) return;
        ksort($next,SORT_STRING);
        $address=cms_store_address(sps_data_path('config/structure-functions.json'));
        cms_store_write_inside($db,$address,json_encode($next,JSON_THROW_ON_ERROR));
    });
    cms_function_policy($db,true);
}
