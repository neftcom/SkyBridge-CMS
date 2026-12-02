<?php
require_once __DIR__.'/site-profile.php';
require_once __DIR__.'/core/theme-contract.php';
// Registry-owned theme choices. No filesystem discovery, user paths or
// layout-specific modules are admitted as global templates.
function sps_site_template_catalog(): array {
    $out=[];
    foreach (Module::registry() as $id=>$def) {
        $theme=$def['theme'] ?? null;
        if (!is_array($theme) || !Module::isTemlate($id)) continue;
        if (sps_site_is_generic() && empty($theme['minimal'])) continue;
        if (defined('DR')) foreach ($theme['required_files'] ?? [] as $relative) {
            $path=DR.'/'.$relative;
            if (!is_file($path) || realpath($path)!==$path) continue 2;
        }
        $out[$id]=$theme;
    }
    return $out+sps_external_themes();
}
// Only a deployment-owned catalog may register a directory as a theme.
function sps_external_themes(): array {
    static $catalog=null;
    if ($catalog!==null) return $catalog;
    $site=defined('DR')?DR:dirname(__DIR__);
    $file=$site.'/templates/themes.json';
    if (!is_file($file)||realpath($file)!==$file) return $catalog=[];
    $names=json_decode(file_get_contents($file),true);
    $out=[];
    foreach (is_array($names)?$names:[] as $id=>$label) {
        if (!is_string($id)||!preg_match('/^[a-z][a-z0-9-]*$/D',$id)||in_array($id,['admin','base-minimal'],true)
            ||!is_string($label)||trim($label)==='') continue;
        $directory='templates/'.$id;$root=$site.'/'.$directory;
        if (realpath($root)!==$root||!is_dir($root)) continue;
        try {$manifest=cms_theme_manifest($root);} catch (Throwable) {continue;}
        $optional=array_map(static fn($key)=>'blocks/'.$key.'.php',array_keys(sps_site_widget_labels()));
        $baseFiles=array_filter(array_keys(cms_theme_contract()),static fn($name)=>!str_starts_with($name,'blocks/variants/'));
        $required=array_unique([...array_diff($baseFiles,$optional),...array_keys($manifest['files']),
            ...array_map(static fn($v)=>'components/'.$v,array_keys(cms_theme_components())),
            ...cms_theme_locale_files(),'components/icons/site.svg','components/icons/play.svg']);
        foreach ($required as $name) {
            $path=$root.'/'.$name;
            if (realpath($path)!==$path||!is_file($path)||!is_readable($path)) continue 2;
        }
        $out[$id]=['label'=>$label,'directory'=>$directory,'minimal'=>true,'layouts'=>[]];
    }
    return $catalog=$out;
}
function sps_site_template_root($stored): string {
    static $roots=[];
    $key=is_string($stored)?$stored:'';
    if (isset($roots[$key])) return $roots[$key];
    $catalog=sps_site_template_catalog();
    $id=isset($catalog[$key])?$key:sps_site_template_current($key);
    $directory=$catalog[$id]['directory']??'';
    $root=(defined('DR')?DR:dirname(__DIR__)).'/'.$directory;
    if (!preg_match('~^templates/[a-z][a-z0-9_-]*$~D',$directory)||realpath($root)!==$root) throw new RuntimeException('Theme unavailable.');
    return $roots[$key]=$root;
}
function sps_site_widget_labels(): array {
    return ['breadcrumbs'=>'nav_trail','header-search'=>'nav_header_search','section-directory'=>'nav_sections','page-tabs'=>'nav_page_tabs'];
}
function sps_site_widget_forms(string $root,bool $scoped): array {
    $out=[];
    foreach (sps_site_widget_labels() as $key=>$label) {
        if ($scoped&&$key==='section-directory') continue;
        $forms=cms_theme_block_forms($root,$key);
        if ($forms) $out[$key]=['label'=>$label,'forms'=>$forms];
    }
    return $out;
}
// Display variants belong to the registered theme. Breadcrumbs are a separate placement.
function sps_navigation_views($stored): array {
    return cms_theme_block_forms(sps_site_template_root($stored),'navigation');
}
function sps_site_template_valid($id): bool {
    return is_string($id) && isset(sps_site_template_catalog()[$id]);
}
function sps_site_template_current($stored): string {
    $catalog=sps_site_template_catalog();
    if (is_string($stored)) {
        if (isset($catalog[$stored])) return $stored;
        foreach ($catalog as $id=>$theme)
            if (isset($theme['layouts'][$stored])) return $id;
    }
    // Compatibility for old missing/default template identifiers.
    return array_key_first($catalog) ?? '';
}
function sps_site_layout_options(string $theme): array {
    $catalog=sps_site_template_catalog();
    if (!isset($catalog[$theme])) return [];
    $out=['def/template'=>'Обычная страница (по умолчанию)'];
    foreach ($catalog[$theme]['layouts'] as $id=>$label)
        if (Module::isTemlate($id)) $out[$id]=$label;
    return $out;
}
function sps_site_layout_valid($layout,string $theme): bool {
    return is_string($layout) && ($layout===$theme || isset(sps_site_layout_options($theme)[$layout]))
        && sps_site_template_valid($theme);
}
function sps_site_layout_handler($stored,$layout): string {
    $theme=sps_site_template_current($stored);
    if ($theme==='') return '';
    // Global theme IDs in legacy page records do not pin a page to that theme.
    $selected=sps_site_layout_editor_value($layout,$theme);
    return $selected==='def/template'?$theme:$selected;
}

function sps_site_layout_editor_value($layout,string $theme): string {
    if (!is_string($layout)) return 'def/template';
    $options=sps_site_layout_options($theme);
    if (isset($options[$layout])) return $layout;
    return 'def/template';
}

// Theme capabilities are selected by deployment metadata, not request parameters.
