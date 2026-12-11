<?php
// SPDX-License-Identifier: MIT
// One theme-owned declarative recipe. No executable paths, SQL, credentials,
// cross-module calls or installation side effects during review.
require_once dirname(__DIR__).'/site-templates.php';
require_once __DIR__.'/module-catalog.php';
require_once __DIR__.'/services.php';
require_once __DIR__.'/component-settings.php';
require_once __DIR__.'/plain-text.php';
require_once __DIR__.'/structure-address.php';

function cms_theme_setup(string $theme): array {
    if(!sps_site_template_valid($theme)) throw new InvalidArgumentException('Unknown setup theme.');
    $m=cms_theme_manifest(sps_site_template_root($theme))['setup']??null;
    return cms_theme_setup_validate($m,$theme);
}
// All shipped setup translations are checked before selecting a locale.
function cms_theme_setup_locale_keys($map,bool $complete=true): void {
    if(!is_array($map)||!$map||($complete&&array_diff(CMS_LOCALE_IDS,array_keys($map)))||array_diff(array_keys($map),array_keys(cms_locale_names())))
        throw new InvalidArgumentException('Incomplete or unknown setup locale.');
}
function cms_theme_setup_locale_map($map,int $maxBytes): void {
    cms_theme_setup_locale_keys($map);
    foreach($map as $value) cms_plain_text($value,$maxBytes);
}
function cms_theme_setup_validate($m,string $theme): array {
    $keys=['format','core_api','product_name','default_locale','home','profiles','core_blocks','modules','module_pages','component_settings'];
    if(!is_array($m)||array_diff(array_keys($m),[...$keys,'public_features'])||array_diff($keys,array_keys($m))||
        $m['format']!==2||$m['core_api']!==CMS_MODULE_API||
        !is_string($m['product_name'])||trim($m['product_name'])===''||
        !in_array($m['default_locale'],CMS_LOCALE_IDS,true)||!is_array($m['home'])||
        !is_array($m['profiles'])||!is_array($m['core_blocks'])||!is_array($m['modules'])||
        !is_array($m['component_settings'])||!is_array($m['module_pages'])||!array_is_list($m['module_pages']))
        throw new RuntimeException('Invalid theme setup manifest: '.$theme);
    cms_plain_text($m['product_name'],4096);
    cms_theme_setup_locale_map($m['home'],16384);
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
    $routes=[];$origin='https://setup.example.test';
    foreach($m['profiles'] as $id=>$row) {
        if(!isset(cms_content_presets()[$id])||!is_array($row)||count($row)!==4||
            !is_string($row['address']??null)||!is_string($row['view']??null)||
            !isset(cms_theme_collection_contracts()[$row['view']])||
            !in_array($row['allow_create']??null,[0,1],true))
            throw new RuntimeException('Invalid theme section declaration.');
        cms_theme_setup_locale_map($row['titles']??null,4096);
        $route=cms_structure_address_parse($row['address'],$origin);
        if($route['origin']!==$origin||$route['path']==='/'||$route['path']!==$row['address']||isset($routes[$route['path']]))
            throw new InvalidArgumentException('Invalid or duplicate theme section address.');
        $routes[$route['path']]=true;
    }
    foreach($m['module_pages'] as $page) {
        if(!is_array($page)||count($page)!==5||array_diff(array_keys($page),['module','slug','titles','config','localized_config'])||
            !cms_module_id_valid($page['module']??null)||($m['modules'][$page['module']]['activate']??null)!==true||
            !sps_page_slug_valid($page['slug']??null)||!is_array($page['config']??null)||
            !is_array($page['localized_config']??null))
            throw new RuntimeException('Invalid theme module page declaration.');
        cms_theme_setup_locale_map($page['titles']??null,4096);
        $route=cms_structure_address_parse('/'.$page['slug'],$origin);
        if($route['path']!=='/'.$page['slug']||isset($routes[$route['path']]))
            throw new InvalidArgumentException('Duplicate theme page address.');
        $routes[$route['path']]=true;
        cms_theme_setup_localized_config($page);
    }
    return $m;
}
// Locale-specific values may only populate explicitly localized presentation
// fields. Technical configuration and identities are never overwritten.
function cms_theme_setup_localized_config(array $page,?array $package=null): void {
    $base=$page['config']??null;$maps=$page['localized_config']??null;
    if(!is_array($base)||!is_array($maps)||!$maps||array_key_exists('title',$base))
        throw new InvalidArgumentException('Invalid module placement configuration.');
    // Manual placement may supply only its fallback locale. Shipped themes
    // require all core titles at validation; configuration must match titles.
    $titles=$page['titles']??null;
    cms_theme_setup_locale_keys($titles,false);
    cms_theme_setup_locale_keys($maps,false);
    if(array_diff_key($titles,$maps)||array_diff_key($maps,$titles))
        throw new InvalidArgumentException('Incomplete module placement locales.');
    $fields=null;$identities=[];
    foreach($maps as $values) {
        if(!is_array($values)||array_key_exists('title',$values)||array_intersect_key($base,$values))
            throw new InvalidArgumentException('Localized settings cannot replace technical configuration.');
        $keys=array_keys($values);sort($keys,SORT_STRING);
        if($fields!==null&&$keys!==$fields) throw new InvalidArgumentException('Localized placement field sets differ.');
        $fields=$keys;
        foreach($values as $key=>$value) {
            if(!is_string($key)||!preg_match('/^[a-z][a-z0-9_]*$/D',$key))
                throw new InvalidArgumentException('Invalid localized placement field.');
            cms_plain_text($value,32768,true);
            if($package===null) continue;
            $kind=$package['setup_localized_fields'][$key]??null;
            if($kind==='text') {cms_plain_text($value,4096);continue;}
            if($kind!=='keyed_labels') throw new InvalidArgumentException('Undeclared localized placement field.');
            $ids=array_keys(cms_keyed_labels($value));
            if(isset($identities[$key])&&$ids!==$identities[$key])
                throw new InvalidArgumentException('Localized label identities or order differ.');
            $identities[$key]=$ids;
        }
    }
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
    foreach($setup['module_pages'] as $page) {
        $p=$packages[$page['module']]??null;
        if(!$p||($p['block']??null)!==true||!in_array($page['module'],$activate,true))
            throw new DomainException('Theme placement requires an activated module block.');
        cms_theme_setup_localized_config($page,$p);
    }
    $grants=$setup['public_features']??[];
    if(!is_array($grants)||!array_is_list($grants)) throw new DomainException('Invalid initial public feature list.');
    $eligible=[];
    foreach($activate as $id) foreach($packages[$id]['public_permissions']??[] as $name)
        $eligible['module.'.$id.'.'.$name]=true;
    foreach($grants as $grant) {
        if(!is_string($grant)||!isset($eligible[$grant])) throw new DomainException('Unavailable or repeated public feature.');
        unset($eligible[$grant]);
    }
    cms_component_settings_plan($setup,$packages); // declarations and provider bytes only
    return ['blocks'=>$selected,'modules'=>array_keys($setup['modules']),'activate'=>$activate];
}
