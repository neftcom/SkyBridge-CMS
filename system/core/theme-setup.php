<?php
// SPDX-License-Identifier: MIT
// One theme-owned declarative recipe. No executable paths, SQL, credentials,
// cross-module calls or installation side effects during review.
require_once dirname(__DIR__).'/site-templates.php';
require_once __DIR__.'/module-catalog.php';
require_once __DIR__.'/services.php';
require_once __DIR__.'/component-settings.php';

function cms_theme_setup(string $theme): array {
    if(!sps_site_template_valid($theme)) throw new InvalidArgumentException('Unknown setup theme.');
    $m=cms_theme_manifest(sps_site_template_root($theme))['setup']??null;
    $keys=['format','core_api','product_name','default_locale','home','profiles','core_blocks','modules','module_pages','component_settings'];
    if(!is_array($m)||array_diff(array_keys($m),$keys)||array_diff($keys,array_keys($m))||
        $m['format']!==2||$m['core_api']!==CMS_MODULE_API||
        !is_string($m['product_name'])||trim($m['product_name'])===''||
        !in_array($m['default_locale'],CMS_LOCALE_IDS,true)||!is_array($m['home'])||
        !is_array($m['profiles'])||!is_array($m['core_blocks'])||!is_array($m['modules'])||
        !is_array($m['component_settings'])||!is_array($m['module_pages'])||!array_is_list($m['module_pages']))
        throw new RuntimeException('Invalid theme setup manifest: '.$theme);
    foreach(CMS_LOCALE_IDS as $lang)
        if(!is_string($m['home'][$lang]??null)||trim($m['home'][$lang])==='') throw new RuntimeException('Incomplete theme setup localization.');
    foreach($m['core_blocks'] as $id=>$pin)
        if(!cms_module_id_valid($id)||!is_array($pin)||count($pin)!==2||
            !is_int($pin['api']??null)||$pin['api']<1||!is_string($pin['version']??null)||
            !preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D',$pin['version']))
            throw new RuntimeException('Invalid theme block requirement.');
    foreach($m['modules'] as $id=>$pin)
        if(!cms_module_id_valid($id)||cms_core_package($id)||!is_array($pin)||count($pin)!==3||
            !is_int($pin['api']??null)||$pin['api']<1||!is_bool($pin['activate']??null)||
            !is_string($pin['min_version']??null)||!preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(?:-[0-9A-Za-z.-]+)?$/D',$pin['min_version']))
            throw new RuntimeException('Invalid theme module requirement.');
    foreach($m['profiles'] as $id=>$row)
        if(!is_string($id)||!is_array($row)||count($row)!==4||!is_string($row['address']??null)||
            !is_string($row['view']??null)||!in_array($row['allow_create']??null,[0,1],true)||!is_array($row['titles']??null))
            throw new RuntimeException('Invalid theme section declaration.');
    foreach($m['module_pages'] as $page)
        if(!is_array($page)||!is_string($page['module']??null)||($m['modules'][$page['module']]['activate']??null)!==true)
            throw new RuntimeException('Theme placement requires an explicitly activated module.');
    return $m;
}
function cms_theme_setup_catalogue(): array {
    $out=[];
    foreach(sps_site_template_discovery()['themes'] as $theme=>$row) {
        $m=cms_theme_manifest(sps_site_template_root($theme));
        if(!isset($m['setup'])) continue;
        $out[$theme]=cms_theme_setup($theme);
    }
    return $out;
}
function cms_theme_setup_component_plan(array $setup,array $packages): array {
    $selected=array_keys($setup['core_blocks']);$deployed=cms_core_service_block_selection();$known=cms_core_service_blocks();
    foreach($setup['core_blocks'] as $id=>$pin) {
        $actual=$known[$id]??null;
        if(!$actual||$actual['api']!==$pin['api']||$actual['version']!==$pin['version']||
            !in_array($id,$deployed,true)||cms_core_service_block_code_state($id)!=='ready')
            throw new DomainException('Theme requires available thematic block: '.$id);
    }
    $selected=cms_core_service_block_require_selection($selected,$deployed);
    $activate=[];
    foreach($setup['modules'] as $id=>$pin) {
        $p=$packages[$id]??null;
        if(!$p||$p['api']!==$pin['api']||!is_string($p['version']??null)||version_compare($p['version'],$pin['min_version'],'<'))
            throw new DomainException('Theme requires compatible module: '.$id);
        cms_core_require_module_blocks($p,$selected);
        if($pin['activate']) $activate[]=$id;
    }
    cms_component_settings_plan($setup,$packages); // declarations and provider bytes only
    return ['blocks'=>$selected,'modules'=>array_keys($setup['modules']),'activate'=>$activate];
}
