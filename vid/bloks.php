<?php
$ACTIVMENU='bloks';
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/core/navigation.php';
if ($status!=='admin') {http_response_code(403);return;}
$notice='';$error=false;
$method=$_SERVER['REQUEST_METHOD']??'GET';
$commands=['save_group','delete_group','save_link','delete_link','up_link','down_link'];
if ($method==='POST') {
    sps_admin_post();
    try {
        if (!in_array($act,$commands,true)) throw new InvalidArgumentException('Неизвестная операция навигации.');
        match($act) {
            'save_group'=>cms_nav_save_group($_POST),
            'delete_group'=>cms_nav_delete_group($_POST),
            default=>cms_nav_link_action($act,$_POST)
        };
        header('Location: bloks.php',true,303);exit;
    } catch(Throwable $failure) {
        $error=true;
        $notice=$failure instanceof InvalidArgumentException||$failure instanceof DomainException?$failure->getMessage():cms_t('block_error');
        http_response_code(409);
    }
} elseif ($act!=='index'||!in_array($method,['HEAD','GET'],true)) {
    header('Allow: GET, HEAD, POST');http_response_code(405);return;
}
try {$vm=['notice'=>$notice,'error'=>$error,'csrf'=>$_SESSION['csrf']]+cms_nav_admin_model();}
catch(Throwable) {$vm=['notice'=>cms_t('unavailable'),'error'=>true];http_response_code(503);}
require DR.'/templates/admin/start.php';
require DR.'/templates/admin/navigation.php';
require DR.'/templates/admin/end.php';
