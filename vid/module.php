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

$handler=Module::pathRun($MODULE,'admin');
require DR.'/templates/admin/start.php';
require $handler;
require DR.'/templates/admin/end.php';
