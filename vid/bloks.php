<?php
$ACTIVMENU='bloks';
require dirname(__DIR__).'/system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/core/navigation.php';
$method=$_SERVER['REQUEST_METHOD']??'';
$notice='';$error=false;
if ($method==='POST') {
    sps_admin_post();
    try {
        if ($act==='save_group') cms_nav_save_group($_POST);
        elseif ($act==='delete_group') cms_nav_delete_group($_POST);
        elseif (in_array($act,['save_link','delete_link','up_link','down_link'],true)) cms_nav_link_action($act,$_POST);
        else throw new InvalidArgumentException('Unknown navigation action.');
        header('Location: bloks.php',true,303);exit;
    } catch(Throwable $e) {
        $error=true;$notice=$e instanceof DomainException||$e instanceof InvalidArgumentException?$e->getMessage():cms_t('block_error');
        http_response_code(409);
    }
} elseif (!in_array($method,['GET','HEAD'],true)||$act!=='index') {
    http_response_code(405);exit;
}
try {$vm=cms_nav_admin_model()+['csrf'=>$_SESSION['csrf'],'notice'=>$notice,'error'=>$error];}
catch(Throwable $e) {$vm=['notice'=>cms_t('unavailable'),'error'=>true];http_response_code(503);}
require DR.'/templates/admin/start.php';
require DR.'/templates/admin/navigation.php';
require DR.'/templates/admin/end.php';
