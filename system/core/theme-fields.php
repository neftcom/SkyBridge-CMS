<?php
// The runtime renderer and template help share the same presentation contract.
require_once __DIR__.'/theme-contract.php';
require_once __DIR__.'/content-layout.php';
function cms_theme_material_flags(array $layout,string $mode): array {
    $editorial=in_array($mode,['feed','blog','forum','documents'],true);
    return ['summary'=>cms_content_layout_flag($layout,'show_summary',true),
        'type'=>cms_content_layout_flag($layout,'show_type',$mode==='table'),
        'date'=>cms_content_layout_flag($layout,'show_date',$editorial),
        'author'=>cms_content_layout_flag($layout,'show_author',$editorial)];
}
function cms_theme_thumbnail_enabled(array $layout,string $mode): bool {
    $caps=cms_theme_collection_contracts()[$mode][2]??[];
    return $layout['image_position']!=='none'&&$layout['image_field']!=='-'&&in_array('thumbnail',$caps,true)&&
        (in_array('visual',$caps,true)||$layout['image_field']!=='*'||$layout['image_position']!=='top');
}
function cms_theme_file_views(string $file): array {
    $spec=cms_theme_contract()[$file]??null;
    return $spec===null?[]:array_values(array_unique([...$spec[1],...$spec[3]]));
}
function cms_theme_slot_labels(): array {
    return ['title'=>'title','summary'=>'description','type'=>'content_types','date'=>'material_date','author'=>'content_author',
        'image'=>'content_image_field','body'=>'body','event_date'=>'content_event_date','replies'=>'content_replies'];
}
// Availability is about the selected placement, not about all functions in PHP.
function cms_theme_slots(string $file,string $view,array $config,array $fields): array {
    if (!in_array($view,cms_theme_file_views($file),true)) return [];
    $layout=cms_content_layout_config($config);$mode=$config['view']??'';$detail=($view!==$mode);
    if (cms_theme_content_view(['mode'=>$mode,'detail'=>$detail])!==$view) return [];
    $flags=cms_theme_material_flags($layout,$mode);$slots=cms_theme_contract()[$file][2];$out=[];
    $fields=array_filter($fields,static fn($f)=>!empty($f['public'])&&empty($f['archived']));
    $fields=cms_content_layout_select($fields,$detail?$layout['detail_fields']:$layout['preview_fields']);
    $imageKey=cms_content_layout_index($fields)[$layout['image_field']]??null;
    $imageAvailable=false;
    foreach($fields as $id=>$field) if (($field['field_type']??'')==='image'&&($layout['image_field']==='*'||$id===$imageKey)) {$imageAvailable=true;break;}
    foreach(cms_theme_slot_labels() as $key=>$label) {
        if (!in_array($key,$slots,true)||isset($flags[$key])&&!$flags[$key]) continue;
        if ($key==='image'&&(!$imageAvailable||!cms_theme_thumbnail_enabled($layout,$mode)||!in_array($view,['list','cards','blog','directory','catalog','feed','gallery','article-detail','catalog-detail','gallery-photo'],true))) continue;
        if ($key==='body'&&!$detail||$key==='event_date'&&$mode!=='agenda'||$key==='replies'&&($view!=='forum'||!cms_content_output_enabled($layout,$mode,'discussion'))) continue;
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
    $file=cms_theme_content_path($view);$slots=cms_theme_contract()[$file][2]??[];
    if (str_starts_with($key,'field:')) {
        if (!in_array('fields',$slots,true)||empty($model['detail'])&&array_key_exists('show_fields',$model)&&!$model['show_fields']) return '';
        $fields=$item['attributes']??[];$selector=substr($key,6);
        $id=cms_content_layout_index($fields)[$selector]??null;
        if ($id===null||!isset($fields[$id])) return '';
        $f=$fields[$id];$part=cms_theme_source_file(dirname(__DIR__,2).'/templates/base-minimal','blocks/common/content-field-value.php');
        if ($part===null) return '';
        ob_start();try {require $part;return ob_get_contents();} finally {ob_end_clean();}
    }
    if (!in_array($key,$slots,true)||array_key_exists($key,$model['flags']??[])&&!$model['flags'][$key]) return '';
    if ($key==='replies'&&!cms_content_output_enabled(cms_content_layout_config($model['layout']??[]),$model['mode'],'discussion')) return '';
    if ($key==='body') return !empty($model['detail'])?(string)($item['body']??''):'';
    if ($key==='image') return !empty($item['image'])?'<img class="cms-content-image" loading="lazy" decoding="async" src="'.cms_h($item['image']).'" alt="'.cms_h($item['title']??'').'">':'';
    if ($key==='event_date'&&($model['mode']??null)!=='agenda'||$key==='replies'&&$view!=='forum') return '';
    return isset(cms_theme_slot_labels()[$key])?cms_h($item[$key==='type'?'type_label':$key]??(match($key){'author'=>'—','replies'=>0,default=>''})):'';
}

function cms_theme_feature_slots(string $file,string $view,array $config,?array $type): array {
    if ($file!=='blocks/core-content.php'||!in_array($view,cms_theme_file_views($file),true)) return [];
    $mode=$config['view']??'';$detail=$view!==$mode;$layout=cms_content_layout_config($config);
    if (cms_theme_content_view(['mode'=>$mode,'detail'=>$detail])!==$view) return [];
    $out=[];
    foreach(cms_content_output_functions() as $key=>[$setting,$label,$context,$path]) {
        if (($context==='detail')!==$detail||!cms_content_output_enabled($layout,$mode,$key)) continue;
        if ($key==='submission'&&(empty($config['accept_entries'])||empty($type['allow_create']))) continue;
        if ($key==='discussion'&&$type!==null&&empty($type['comments'])) continue;
        if ($key==='feed_links'&&($config['feed_format']??'off')==='off') continue;
        $out[$key]=cms_t($label);
    }
    return $out;
}
// Diagnose literal calls emitted by the editor. This is context advice, not a PHP sandbox.
function cms_theme_context_notices(string $source,array $slots,array $features): array {
    $tokens=array_values(array_filter(token_get_all($source,TOKEN_PARSE),static fn($t)=>!is_array($t)||!in_array($t[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true)));
    $notices=[];
    for($i=0;$i+9<count($tokens);++$i) {
        $t=$tokens[$i];if (!is_array($t)||$t[0]!==T_STRING||!in_array($t[1],['cms_theme_field','cms_theme_feature'],true)) continue;
        $field=$t[1]==='cms_theme_field';$expected=['(','$m',',','$view',',',$field?'$item':'$block',','];
        $actual=array_map(static fn($v)=>is_array($v)?$v[1]:$v,array_slice($tokens,$i+1,7));
        if ($actual!==$expected) continue;
        $literal=$tokens[$i+8];
        if (!is_array($literal)||$literal[0]!==T_CONSTANT_ENCAPSED_STRING||$tokens[$i+9]!==')') continue;
        $value=substr($literal[1],1,-1);
        if (!isset(($field?$slots:$features)[$value])) $notices[$t[1].': '.$value]=true;
    }
    return array_keys($notices);
}
// Non-material examples use only the variables and helpers provided by their own file.
function cms_theme_general_snippets(string $file): array {
    return match($file) {
        'site/page.php'=>[
            'title'=>'<?= cms_h($vm[\'heading\']) ?>',
            'body'=>'<?php if ($vm[\'translatedBody\'] !== null) echo cms_h($vm[\'translatedBody\']); else echo $vm[\'bodyHtml\']; ?>',
            'content_view'=>'<?php foreach ($vm[\'blocks\'] as $block) cms_theme_render_block(dirname(__DIR__), $block); ?>'
        ],
        'common/chrome.php'=>[
            'site'=>'<?= cms_h(base_minimal_name($config)) ?>',
            'language'=>'<?= cms_language_switch() ?>'
        ],
        'site/search.php'=>[
            'found'=>'<?= cms_h($search[\'total\']) ?>',
            'search'=>'<?= cms_h($search[\'q\']) ?>',
            'pages'=>'<?= cms_h($search[\'number\']) ?> / <?= cms_h($search[\'pages\']) ?>'
        ],
        'account/index.php'=>[
            'title'=>'<?= cms_h($vm[\'title\']) ?>',
            'account'=>'<?php if ($vm[\'authorized\']) echo cms_h($vm[\'login\']); ?>'
        ],
        'account/content-management.php'=>[
            'title'=>'<?= cms_h($m[\'title\'] ?? \'\') ?>',
            'content_records'=>'<?php if ($m[\'entries\']) echo cms_h($m[\'entries\'][\'total\']); ?>',
            'content_moderation'=>'<?php if ($m[\'queue\']) echo cms_h($m[\'queue\'][\'total\']); ?>'
        ],
        'blocks/text.php'=>[
            'title'=>'<?= cms_h($block[\'data\'][\'title\']) ?>',
            'body'=>'<?= cms_h($block[\'data\'][\'body\']) ?>'
        ],
        'blocks/sitemap.php'=>[
            'title'=>'<?= cms_h($block[\'data\'][\'title\']) ?>',
            'links'=>'<?php foreach ($block[\'data\'][\'items\'] as $entry): ?><a href="<?= cms_h($entry[\'url\']) ?>"><?= cms_h($entry[\'title\']) ?></a><?php endforeach; ?>',
            'pages'=>'<?php require __DIR__.\'/pagination.php\'; ?>'
        ],
        'blocks/pagination.php'=>['pages'=>'<?= cms_h($block[\'data\'][\'number\']) ?> / <?= cms_h($block[\'data\'][\'pages\']) ?>'],
        'blocks/chat.php'=>[
            'title'=>'<?= cms_h($m[\'title\']) ?>',
            'message'=>'<?php if ($m[\'notice\'] !== \'\') echo cms_h($m[\'notice\']); ?>'
        ],
        'blocks/chat-messages.php'=>[
            'content_author'=>'<?= cms_h($label($message[\'kind\'], $message[\'author\'] ?? null)) ?>',
            'message'=>'<?= cms_h($message[\'body\']) ?>'
        ],
        'blocks/chat-search.php'=>[
            'found'=>'<?= cms_h($search[\'total\']) ?>',
            'message'=>'<?= cms_h($hit[\'body\']) ?>'
        ],
        'blocks/common/content-field-value.php'=>['title'=>'<?= cms_h($f[\'title\']) ?>'],
        'blocks/common/form.php'=>['content_form'=>'<?php if ($input = $m[\'form_input\'] ?? null) { $fields=$input[\'fields\']; require dirname(__DIR__,3).\'/components/typed-form-fields.php\'; } ?>'],
        'account/personal-files.php'=>[
            'file_upload'=>'<?php $upload=$personal[\'upload\']; $upload[\'name\']=\'file\'; require dirname(__DIR__,2).\'/components/file-upload.php\'; ?>',
            'files'=>'<?php foreach ($personal[\'items\'] as $file): ?><a href="<?= cms_h($file[\'href\']) ?>"><?= cms_h($file[\'name\']) ?></a><?php endforeach; ?>'
        ],
        default=>[]
    };
}
// These fragments share the same validated view model as the stock template.
// A template cannot turn an unavailable operation into a permitted one.
function cms_theme_feature(array $m,string $view,array $block,string $key): string {
    if (cms_theme_content_view($m)!==$view||!isset(cms_theme_collection_contracts()[$m['mode']??''])) return '';
    $spec=cms_content_output_functions()[$key]??null;
    if ($spec===null||!cms_content_output_enabled(cms_content_layout_config($m['layout']??[]),$m['mode'],$key)) return '';
    if (($spec[2]==='detail')!==!empty($m['detail'])&&$key!=='filters') return '';
    $file=cms_theme_source_file(dirname(__DIR__,2).'/templates/base-minimal',$spec[3]);if ($file===null) return '';
    $form=$m['form']??['allowed'=>false];
    ob_start();try {require $file;return ob_get_contents();} finally {ob_end_clean();}
}
