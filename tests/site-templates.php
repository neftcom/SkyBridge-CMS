<?php
if (PHP_SAPI!=='cli') exit;
class Module {
    static array $missing=[];
    static function registry() {return require dirname(__DIR__).'/system/module-registry.php';}
    static function isTemlate($id) {return !in_array($id,self::$missing,true) && in_array('template',self::registry()[$id]['hooks'] ?? [],true);}
}
require dirname(__DIR__).'/system/site-templates.php';
function template_check($ok,$message) {if (!$ok) throw new LogicException($message);}
template_check(array_keys(sps_site_template_catalog())===['sps-expert'],'one installed theme');
template_check(sps_site_template_catalog()['sps-expert']['directory']==='templates/sps-expert','single physical directory');
foreach (['sps-expert.home','sps-expert.contacts','def/template','deftpl','missing',[],null] as $value)
    template_check(!sps_site_template_valid($value),'reject non-theme');
foreach (['sps-expert.home','sps-expert.contacts','def/template','deftpl',null] as $value)
    template_check(sps_site_template_current($value)==='sps-expert','legacy global selection normalized');
template_check(array_keys(sps_site_layout_options('sps-expert'))===['def/template','sps-expert.home','sps-expert.contacts'],'page layouts');
template_check(sps_site_layout_handler('sps-expert.contacts','def/template')==='sps-expert','legacy global layout cannot affect ordinary pages');
template_check(sps_site_layout_handler('sps-expert','sps-expert.home')==='sps-expert.home','home preserved');
template_check(sps_site_layout_handler('sps-expert','sps-expert.contacts')==='sps-expert.contacts','contacts preserved');
template_check(sps_site_layout_handler('sps-expert','../bad')==='sps-expert','unknown handler not executed');
Module::$missing=['sps-expert.home'];
template_check(!sps_site_layout_valid('sps-expert.home','sps-expert'),'unavailable layout');
template_check(sps_site_layout_handler('sps-expert','sps-expert.home')==='sps-expert','layout fallback');
Module::$missing=['sps-expert'];
template_check(sps_site_template_catalog()===[] && sps_site_layout_handler('sps-expert','def/template')==='','missing theme safe');
echo "PASS: one theme, distinct page layouts, legacy compatibility and missing handler policy.\n";
