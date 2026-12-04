<?php
// The runtime renderer and template help share the same presentation contract.
require_once __DIR__.'/theme-contract.php';
require_once __DIR__.'/content-feed-format.php';
require_once __DIR__.'/content-layout.php';
function cms_theme_material_flags(array $layout,string $mode,?array $policy=null): array {
    $out=[];
    foreach(cms_presentation_catalog()['fields'] as $key=>$spec) if ($spec[1]!==null)
        $out[$key]=cms_content_layout_flag($layout,$spec[1],cms_presentation_default($spec[2],$mode),$policy);
    return $out;
}
function cms_theme_thumbnail_enabled(array $layout,string $mode): bool {
    $caps=cms_theme_collection_contracts()[$mode][2]??[];
    return ($layout['image_position']??'top')!=='none'&&($layout['image_field']??'*')!=='-'&&in_array('thumbnail',$caps,true)&&
        (in_array('visual',$caps,true)||($layout['image_field']??'*')!=='*'||($layout['image_position']??'top')!=='top');
}
function cms_theme_file_views(string $file,?string $root=null): array {
    $spec=cms_theme_manifest($root)['files'][$file]??null;
    return $spec===null?[]:array_values(array_unique([...$spec[1],...$spec[3]]));
}
function cms_theme_slot_labels(): array {
    $out=array_column(cms_presentation_catalog()['fields'],0);
    $out=array_combine(array_keys(cms_presentation_catalog()['fields']),$out);
    unset($out['fields']);
    return $out;
}
function cms_theme_slot_context(string $key,string $view,string $mode,bool $detail,array $layout,?array $policy=null): bool {
    $rule=cms_presentation_catalog()['fields'][$key][3]??null;
    return match($rule) {
        'any','attributes'=>true,
        'image'=>cms_theme_thumbnail_enabled($layout,$mode),
        'detail'=>$detail,'agenda'=>cms_presentation_has($mode,'event_date'),
        'forum_discussion'=>!$detail&&cms_presentation_has($mode,'discussion_stats')&&cms_content_output_enabled($layout,$mode,'discussion',$policy),
        default=>false
    };
}
// Shared source may serve several structures. List the file's registered
// vocabulary until the editor explicitly selects a particular placement.
function cms_theme_shared_slots(string $file,string $root,?array $policy=null): array {
    $spec=cms_theme_manifest($root)['files'][$file]??null;
    $fields=[];$features=[];
    if ($spec===null) return [$fields,$features];
    $policy??=cms_function_policy();
    foreach(cms_theme_slot_labels() as $key=>$label) {
        $flag=cms_presentation_catalog()['fields'][$key][1];
        if (in_array($key,$spec[2],true)&&($policy[$flag]??null)!=='deny') $fields[$key]=cms_t($label);
    }
    if ($file==='blocks/core-content.php') foreach(cms_content_output_functions() as $key=>[$flag,$label]) {
        if (($policy[$flag??$key]??null)==='deny') continue;
        if ($key==='feed_links'&&($policy['rss']??null)==='deny'&&($policy['json']??null)==='deny') continue;
        $features[$key]=cms_t($label);
    }
    return [$fields,$features];
}
// Availability is about the selected placement, not about all functions in PHP.
function cms_theme_slots(string $file,string $view,array $config,array $fields,?string $root=null,?array $policy=null): array {
    if (!in_array($view,cms_theme_file_views($file,$root),true)) return [];
    $layout=cms_content_layout_config($config);$mode=$config['view']??'';$detail=($view!==$mode);
    if (cms_theme_content_view(['mode'=>$mode,'detail'=>$detail])!==$view) return [];
    $flags=cms_theme_material_flags($layout,$mode,$policy);$slots=cms_theme_manifest($root)['files'][$file][2];$out=[];
    $fields=array_filter($fields,static fn($f)=>!empty($f['public'])&&empty($f['archived']));
    $fields=cms_content_layout_select($fields,$detail?$layout['detail_fields']:$layout['preview_fields']);
    $imageKey=cms_content_layout_index($fields)[$layout['image_field']]??null;
    $imageAvailable=false;
    foreach($fields as $id=>$field) if (($field['field_type']??'')==='image'&&($layout['image_field']==='*'||$id===$imageKey)) {$imageAvailable=true;break;}
    foreach(cms_theme_slot_labels() as $key=>$label) {
        if (!in_array($key,$slots,true)||isset($flags[$key])&&!$flags[$key]) continue;
        if (!cms_theme_slot_context($key,$view,$mode,$detail,$layout,$policy)||($key==='image'&&!$imageAvailable)) continue;
        $out[$key]=cms_t($label);
    }
    if (in_array('fields',$slots,true)&&($detail||!empty($config['show_fields']))) {
        foreach($fields as $key=>$field) $out['field:'.$key]=$field['title'];
    }
    return $out;
}
// The only source for insertable field values is the authorized view model.
// This helper cannot open records, files or links by identifiers from a template.
function cms_theme_field(array $model,string $view,array $item,string $key): string {
    if (cms_theme_content_view($model)!==$view) return '';
    $file=cms_theme_content_path($view,cms_active_theme_root());$slots=cms_theme_manifest(cms_active_theme_root())['files'][$file][2]??[];
    if (str_starts_with($key,'field:')) {
        if (!in_array('fields',$slots,true)||empty($model['detail'])&&array_key_exists('show_fields',$model)&&!$model['show_fields']) return '';
        $fields=$item['attributes']??[];$selector=substr($key,6);
        $id=cms_content_layout_index($fields)[$selector]??null;
        if ($id===null||!isset($fields[$id])) return '';
        $f=$fields[$id];$part=cms_theme_source_file(cms_active_theme_root(),'blocks/common/content-field-value.php');
        if ($part===null) return '';
        ob_start();try {require $part;return ob_get_contents();} finally {ob_end_clean();}
    }
    if (!in_array($key,$slots,true)||array_key_exists($key,$model['flags']??[])&&!$model['flags'][$key]) return '';
    if (!cms_theme_slot_context($key,$view,$model['mode'],!empty($model['detail']),$model['layout']??[])) return '';
    if ($key==='body') return !empty($model['detail'])?(string)($item['body']??''):'';
    if ($key==='image') {
        if (empty($item['image'])) return '';
        $part=cms_theme_file(cms_active_theme_root(),'blocks/common/image.php');
        if ($part===null) return '';
        ob_start();try {require $part;return ob_get_contents();} finally {ob_end_clean();}
    }
    return isset(cms_presentation_catalog()['fields'][$key])?cms_h($item[$key==='type'?'type_label':$key]??(match($key){'author'=>'—','replies'=>0,default=>''})):'';
}

function cms_theme_feature_slots(string $file,string $view,array $config,?array $type,?string $root=null,?array $policy=null): array {
    if ($file!=='blocks/core-content.php'||!in_array($view,cms_theme_file_views($file,$root),true)) return [];
    $mode=$config['view']??'';$detail=$view!==$mode;$layout=cms_content_layout_config($config);
    if (cms_theme_content_view(['mode'=>$mode,'detail'=>$detail])!==$view) return [];
    $out=[];
    foreach(cms_content_output_functions() as $key=>[$setting,$label,$context,$path,$auto,$gate]) {
        if (!cms_content_output_context($key,$detail)||!cms_content_output_enabled($layout,$mode,$key,$policy)) continue;
        if ($gate==='submit'&&(!cms_content_author_action_available($config,'content_submit',$policy)||empty($type['allow_create']))) continue;
        if ($gate==='comments'&&(!cms_content_author_action_available($config,'content_comment',$policy)||($type!==null&&empty($type['comments'])))) continue;
        if ($gate==='feed'&&!cms_content_feed_formats($config,$policy)) continue;
        $out[$key]=cms_t($label);
    }
    return $out;
}
// Diagnose literal calls emitted by the editor. This is context advice, not a PHP sandbox.
function cms_theme_context_notices(string $source,array $slots,array $features,array $moduleSlots=[]): array {
    $tokens=array_values(array_filter(token_get_all($source,TOKEN_PARSE),static fn($t)=>!is_array($t)||!in_array($t[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true)));
    $notices=[];
    for($i=0;$i<count($tokens);++$i) {
        $t=$tokens[$i];if (!is_array($t)||$t[0]!==T_STRING) continue;
        $call=match($t[1]) {
            'cms_theme_field'=>[['(','$m',',','$view',',','$item',','],$slots],
            'cms_theme_feature'=>[['(','$m',',','$view',',','$block',','],$features],
            'cms_theme_module_feature'=>[['(','$block',','],$moduleSlots],default=>null
        };
        if ($call===null) continue;
        [$expected,$available]=$call;$length=count($expected);
        $actual=array_map(static fn($v)=>is_array($v)?$v[1]:$v,array_slice($tokens,$i+1,$length));
        if ($actual!==$expected) continue;
        $literal=$tokens[$i+$length+1]??null;
        if (!is_array($literal)||$literal[0]!==T_CONSTANT_ENCAPSED_STRING||($tokens[$i+$length+2]??null)!==')') continue;
        $value=substr($literal[1],1,-1);
        if (!isset($available[$value])) $notices[$t[1].': '.$value]=true;
    }
    return array_keys($notices);
}
function cms_theme_module_slots(string $file,?callable $enabled=null,array $modes=[],?array $policy=null): array {
    $module=cms_presentation_module_files()[$file]??null;
    $enabled??=static fn(string $id): bool=>cms_presentation_provider_ready($id);
    return $module!==null&&$file==='blocks/'.cms_presentation_module_view($module).'.php'&&$enabled($module)?
        array_filter(cms_presentation_module_blocks()[$module][2],static fn($slot)=>cms_module_output_allowed($modes,$module,$slot,$policy),ARRAY_FILTER_USE_KEY):[];
}
function cms_theme_snippet_label(string $file,string $label): string {
    $id=cms_presentation_module_files()[$file]??null;
    return $id===null?cms_t($label):cms_presentation_module_label($id,$label);
}
// Non-material examples use only the variables and helpers provided by their own file.
function cms_theme_general_snippets(string $file,?callable $enabled=null,array $modes=[],?array $policy=null): array {
    $module=cms_presentation_module_files()[$file]??null;
    $enabled??=static fn(string $id): bool=>cms_presentation_provider_ready($id);
    if ($module!==null&&(!$enabled($module)||!cms_module_placement_allowed($modes,$module,$policy))) return [];
    $out=cms_presentation_catalog()['examples'][$file]??[];
    foreach(cms_theme_module_slots($file,static fn()=>true,$modes,$policy) as $key=>[$label])
        $out[$label]='<?= cms_theme_module_feature($block, '.var_export($key,true).') ?>';
    return $out;
}
// These fragments share the same validated view model as the stock template.
// A template cannot turn an unavailable operation into a permitted one.
function cms_theme_feature(array $m,string $view,array $block,string $key): string {
    if (cms_theme_content_view($m)!==$view||!isset(cms_theme_collection_contracts()[$m['mode']??''])) return '';
    $spec=cms_content_output_functions()[$key]??null;
    if ($spec===null||!cms_content_output_enabled(cms_content_layout_config($m['layout']??[]),$m['mode'],$key)) return '';
    if (!cms_content_output_context($key,!empty($m['detail']))) return '';
    $root=$block['theme_root']??cms_active_theme_root();
    $file=$key==='pagination'?cms_theme_variant_file($root,'pagination',$block['pagination_variant']??null,$spec[3]):cms_theme_source_file($root,$spec[3]);
    if ($file===null) return '';
    $form=$m['form']??['allowed'=>false];
    ob_start();try {require $file;return ob_get_contents();} finally {ob_end_clean();}
}
// All values come from the already authorized block model, not storage or a request.
function cms_theme_module_feature(array $block,string $key): string {
    $view=$block['view']??'';if (!is_string($view)) return '';
    $module=cms_presentation_module_files()['blocks/'.$view.'.php']??null;
    if ($module===null||cms_presentation_module_view($module)!==$view) return '';
    if (str_starts_with($view,'ext-')&&!cms_presentation_provider_ready($module)) return '';
    $spec=cms_presentation_module_blocks()[$module][2][$key]??null;
    if ($spec===null||!cms_module_output_allowed($block['module_output']??[],$module,$key)) return '';
    [$label,$kind,$target]=$spec;$m=$block['data']??[];
    if ($kind==='text') return is_string($m[$target]??null)?cms_h($m[$target]):'';
    if ($kind==='links') {
        require_once dirname(__DIR__).'/publication-url.php';
        $links=[];foreach(is_array($m[$target]??null)?$m[$target]:[] as $entry) {
            if (!is_array($entry)||!is_string($url=$entry['url']??null)||!is_string($entry['title']??null)) continue;
            if (!preg_match('~^/(?!/)[^\x00-\x20\x7f\\\\]*$~D',$url)) $url=sps_publication_external_url($url);
            if ($url!=='') $links[]=['href'=>$url,'title'=>$entry['title']];
        }
        $part=cms_theme_file($block['theme_root']??cms_active_theme_root(),'blocks/common/links.php');
        if ($part===null) return '';
        ob_start();try {require $part;return ob_get_contents();} finally {ob_end_clean();}
    }
    if ($kind!=='partial') {
        $form=$m['form']??[];$chat=$m['selected']??null;
        if (empty($form['allowed'])||!is_array($chat)||($chat['state']??null)!=='active') return '';
        $tr=static fn($k)=>cms_mt($module,$k);$guest=($m['audience']??'registered')==='guest';$support=!$guest&&($chat['kind']??'')==='support';
    }
    $root=$block['theme_root']??cms_active_theme_root();
    $partial=$target==='pagination'?'blocks/pagination.php':cms_presentation_partial($view,$target);
    $file=$target==='pagination'?cms_theme_variant_file($root,'pagination',$block['pagination_variant']??null,$partial):cms_theme_source_file($root,$partial);
    if ($file===null) return '';
    ob_start();try {require $file;return ob_get_contents();} finally {ob_end_clean();}
}
