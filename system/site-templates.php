<?php
require_once __DIR__.'/core/theme-contract.php';
require_once __DIR__.'/core/locale.php';
// One deployment-owned theme catalogue. It never consults module activation,
// module records, request-supplied paths or an installed database.
function sps_site_template_discovery(): array {
    static $catalog=null;
    if ($catalog!==null) return $catalog;
    $site=dirname(__DIR__);
    $file=$site.'/templates/themes.json';
    $invalid=['themes'=>[],'errors'=>['@catalog'=>'Invalid theme catalogue.']];
    if (!is_file($file)||realpath($file)!==$file||!is_readable($file)) return $catalog=$invalid;
    try {$names=json_decode(file_get_contents($file),true,16,JSON_THROW_ON_ERROR);}
    catch(Throwable $e) {return $catalog=$invalid;}
    if (!is_array($names)||array_is_list($names)) return $catalog=$invalid;
    $out=[];$errors=[];
    foreach ($names as $id=>$label) {
        if (!is_string($id)||!preg_match('/^[a-z][a-z0-9-]*$/D',$id)||$id==='admin'||!is_string($label)||trim($label)==='') {
            $errors[]='Invalid theme registration.';continue;
        }
        $directory='templates/'.$id;$root=$site.'/'.$directory;
        if (realpath($root)!==$root||!is_dir($root)) {$errors[]='Theme directory unavailable.';continue;}
        try {
            $required=cms_theme_members($root);
            foreach ($required as $name) {
                $path=$root.'/'.$name;
                if (realpath($path)!==$path||!is_file($path)||!is_readable($path)) throw new RuntimeException('Theme file unavailable.');
            }
            cms_theme_neutral_avatar($root);
        } catch(Throwable $e) {$errors[]='Invalid or incomplete theme.';continue;}
        $out[$id]=['label'=>$label,'directory'=>$directory,'version'=>cms_theme_manifest($root)['version']??''];
    }
    if (!isset($names['base-minimal'])) $errors[]='Missing base theme registration.';
    return $catalog=['themes'=>$out,'errors'=>$errors];
}
function sps_site_template_catalog(): array {
    $out=sps_site_template_discovery()['themes'];
    foreach ($out as $id=>&$theme) {
        $theme['label']=cms_tt($id,'title',null,$theme['label']);
        $theme['description']=cms_tt($id,'description',null,'');
    }
    unset($theme);
    return $out;
}
function sps_site_template_root($stored): string {
    $catalog=sps_site_template_discovery()['themes'];
    $id=is_string($stored)&&isset($catalog[$stored])?$stored:sps_site_template_current($stored);
    $directory=$catalog[$id]['directory']??'';
    $root=dirname(__DIR__).'/'.$directory;
    if (!preg_match('~^templates/[a-z][a-z0-9-]*$~D',$directory)||realpath($root)!==$root) throw new RuntimeException('Theme unavailable.');
    return $root;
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
    return is_string($id) && isset(sps_site_template_discovery()['themes'][$id]);
}
function sps_site_template_current($stored): string {
    $catalog=sps_site_template_discovery()['themes'];
    if (is_string($stored)) {
        if (isset($catalog[$stored])) return $stored;
    }
    // A missing theme never selects a PHP path; choose the first complete registered theme.
    return array_key_first($catalog) ?? '';
}
function sps_site_layout_options(string $theme): array {
    $catalog=sps_site_template_discovery()['themes'];
    if (!isset($catalog[$theme])) return [];
    return ['def/template'=>cms_t('theme_default_layout')];
}
function sps_site_layout_valid($layout,string $theme): bool {
    return $layout==='def/template'&&sps_site_template_valid($theme);
}
function sps_site_layout_handler($stored,$layout): string {
    return sps_site_template_current($stored);
}

function sps_site_layout_editor_value($layout,string $theme): string {
    if (!is_string($layout)) return 'def/template';
    $options=sps_site_layout_options($theme);
    if (isset($options[$layout])) return $layout;
    return 'def/template';
}

// Theme capabilities are selected by deployment metadata, not request parameters.
