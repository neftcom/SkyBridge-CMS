<?php
require dirname(__DIR__).'/system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
if (!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD','POST'],true)) {
    header('Allow: GET, HEAD, POST');http_response_code(405);exit;
}
$field=$_GET['id']??$_POST['id']??'';
$target=$_GET['pick']??($field!==''?'field':'browse');
if (!in_array($target,['browse','image','file','field'],true)||
    ($target==='field'&&(!is_string($field)||!preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D',$field)))) {
    http_response_code(400);exit;
}
require DR.'/system/core/file_manager/picker.php';
