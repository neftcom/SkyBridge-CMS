<?php
// Template entrypoints are deployment-owned. Data models select keys, never paths.
// SPDX-License-Identifier: MIT
// One registry covers every collection and its corresponding detail surface.
// A type never chooses a PHP filename; a validated placement chooses a view.
function cms_theme_collection_contracts(): array {
    return [
        'list'=>['content_list','article-detail',['thumbnail']],'cards'=>['content_cards','catalog-detail',['visual','thumbnail','fields']],
        'table'=>['content_table','record-detail',['fields']],'feed'=>['content_feed','article-detail',['visual','thumbnail','fields']],
        'forum'=>['forum','forum-topic',[]],'gallery'=>['gallery','gallery-photo',['visual','thumbnail']],
        'blog'=>['content_blog','article-detail',['visual','thumbnail']],'directory'=>['content_directory','catalog-detail',['visual','thumbnail','fields']],
        'documents'=>['content_documents','record-detail',['fields']],'catalog'=>['content_catalog','catalog-detail',['visual','thumbnail','fields']],
        'agenda'=>['content_agenda','event-detail',['fields']]
    ];
}
function cms_theme_content_views(): array {
    $contracts=cms_theme_collection_contracts();
    return [...array_keys($contracts),...array_values(array_unique(array_column($contracts,1))),'component','form'];
}
function cms_theme_content_view(array $model): string {
    if (($model['mode']??null)==='form') return 'form';
    if (array_key_exists('component',$model)) return is_array($model['component'])?'component':'';
    $mode=$model['mode']??null;$contracts=cms_theme_collection_contracts();
    if (!is_string($mode)||!isset($contracts[$mode])) return '';
    return !empty($model['detail'])?$contracts[$mode][1]:$mode;
}
function cms_theme_file(string $root,string $relative): ?string {
    if (!preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*/[a-zA-Z0-9_-]+\\.php$~D',$relative)) return null;
    $path=rtrim($root,'/').'/'.$relative;
    return realpath($path)===$path&&is_file($path)&&is_readable($path)?$path:null;
}
function cms_theme_content_path(string $view): ?string {
    if (!in_array($view,cms_theme_content_views(),true)) return null;
    return match($view) {
        'component'=>'blocks/component.php',
        'list','cards','blog','directory','catalog','feed'=>'blocks/content/collection.php',
        'article-detail','catalog-detail','record-detail','event-detail'=>'blocks/content/detail.php',
        'agenda','documents'=>'blocks/content/rows.php',
        default=>'blocks/content/'.$view.'.php'
    };
}
function cms_theme_content_file(string $root,string $view): ?string {
    $path=cms_theme_content_path($view);
    return $path===null?null:cms_theme_file($root,$path);
}
function cms_theme_block_file(string $root,$view): ?string {
    if (!is_string($view)||(!in_array($view,['core-content','text','chat','sitemap','unavailable'],true)
        &&!preg_match('/^ext-[a-z0-9]+(?:-[a-z0-9]+)*$/D',$view))) return null;
    return cms_theme_file($root,'blocks/'.$view.'.php');
}
function cms_theme_render_block(string $root,array $block): void {
    $file=cms_theme_block_file($root,$block['view']??null);
    if ($file===null) {
        $title=$block['data']['title']??'';
        $block['data']=['title'=>is_string($title)?$title:''];
        $file=cms_theme_block_file($root,'unavailable');
    }
    if ($file!==null) require $file;
}
// Missing mandatory partials make the template unavailable before dispatch.
function cms_theme_required_files(): array {
    $prefix='templates/base-minimal/';
    $files=['chrome.php','page.php','style.css','chat.js','search.php','account.php','personal-files.php','content-management.php',
        'blocks/core-content.php','blocks/component.php','blocks/text.php','blocks/chat.php','blocks/sitemap.php','blocks/unavailable.php',
        'blocks/pagination.php','blocks/chat-search.php','blocks/chat-messages.php','blocks/chat-compose.php','blocks/action-fields.php','blocks/content-attributes.php','blocks/content-field-value.php',
        'blocks/content/submission.php','blocks/content/discussion.php',
        'blocks/content/meta.php','blocks/content/record-fields.php','blocks/content/record-body.php'];
    foreach(cms_theme_content_views() as $view) $files[]=cms_theme_content_path($view);
    return [...array_map(static fn($file)=>$prefix.$file,array_unique($files)),'templates/components/content-choice-input.php','templates/components/typed-form-fields.php','templates/components/field-control.php','system/core/theme-contract.php'];
}
