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
function cms_theme_contract(): array {
    static $files=null;
    if ($files!==null) return $files;
    $path=dirname(__DIR__,2).'/templates/base-minimal/template.json';
    if (realpath($path)!==$path||!is_file($path)) throw new RuntimeException('Template contract unavailable.');
    $manifest=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
    if (($manifest['schema']??null)!=='sps.theme'||!is_array($manifest['files']??null)) throw new RuntimeException('Invalid template contract.');
    $views=[];$known=cms_theme_content_views();
    foreach($manifest['files'] as $name=>$spec) {
        if (!is_string($name)||!preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*\.(?:php|css|js)$~D',$name)||
            !is_array($spec)||!array_is_list($spec)||count($spec)!==4||!is_string($spec[0])) throw new RuntimeException('Invalid template file descriptor.');
        foreach([1,2,3] as $i) if (!is_array($spec[$i])||!array_is_list($spec[$i])) throw new RuntimeException('Invalid template context.');
        foreach([...$spec[1],...$spec[3]] as $view) if (!in_array($view,$known,true)) throw new RuntimeException('Unknown template view.');
        foreach($spec[1] as $view) {
            if (isset($views[$view])) throw new RuntimeException('Duplicate template view.');
            $views[$view]=$name;
        }
    }
    if (array_diff($known,array_keys($views))) throw new RuntimeException('Incomplete template contract.');
    return $files=$manifest['files'];
}
function cms_theme_content_path(string $view): ?string {
    foreach(cms_theme_contract() as $name=>$spec) if (in_array($view,$spec[1],true)) return $name;
    return null;
}
function cms_theme_source_file(string $root,$relative): ?string {
    if (!is_string($relative)||!isset(cms_theme_contract()[$relative])) return null;
    $path=rtrim($root,'/').'/'.$relative;
    return realpath($path)===$path&&is_file($path)&&is_readable($path)?$path:null;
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
    return [...array_map(static fn($file)=>$prefix.$file,['template.json',...array_keys(cms_theme_contract())]),'templates/components/content-choice-input.php','templates/components/typed-form-fields.php','templates/components/field-control.php','system/core/theme-contract.php','system/core/theme-fields.php'];
}
