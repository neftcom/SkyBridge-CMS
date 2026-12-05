<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/site-templates.php';
function template_check($ok,$message) {if (!$ok) throw new LogicException($message);}
template_check(array_keys(sps_site_template_catalog())===['base-minimal'],'only neutral theme');
$themeRoots=array_map('basename',glob(dirname(__DIR__).'/templates/*',GLOB_ONLYDIR));sort($themeRoots,SORT_STRING);
template_check($themeRoots===['admin','base-minimal'],'only current theme and admin views in distribution');
require_once dirname(__DIR__).'/system/core/theme-contract.php';
$root=dirname(__DIR__).'/templates';
$components=array_map('basename',glob($root.'/base-minimal/components/*.php'));sort($components,SORT_STRING);
$declared=array_keys(cms_theme_components());sort($declared,SORT_STRING);
template_check($components===$declared&&!is_dir($root.'/components'),'all shared PHP components belong to theme');
foreach($declared as $name) {
    template_check(cms_theme_editor_id('components/'.$name)==='base-minimal/components/'.$name,'theme-owned draft identity');
    template_check(cms_theme_editor_source($root,'components/'.$name)===$root.'/base-minimal/components/'.$name,'component source resolves inside theme');
}
$icons=array_map('basename',glob($root.'/base-minimal/components/icons/*.svg'));sort($icons,SORT_STRING);
template_check($icons===['channels.svg','play.svg','site.svg'],'theme owns site, playback and channel icons');
template_check(sps_site_layout_handler('base-minimal','def/template')==='base-minimal','ordinary neutral page');
template_check(!sps_site_layout_valid('base-minimal.contacts','base-minimal'),'dedicated contact layout retired');
template_check(sps_site_layout_handler('missing','../bad')==='base-minimal','unknown layout not executed');
template_check(!sps_site_template_valid('unregistered-theme'),'unregistered theme cannot be selected');
template_check(!class_exists('Module',false),'theme discovery never loads Module class');
template_check(!is_dir(dirname(__DIR__).'/modules/base-minimal'),'former module absent');
template_check(isset(sps_site_template_catalog()['base-minimal']['label'])&&cms_theme_editor_root('base-minimal')===$root.'/base-minimal','editor and renderer resolve same theme');
template_check(sps_site_layout_valid('def/template','base-minimal')&&!sps_site_layout_valid('base-minimal','base-minimal'),'only current layout marker accepted');
template_check(sps_site_layout_options('base-minimal')===['def/template'=>cms_t('theme_default_layout')],'localized ordinary layout');
$registry=require dirname(__DIR__).'/system/module-registry.php';
template_check(!isset($registry['base-minimal'])&&!isset(cms_module_discovery()['packages']['base-minimal']),'theme is not a module');
echo "PASS: neutral template, no corporate assets, safe theme resolution.\n";
