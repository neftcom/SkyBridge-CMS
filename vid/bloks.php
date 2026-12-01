<?php
$ACTIVMENU='bloks';
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/core/navigation.php';
if ($status!=='admin') {http_response_code(403);return;}
$scope=$_GET['section_uid']??'';
if (!is_string($scope)||($scope!==''&&!preg_match('/^[a-f0-9]{32}$/D',$scope))) {http_response_code(404);return;}
$section=$scope!==''?cms_query(cms_db(),'SELECT s.preset,p.name FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid WHERE s.page_uid=?',[$scope])->fetch():null;
if ($scope!==''&&!$section) {http_response_code(404);return;}
$notice='';$error=false;
$method=$_SERVER['REQUEST_METHOD']??'GET';
$commands=['save_view','save_group','delete_group','save_link','delete_link','up_link','down_link'];
if ($method==='POST') {
    sps_admin_post();
    try {
        if (!in_array($act,$commands,true)) throw new InvalidArgumentException('Неизвестная операция навигации.');
        if (($act==='save_view'&&($_POST['section_uid']??'')!==$scope)||($scope!==''&&$act!=='save_view'))
            throw new DomainException(cms_t('structure_not_available'));
        match($act) {
            'save_group'=>cms_nav_save_group($_POST),
            'delete_group'=>cms_nav_delete_group($_POST),
            default=>cms_nav_link_action($act,$_POST)
        };
        header('Location: bloks.php'.($scope!==''?'?section_uid='.$scope:''),true,303);exit;
    } catch(Throwable $failure) {
        $error=true;
        $notice=$failure instanceof InvalidArgumentException||$failure instanceof DomainException?$failure->getMessage():cms_t('j0489');
        http_response_code(409);
    }
} elseif ($act!=='index'||!in_array($method,['HEAD','GET'],true)) {
    header('Allow: GET, HEAD, POST');http_response_code(405);return;
}
try {$vm=['notice'=>$notice,'error'=>$error,'csrf'=>$_SESSION['csrf'],'scope'=>$scope,'section'=>$section,'views'=>sps_navigation_views($Config->template),'widget_forms'=>sps_site_widget_forms(sps_site_template_root($Config->template),$scope!=='')]+cms_nav_admin_model();}
catch(Throwable) {$vm=['notice'=>cms_t('j0397'),'error'=>true];http_response_code(503);}
require DR.'/templates/admin/start.php';
require DR.'/templates/admin/navigation.php';
require DR.'/templates/admin/end.php';
