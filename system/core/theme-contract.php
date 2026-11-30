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
function cms_theme_manifest(): array {
    static $files=null;
    if ($files!==null) return $files;
    $path=dirname(__DIR__,2).'/templates/base-minimal/template.json';
    if (realpath($path)!==$path||!is_file($path)) throw new RuntimeException('Template contract unavailable.');
    $manifest=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
    if (($manifest['schema']??null)!=='sps.theme'||!is_array($manifest['files']??null)) throw new RuntimeException('Invalid template contract.');
    $views=[];$known=cms_theme_content_views();
    foreach($manifest['files'] as $name=>$spec) {
        if (!is_string($name)||str_starts_with($name,'components/')||!preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*\.(?:php|css|js)$~D',$name)||
            !is_array($spec)||!array_is_list($spec)||count($spec)!==4||!is_string($spec[0])) throw new RuntimeException('Invalid template file descriptor.');
        foreach([1,2,3] as $i) if (!is_array($spec[$i])||!array_is_list($spec[$i])) throw new RuntimeException('Invalid template context.');
        foreach([...$spec[1],...$spec[3]] as $view) if (!in_array($view,$known,true)) throw new RuntimeException('Unknown template view.');
        foreach($spec[1] as $view) {
            if (isset($views[$view])) throw new RuntimeException('Duplicate template view.');
            $views[$view]=$name;
        }
    }
    if (array_diff($known,array_keys($views))) throw new RuntimeException('Incomplete template contract.');
    $components=$manifest['components']??null;
    if (!is_array($components)||array_is_list($components)) throw new RuntimeException('Invalid shared component contract.');
    foreach($components as $name=>$spec) {
        if (!is_string($name)||!preg_match('/^[a-zA-Z0-9_-]+\.php$/D',$name)||!is_array($spec)||!array_is_list($spec)||count($spec)!==3||
            !is_string($spec[0])||!in_array($spec[1],['shared','public','account','admin'],true)||!is_array($spec[2])||!array_is_list($spec[2]))
            throw new RuntimeException('Invalid shared component descriptor.');
        foreach($spec[2] as $caller) if (!is_string($caller)||!preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*\.php$~D',$caller)) throw new RuntimeException('Invalid component caller.');
    }
    return $files=$manifest;
}
function cms_theme_contract(): array {return cms_theme_manifest()['files'];}
function cms_theme_components(): array {return cms_theme_manifest()['components'];}
// Locale sources are editable as private drafts, never executable view paths.
function cms_theme_locale_files(bool $installed=false): array {
    require_once __DIR__.'/dictionary.php';
    $langs=CMS_LOCALE_IDS;
    if ($installed) foreach(array_keys(cms_locale_names()) as $lang)
        if (!in_array($lang,$langs,true)&&cms_locale_file(dirname(__DIR__,2).'/templates/base-minimal/locales/'.$lang.'.txt')) $langs[]=$lang;
    return ['locales/ids.json',...array_map(static fn($lang)=>'locales/'.$lang.'.txt',$langs)];
}
function cms_theme_locale_validate_bundle(array $sources,array $original): void {
    require_once __DIR__.'/dictionary.php';
    $dir=dirname(__DIR__,2).'/templates/base-minimal/locales';
    if (array_diff(cms_theme_locale_files(true),array_keys($sources))||array_diff(array_keys($sources),cms_theme_locale_files(true)))
        throw new InvalidArgumentException('Incomplete template locale bundle.');
    $index=cms_locale_index_decode($sources['locales/ids.json'],$dir);
    foreach($original['ids'] as $key=>$id) if (($index['ids'][$key]??null)!==$id)
        throw new InvalidArgumentException('Existing locale positions must not change.');
    foreach($index['ids'] as $key=>$id) if (!isset($original['ids'][$key])&&$id>0&&$id<=$original['count'])
        throw new InvalidArgumentException('New locale positions must be appended.');
    foreach($sources as $file=>$raw) if ($file!=='locales/ids.json') cms_locale_rows_decode($raw,$index['count']);
}
// All editor paths are deployment-owned. Shared components never become public dispatch views.
function cms_theme_editor_files(): array {
    $out=cms_theme_contract();
    foreach(cms_theme_components() as $name=>$spec) $out['components/'.$name]=[$spec[0],[],[],[]];
    foreach(cms_theme_locale_files(true) as $file) $out[$file]=[$file==='locales/ids.json'?'Locale key index':'Template language: '.basename($file,'.txt'),[],[],[]];
    return $out;
}
function cms_theme_editor_id($file): ?string {
    if (!is_string($file)||!isset(cms_theme_editor_files()[$file])) return null;
    return str_starts_with($file,'components/')?$file:'base-minimal/'.$file;
}
function cms_theme_editor_source(string $root,$file): ?string {
    $id=cms_theme_editor_id($file);if ($id===null) return null;
    $path=rtrim($root,'/').'/'.$id;
    return realpath($path)===$path&&is_file($path)&&is_readable($path)?$path:null;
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
    return [...array_map(static fn($file)=>$prefix.$file,['template.json',...array_keys(cms_theme_contract()),...cms_theme_locale_files()]),...array_map(static fn($file)=>'templates/components/'.$file,array_keys(cms_theme_components())),'system/core/theme-contract.php','system/core/theme-fields.php'];
}
