<?php
if (PHP_SAPI!=='cli') exit;
class Module {
    static array $missing=[];
    static function registry() {return require dirname(__DIR__).'/system/module-registry.php';}
    static function isTemlate($id) {return !in_array($id,self::$missing,true) && in_array('template',self::registry()[$id]['hooks'] ?? [],true);}
}
require dirname(__DIR__).'/system/site-templates.php';
function template_check($ok,$message) {if (!$ok) throw new LogicException($message);}
template_check(array_keys(sps_site_template_catalog())===['base-minimal'],'only neutral theme');
template_check(!is_dir(dirname(__DIR__).'/templates/sps-expert'),'old corporate template removed');
template_check(!is_dir(dirname(__DIR__).'/templates/sps-expert-industrial'),'old industrial template removed');
template_check(sps_site_layout_handler('base-minimal','def/template')==='base-minimal','ordinary neutral page');
template_check(!sps_site_layout_valid('base-minimal.contacts','base-minimal')&&!isset(Module::registry()['base-minimal.contacts']),'dedicated contact layout retired');
template_check(sps_site_layout_handler('missing','../bad')==='base-minimal','unknown layout not executed');
template_check(!sps_site_template_valid('sps-expert'),'corporate theme cannot be selected');
Module::$missing=['base-minimal'];
template_check(sps_site_template_catalog()===[]&&sps_site_layout_handler('missing','def/template')==='','missing theme safe');
echo "PASS: neutral template, no corporate assets, safe theme resolution.\n";
