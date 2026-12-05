<?php
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/admin-navigation.php';
if ($status!=='admin') {http_response_code(403);exit;}
$MODULE=$_GET['module']??$_POST['module']??null;
$method=$_SERVER['REQUEST_METHOD']??'GET';
if (!is_string($MODULE)) {http_response_code(404);exit;}
$code=Module::adminRequest($MODULE,$act,$method);
if ($code!==200) {http_response_code($code);exit('Операция недоступна.');}
if ($method==='POST') sps_admin_post();

// A declared owner-only download returns before the administration chrome.
if (array_key_exists('download',$_GET)) {
    if ($method!=='GET') {header('Allow: GET');http_response_code(405);exit;}
    header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
    if (!sps_admin_transport_allowed(HTTPS,$_SERVER)) {http_response_code(403);exit;}
    require_once DR.'/system/core/module-admin-download.php';
    try {
        $download=cms_module_admin_download($MODULE,$_GET);
        header('Content-Type: '.$download['content_type'].'; charset=utf-8');
        header('Content-Disposition: attachment; filename="'.$download['filename'].'"');
        echo $download['body'];
    } catch (DomainException $e) {http_response_code(403);}
    catch (InvalidArgumentException $e) {http_response_code(400);}
    catch (Throwable $e) {http_response_code(503);error_log('CMS: module download unavailable');}
    exit;
}
$handler=Module::pathRun($MODULE,'admin');
require DR.'/templates/admin/start.php';
require $handler;
require DR.'/templates/admin/end.php';
