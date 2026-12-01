<?php
// Draft tools never include or evaluate edited PHP. They use the normal draft
// store and a synthetic projection; no production content is read for preview.
require_once dirname(__DIR__,2).'/editor-drafts.php';
require_once dirname(__DIR__).'/theme-fields.php';
// A compatible placement is selected by the registered file and the actual
// placement identity. The shared source editor never acquires a second copy.
function cms_theme_editor_placement_views(string $file,string $root,string $module,array $config,array $modes,array $policy): array {
    if ($module!=='@content') {
        if ((cms_presentation_module_files()[$file]??null)!==$module||!cms_presentation_provider_ready($module)||
            !cms_module_placement_allowed($modes,$module,$policy)) return [];
        return [cms_presentation_module_view($module)];
    }
    $mode=$config['view']??null;
    if (!is_string($mode)) return [];
    $known=cms_theme_file_views($file,$root);$out=[];
    foreach([false,true] as $detail) {
        $view=cms_theme_content_view(['mode'=>$mode,'detail'=>$detail]);
        if ($view!==''&&in_array($view,$known,true)) $out[$view]=$view;
    }
    return array_values($out);
}
function cms_theme_editor_placement_model(PDO $db,string $file,string $root,array $policy): array {
    $module=cms_presentation_module_files()[$file]??null;
    if ($module===null&&!cms_theme_file_views($file,$root)) return ['choices'=>[],'placements'=>[]];
    $choices=[''=>cms_t('site')];$placements=[];
    // Use the owning managed block even for an auxiliary module placement.
    $rows=cms_query($db,'SELECT b.id,b.page_uid,b.enabled,b.revision,b.module_id,b.config_json,p.title,
        s.block_id AS structure_block,owner.revision AS structure_revision,owner.config_json AS structure_config
        FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
        LEFT JOIN core_site_sections s ON s.page_uid=b.page_uid LEFT JOIN core_page_blocks owner ON owner.id=s.block_id
        WHERE b.module_id=? ORDER BY p.position,b.position,b.id',[$module??'@content']);
    foreach($rows as $row) {
        $config=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        $owner=$row['structure_config']===null?[]:json_decode($row['structure_config'],true,32,JSON_THROW_ON_ERROR);
        $modes=$owner['module_output']??[];
        foreach(cms_theme_editor_placement_views($file,$root,$row['module_id'],$config,$modes,$policy) as $view) {
            $key=$row['id'].':'.$view;
            $choices[$key]=html_entity_decode($row['title'],ENT_QUOTES|ENT_HTML5,'UTF-8').' · #'.$row['id'].' · '.$view.
                ((int)$row['enabled']?'':' ('.cms_t('structure_off').')');
            $placements[$key]=['row'=>$row,'config'=>$config,'view'=>$view,'modes'=>$modes];
        }
    }
    return compact('choices','placements');
}
function cms_theme_editor_select_placement(array $placements,$requested): ?array {
    if ($requested==='') return null;
    if (!is_string($requested)||!isset($placements[$requested])) throw new InvalidArgumentException(cms_mt('site-editor','theme_placement_error'));
    return $placements[$requested];
}
function cms_theme_editor_projection(string $file,string $root,?array $selected,array $schema,?array $type,array $policy): array {
    $slots=[];$features=[];$modes=$selected['modes']??[];
    if ($selected===null) {
        if (cms_theme_file_views($file,$root)) [$slots,$features]=cms_theme_shared_slots($file,$root,$policy);
    } elseif ($selected['row']['module_id']==='@content') {
        $slots=cms_theme_slots($file,$selected['view'],$selected['config'],$schema,$root,$policy);
        $features=cms_theme_feature_slots($file,$selected['view'],$selected['config'],$type,$root,$policy);
    }
    // Shared source describes all globally permitted vocabulary; a site
    // default of off is not a prohibition on an explicit local override.
    $allowedPolicy=$selected===null?array_filter($policy,static fn($mode)=>$mode==='deny'):$policy;
    $general=cms_theme_general_snippets($file,null,$modes,$allowedPolicy);
    $moduleSlots=cms_theme_module_slots($file,null,$modes,$allowedPolicy);
    return compact('slots','features','general','moduleSlots');
}
// Moving to another compatible source preserves the actual placement;
// unrelated/shared files explicitly open in the common source context.
function cms_theme_editor_related_url(string $root,string $file,?array $selected,array $policy): string {
    $key=null;
    if ($selected!==null) {
        $views=cms_theme_editor_placement_views($file,$root,$selected['row']['module_id'],$selected['config'],$selected['modes'],$policy);
        if ($views) $key=$selected['row']['id'].':'.(in_array($selected['view'],$views,true)?$selected['view']:$views[0]);
    }
    return cms_theme_editor_url($root,$file,$key);
}
// Stamp shared and scoped contexts alike, including revisions even if the
// resulting insertion list is unchanged. No token from another file, theme,
// placement or policy can authorize this form. Source draft CAS is separate.
function cms_theme_editor_context_stamp(string $theme,string $file,?array $selected,?array $type,array $policy,array $projection): string {
    $identity=$selected===null?null:array_intersect_key($selected['row'],array_flip(['id','page_uid','module_id','revision','enabled','structure_block','structure_revision']));
    return hash('sha256',json_encode([$theme,$file,$identity,$selected['view']??null,$selected['config']??null,$selected['modes']??[],
        $type['revision']??null,$policy,$projection],JSON_THROW_ON_ERROR));
}
function cms_theme_editor_require_context(string $stamp,$submitted,bool $invalid=false): void {
    if ($invalid||!is_string($submitted)||!hash_equals($stamp,$submitted)) throw new SpsDraftConflictException(cms_t('mt_stale'));
}
function cms_theme_preview_code_key(string $source): string {
    $out=[];foreach(token_get_all($source) as $token) {
        if (is_array($token)&&in_array($token[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true)) continue;
        $out[]=is_array($token)?[$token[0],in_array($token[0],[T_OPEN_TAG,T_OPEN_TAG_WITH_ECHO,T_CLOSE_TAG],true)?trim($token[1]):$token[1]]:$token;
    }
    return hash('sha256',json_encode($out,JSON_THROW_ON_ERROR));
}
function cms_theme_preview_markup(string $source,array $samples): array {
    $html='';$php='';$omitted=0;$lookup=[];
    foreach($samples as $code=>$label) $lookup[cms_theme_preview_code_key($code)]=$label;
    foreach(token_get_all($source,TOKEN_PARSE) as $token) {
        if (is_array($token)&&$token[0]===T_INLINE_HTML) {$html.=$token[1];continue;}
        $php.=is_array($token)?$token[1]:$token;
        if (is_array($token)&&$token[0]===T_CLOSE_TAG) {
            $code=trim($php);$php='';
            // Match only the exact examples supplied by the declared context.
            if (isset($lookup[$key=cms_theme_preview_code_key($code)])) $html.=cms_h('['.$lookup[$key].']');
            else ++$omitted;
        }
    }
    if ($php!=='') ++$omitted;
    return ['html'=>$html,'omitted'=>$omitted];
}
// One projection for the sidebar, completion and synthetic preview.
function cms_theme_editor_snippets(string $file,array $slots,array $features,array $general,array $labels,string $theme='base-minimal'): array {
    $out=[];
    foreach(['field'=>$slots,'output'=>$features] as $kind=>$values) foreach($values as $key=>$label) {
        $description=$kind==='output'?cms_mt('site-editor',cms_theme_contract()[cms_content_output_functions()[$key][3]][0]):'';
        $out[cms_presentation_example($kind,$key)]=[$label,$description];
    }
    foreach($labels as $key=>$label) $out['<?= cms_h(cms_tt('.var_export($theme,true).', '.var_export($key,true).')) ?>']=[$label,''];
    foreach($general as $label=>$snippet) $out[$snippet]=[cms_theme_snippet_label($file,$label),''];
    return $out;
}
function cms_theme_locale_labels(array $bundle,string $locale): array {
    $rows=[];$out=[];
    foreach(cms_locale_fallback_chain($locale) as $lang) if (isset($bundle['sources']['locales/'.$lang.'.txt']))
        $rows[]=cms_locale_rows_decode($bundle['sources']['locales/'.$lang.'.txt'],$bundle['index']['count']);
    foreach($bundle['index']['ids'] as $key=>$id) {
        if ($id<0) {$out[$key]=cms_t(-$id);continue;}
        $out[$key]=$key;foreach($rows as $list) if ($list[$id-1]!=='') {$out[$key]=$list[$id-1];break;}
    }
    return $out;
}
function cms_theme_locale_draft_bundle(string $root,string $dir,array $override=[],string $theme='base-minimal'): array {
    $sources=[];$contexts=[];$revisions=[];
    foreach(cms_theme_locale_files(true,$root.'/'.$theme) as $file) {
        $path=cms_theme_editor_source($root,$file,$theme);
        if ($path===null) throw new RuntimeException(cms_mt('site-editor','draft_read_failed'));
        $active=cms_locale_read($path);
        $context=sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>cms_theme_editor_id($file,$theme),'base'=>hash('sha256',$active)]);
        $loaded=sps_editor_draft_read_at($dir.'/'.sps_editor_draft_key($context).'.json',$context);
        if ($loaded['draft']!==null&&$loaded['draft']['context']['base']!==$context['base']) throw new SpsDraftConflictException(cms_mt('site-editor','draft_source_changed'));
        $sources[$file]=$override[$file]??$loaded['draft']['data']['source'][0]??$active;
        $contexts[$file]=$context;$revisions[$file]=$loaded['revision'];
    }
    $original=cms_locale_index_decode(cms_locale_read($root.'/'.$theme.'/locales/ids.json'),$root.'/'.$theme.'/locales');
    cms_theme_locale_validate_bundle($sources,$original,$root.'/'.$theme);
    $index=cms_locale_index_decode($sources['locales/ids.json'],$root.'/'.$theme.'/locales');
    $stamp=hash('sha256',json_encode([$contexts,$revisions],JSON_THROW_ON_ERROR));
    return ['theme_root'=>$root.'/'.$theme]+compact('sources','contexts','revisions','original','index','stamp');
}
function cms_theme_locale_row(array $bundle,string $key,?array $input=null): array {
    $id=$bundle['index']['ids'][$key]??0;
    if ($id<1) throw new InvalidArgumentException(cms_mt('site-editor','draft_field_invalid'));
    $sources=$bundle['sources'];$values=[];
    foreach($sources as $file=>$raw) if ($file!=='locales/ids.json') {
        $lang=basename($file,'.txt');$rows=cms_locale_rows_decode($raw,$bundle['index']['count']);
        $values[$lang]=$rows[$id-1];
        if ($input!==null) {
            $value=$input[$lang]??null;
            if (!is_string($value)||!preg_match('//u',$value)||preg_match('/[\x00-\x1f\x7f]/',$value)||str_starts_with($value,"\xef\xbb\xbf"))
                throw new InvalidArgumentException(cms_mt('site-editor','draft_text_invalid'));
            $rows[$id-1]=$value;$sources[$file]=implode("\n",$rows)."\n";
        }
    }
    if ($input===null) return $values;
    if (array_diff_key($input,$values)||array_diff_key($values,$input)) throw new InvalidArgumentException(cms_mt('site-editor','draft_fields_missing'));
    cms_theme_locale_validate_bundle($sources,$bundle['original'],$bundle['theme_root']??null);
    return $sources;
}
function cms_theme_locale_save_row(string $root,string $key,$values,$stamp,string $theme='base-minimal'): void {
    if (!is_array($values)||!is_string($stamp)) throw new InvalidArgumentException(cms_mt('site-editor','draft_field_invalid'));
    sps_editor_draft_lock(true,static function($dir) use($root,$key,$values,$stamp,$theme) {
        $bundle=cms_theme_locale_draft_bundle($root,$dir,[],$theme);
        if (!hash_equals($bundle['stamp'],$stamp)) throw new SpsDraftConflictException(cms_mt('site-editor','draft_other_window'));
        $next=cms_theme_locale_row($bundle,$key,$values);$changes=[];
        foreach($next as $file=>$source) if ($source!==$bundle['sources'][$file])
            $changes[]=[$bundle['contexts'][$file],['source'=>[$source]],$bundle['revisions'][$file]];
        sps_editor_draft_write_locked($dir,$changes);
    });
}
// Export a reviewed candidate, not executable or published source. Whole locale
// bundles are required; before/after hashes are checked again by the CLI.
function cms_theme_review_create(string $root,array $sources,array $bases,string $theme='base-minimal'): array {
    $files=[];
    foreach($sources as $file=>$after) {
        $path=cms_theme_editor_source($root,$file,$theme);if ($path===null) throw new InvalidArgumentException(cms_t('request_rejected'));
        $before=file_get_contents($path);if (!is_string($before)) throw new RuntimeException(cms_mt('site-editor','draft_read_failed'));
        if (!isset($bases[$file])||!hash_equals($bases[$file],hash('sha256',$before))) throw new SpsDraftConflictException(cms_mt('site-editor','draft_source_changed'));
        $files[$file]=['base'=>$bases[$file],'next'=>hash('sha256',$after),'source'=>$after];
    }
    return ['schema'=>'sps.theme.review','files'=>$files]+($theme==='base-minimal'?[]:['theme'=>$theme]);
}
