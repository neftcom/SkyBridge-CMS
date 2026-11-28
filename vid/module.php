<?php
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/admin-navigation.php';
if ($status!=='admin') {http_response_code(403);exit;}
$MODULE=$_GET['module']??$_POST['module']??null;
$method=$_SERVER['REQUEST_METHOD']??'GET';
if (!is_string($MODULE)) {http_response_code(404);exit;}
if ($method==='POST') $act=sps_admin_legacy_module_action($MODULE,$act,$_POST);
$code=Module::adminRequest($MODULE,$act,$method);
if ($code!==200) {http_response_code($code);exit('Операция недоступна.');}
if ($method==='POST') sps_admin_post();

$catalogActions=['catalogs','save_catalog','delete_catalog','classification','metadata','save_category',
    'delete_category','save_material_field','delete_material_field','save_metadata'];
if (!empty(Module::registry()[$MODULE]['capabilities']['catalogs'])&&in_array($act,$catalogActions,true)) {
    require_once DR.'/system/core/catalog-admin.php';
    $result=cms_catalog_admin_controller($MODULE,$act);
    if ($result===null) return;
    $viewFiles=['catalogs'=>'catalogs.php','classification'=>'catalog-classification.php','metadata'=>'catalog-metadata.php'];
    $view=$viewFiles[$result['view']]??null;
    if ($view===null) {http_response_code(503);return;}
    $module=$MODULE;$vm=$result['vm'];$error=$result['error'];
    require DR.'/templates/admin/start.php';
    require DR.'/templates/admin/'.$view;
} else {
    $handler=Module::pathRun($MODULE,'admin');
    require DR.'/templates/admin/start.php';
    require $handler;
}
require DR.'/templates/admin/end.php';
