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
    foreach (cms_content_rule_labels() as $key=>$label) $out[$key]=['label'=>$label,'kind'=>'rule'];
    $out['accept_entries']=['label'=>'content_submit_here','kind'=>'placement'];
    foreach (['rss'=>'RSS','json'=>'JSON Feed'] as $key=>$name) $out[$key]=['name'=>$name,'kind'=>'feed'];
    $out['feed_attachments']=['label'=>'content_feed_attachments','kind'=>'attachments'];
    $out['search_index']=['label'=>'search','kind'=>'discovery','default'=>true];
    $out['sitemap']=['label'=>'public_addresses','kind'=>'page'];
    $modules=cms_presentation_module_blocks();
    $readiness=cms_presentation_provider_readiness(array_keys($modules));
    foreach ($modules as $id=>[$view,,$slots]) {
        $ready=$readiness[$id];
        $out['provider:'.$id]=['kind'=>'provider','owner'=>$id,'name'=>is_callable(['Module','registry'])?(Module::registry()[$id]['title']??$id):$id,'ready'=>$ready];
        $settings=cms_module_setting_bindings($id);
        foreach ($slots as $slot=>[$label,$kind,$target]) {
            $fields=array_keys(array_filter($settings,static fn($required)=>in_array($slot,$required,true)));
            $out[cms_module_output_key($id,$slot)]=['kind'=>'module','owner'=>$id,'slot'=>$slot,'output'=>[$kind,$target],'settings_fields'=>$fields,'discovery_fields'=>cms_module_discovery_fields($id,$slot),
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
// These are the existing presentation slots, not a second widget engine.
function cms_admin_widget_specs(array $catalog): array {
    $keys=[];
    foreach(cms_content_output_functions() as $name=>[$flag]) $keys[$flag??$name]=true;
    return array_intersect_key($catalog,$keys);
}
function cms_structure_function_states(array $row,array $catalog,bool $typical=false,?array $policy=null): array {
    $policy??=cms_function_policy();
    if ($typical) return cms_structure_function_projection($row,$catalog,true,$policy)['states'];
    $mode=$row['view'];$settings=$row;
    $inputs=cms_content_input_modes((int)$row['author_profile']);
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
        'page'=>!empty($row[$key]),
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
    if (!empty($settings['shared_type'])&&in_array($spec['kind'],['input','rule'],true)) return 'structure_shared_type';
    if (($policy[$key]??null)==='deny') return 'blocked';
    if (($spec['ready']??true)===false) return 'unavailable';
    if ($spec['kind']==='module'&&!cms_module_placement_allowed($settings['module_output']??[],$spec['owner'],$policy)) return 'module_off';
    return null;
}
// Return persisted local choices, not the current effective booleans. Every
// writable row uses the same conversion in the matrix, preview and save path.
function cms_structure_function_modes(array $row,array $catalog): array {
    $inputs=cms_content_input_modes((int)$row['author_profile']);$feeds=cms_content_feed_local_modes($row);$out=[];
    foreach($catalog as $key=>$spec) {
        if (!$spec['section_modes']) continue;
        $out[$key]=match($spec['kind']) {
            'input'=>(string)$inputs[$spec['field']],
            'feed'=>$feeds[$key],
            'provider','module'=>$row['module_output'][$key]??'auto',
            'layout','discovery'=>(string)($row[$key]??'auto'),
            default=>!empty($row[$key])?'1':'0'
        };
    }
    return $out;
}
function cms_structure_set_module_mode(array &$config,string $key,string $value): void {
    if ($value==='auto') {
        unset($config['module_output'][$key]);
        if (empty($config['module_output'])) unset($config['module_output']);
    } else $config['module_output'][$key]=$value;
}
// Validate the complete candidate before writing. A provider can be enabled
// with a dependent selection in one request. When disabling it, an unchanged
// child from the previously rendered form is harmless, but edits are rejected.
function cms_structure_function_plan(array $config,array $rules,int $profile,int $sitemap,array $catalog,array $changes,array $policy): array {
    if (array_diff_key($changes,$catalog)) throw new InvalidArgumentException(cms_t('request_rejected'));
    $changes=array_replace(array_intersect_key($catalog,$changes),$changes);
    $old=$config;$next=$config;$inputs=cms_content_input_modes($profile);$feeds=[];
    $current=cms_structure_function_modes($old+$rules+['author_profile'=>$profile,'sitemap'=>$sitemap],$catalog);
    foreach($changes as $key=>$value) {
        $spec=$catalog[$key];
        if (!in_array($value,$spec['section_modes'],true)||($policy[$key]??null)==='deny'||($spec['ready']??true)===false)
            throw new InvalidArgumentException(cms_t('request_rejected'));
        if ($spec['kind']==='provider') cms_structure_set_module_mode($next,$key,$value);
    }
    foreach($changes as $key=>$value) {
        $spec=$catalog[$key];
        if ($spec['kind']==='module'&&cms_structure_function_blocked($key,$spec,$next,$policy)!==null) {
            if ($current[$key]===$value&&cms_structure_function_blocked($key,$spec,$old,$policy)===null) continue;
            throw new InvalidArgumentException(cms_t('request_rejected'));
        }
        if ($value===$current[$key]) continue;
        switch ($spec['kind']) {
            case 'input': $inputs[$spec['field']]=(int)$value;break;
            case 'rule': $rules[$key]=(int)$value;break;
            case 'discovery':
            case 'layout': $next[$key]=$value;break;
            case 'page': $sitemap=(int)$value;break;
            case 'provider': break; // resolved before dependent rows
            case 'module': cms_structure_set_module_mode($next,$key,$value);break;
            case 'feed': $feeds[$key]=$value;break;
            default: $next[$key]=(int)$value;
        }
    }
    $config=cms_content_feed_apply_modes($next,$feeds,$policy);
    $profile=cms_content_input_profile($inputs);
    return compact('config','rules','profile','sitemap');
}
// Restore only the settings owned by this matrix. The presentation mode,
// address, type identity, selection, content and access policies stay intact.
function cms_structure_function_typical_changes(array $row,array $catalog,array $policy): array {
    $preset=$row['preset'];$mode=cms_content_presets()[$preset]??$row['view'];
    $defaults=cms_content_typical_output($mode)+cms_structure_rule_defaults($preset)+cms_content_feed_config([]);
    $defaults['author_profile']=cms_content_typical_input($preset);$defaults['sitemap']=1;
    $defaults['accept_entries']=$defaults['allow_create'];$defaults['feed_inherit']=['rss','json'];
    $changes=cms_structure_function_modes($defaults,$catalog);$proposed=$row;
    foreach($changes as $key=>$value) if ($catalog[$key]['kind']==='provider'&&cms_structure_function_blocked($key,$catalog[$key],$row,$policy)===null)
        cms_structure_set_module_mode($proposed,$key,$value);
    foreach($changes as $key=>$value) if (cms_structure_function_blocked($key,$catalog[$key],$proposed,$policy)!==null) unset($changes[$key]);
    return $changes;
}
function cms_structure_function_projection(array $row,array $catalog,bool $typical,array $policy): array {
    if ($typical) {
        $plan=cms_structure_function_plan($row,cms_content_rule_values($row),(int)$row['author_profile'],(int)($row['sitemap']??0),
            $catalog,cms_structure_function_typical_changes($row,$catalog,$policy),$policy);
        $row=array_replace($plan['config'],$plan['rules'],['author_profile'=>$plan['profile'],'sitemap'=>$plan['sitemap']]);
    }
    $modes=cms_structure_function_modes($row,$catalog);$states=cms_structure_function_states($row,$catalog,false,$policy);$blocked=[];
    foreach($catalog as $key=>$spec) $blocked[$key]=cms_structure_function_blocked($key,$spec,$row,$policy);
    return compact('modes','states','blocked');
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
        $plan=cms_structure_function_plan($config,cms_content_rule_values($row),(int)$row['author_profile'],(int)$row['sitemap'],$catalog,$changes,$policy);
        ['config'=>$next,'rules'=>$rules,'profile'=>$profile,'sitemap'=>$sitemap]=$plan;
        $typeChanges=cms_site_builder_type_changes($row,$rules,$profile);
        require_once __DIR__.'/content-submit.php';
        cms_content_submission_change($db,$config,$next);
        if ($next!==$config&&cms_query($db,'UPDATE core_page_blocks SET config_json=?,revision=revision+1 WHERE id=? AND page_uid=? AND revision=?',
            [json_encode($next,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$row['block_id'],$row['page_uid'],$row['block_revision']])->rowCount()!==1)
            throw new DomainException(cms_t('mt_stale'));
        if ($sitemap!==(int)$row['sitemap']&&cms_query($db,'UPDATE core_pages SET sitemap=?,revision=revision+1 WHERE uid=? AND revision=?',
            [$sitemap,$row['page_uid'],$row['page_revision']])->rowCount()!==1) throw new DomainException(cms_t('mt_stale'));
        if ($typeChanges['rules'])
            cms_content_type_rules_write_inside($db,$row['type_key'],(int)$row['type_revision'],$rules,$profile);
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
