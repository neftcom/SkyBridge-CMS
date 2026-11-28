<?php
if (PHP_SAPI!=='cli') exit;
class Module {
    static array $missing=[];
    static function registry() {return require dirname(__DIR__).'/system/module-registry.php';}
    static function isTemlate($id) {return !in_array($id,self::$missing,true) && in_array('template',self::registry()[$id]['hooks'] ?? [],true);}
}
require dirname(__DIR__).'/system/site-templates.php';
function template_check($ok,$message) {if (!$ok) throw new LogicException($message);}
if (sps_site_is_generic()) {
    template_check(array_keys(sps_site_template_catalog())===['base-minimal'],'clean profile has only neutral theme');
    template_check(sps_site_layout_handler('sps-expert','sps-expert.home')==='base-minimal','legacy global selection cannot activate company theme');
    template_check(sps_site_layout_handler('base-minimal','sps-expert.contacts')==='base-minimal.contacts','neutral contact migration');
    template_check(sps_site_layout_handler('base-minimal','def/template')==='base-minimal','ordinary neutral page');
    template_check(sps_site_theme_minimal('sps-expert'),'generic profile prevents reactivation of company presentation');
    echo "PASS: clean profile and neutral layouts.\n";exit;
}
template_check(array_keys(sps_site_template_catalog())===['sps-expert','sps-expert-industrial','base-minimal'],'three installed themes');
template_check(sps_site_template_catalog()['sps-expert']['directory']==='templates/sps-expert','classic directory');
foreach (['sps-expert.home','sps-expert.contacts','def/template','deftpl','missing',[],null] as $value)
    template_check(!sps_site_template_valid($value),'reject non-theme');
foreach (['sps-expert.home','sps-expert.contacts','def/template','deftpl',null] as $value)
    template_check(sps_site_template_current($value)==='sps-expert','legacy global selection normalized');
template_check(array_keys(sps_site_layout_options('sps-expert'))===['def/template','sps-expert.home','sps-expert.contacts'],'page layouts');
template_check(sps_site_layout_handler('sps-expert.contacts','def/template')==='sps-expert','legacy global layout cannot affect ordinary pages');
template_check(sps_site_layout_handler('sps-expert','sps-expert.home')==='sps-expert.home','home preserved');
template_check(sps_site_layout_handler('sps-expert','sps-expert.contacts')==='sps-expert.contacts','contacts preserved');
template_check(sps_site_layout_handler('sps-expert','../bad')==='sps-expert','unknown handler not executed');
template_check(sps_site_template_valid('sps-expert-industrial'),'industrial theme selectable');
template_check(sps_site_template_catalog()['sps-expert-industrial']['directory']==='templates/sps-expert-industrial','industrial directory');
template_check(sps_site_layout_options('sps-expert-industrial')===sps_site_layout_options('sps-expert'),'shared page layout IDs');
foreach (['sps-expert','sps-expert-industrial'] as $theme) {
    foreach (['def/template','sps-expert','sps-expert-industrial'] as $stored)
        template_check(sps_site_layout_handler($theme,$stored)===$theme && sps_site_layout_editor_value($stored,$theme)==='def/template','ordinary page follows selected theme');
    foreach (['sps-expert.home','sps-expert.contacts'] as $layout)
        template_check(sps_site_layout_handler($theme,$layout)===$layout && sps_site_layout_editor_value($layout,$theme)===$layout,'preserve semantic page layout');
}
template_check(sps_site_template_valid('base-minimal'),'base theme selectable');
template_check(sps_site_theme_minimal('base-minimal') && !sps_site_theme_minimal('sps-expert'),'theme capability');
template_check(array_keys(sps_site_layout_options('base-minimal'))===['def/template','base-minimal.contacts'],'neutral layouts');
template_check(sps_site_layout_handler('base-minimal','sps-expert.home')==='base-minimal','no corporate homepage');
template_check(sps_site_layout_handler('base-minimal','sps-expert.contacts')==='base-minimal.contacts','neutral contact migration');
template_check(sps_site_layout_handler('sps-expert','base-minimal.contacts')==='sps-expert.contacts','return to company theme');
Module::$missing=['sps-expert-industrial'];
template_check(!sps_site_template_valid('sps-expert-industrial') && sps_site_template_current('sps-expert-industrial')==='sps-expert','missing industrial falls back safely');
Module::$missing=['sps-expert.home'];
template_check(!sps_site_layout_valid('sps-expert.home','sps-expert'),'unavailable layout');
template_check(sps_site_layout_handler('sps-expert','sps-expert.home')==='sps-expert','layout fallback');
Module::$missing=['sps-expert','sps-expert-industrial','base-minimal'];
template_check(sps_site_template_catalog()===[] && sps_site_layout_handler('sps-expert','def/template')==='','missing theme safe');
echo "PASS: three themes, neutral layouts, legacy compatibility and missing handler policy.\n";
