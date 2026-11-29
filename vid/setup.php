<?php
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/install-site.php';
header('Cache-Control: no-store, private');header('Referrer-Policy: no-referrer');
if (!HTTPS||cms_owner_row()!==null||cms_current_origin()!==cms_primary_origin()) {http_response_code(404);exit;}
$origin=sps_site_origin_configured();$token=getenv('SKYBRIDGE_SETUP_TOKEN');
$ready=is_string($token)&&strlen($token)>=32&&$origin!==''&&cms_origin_normalize($origin)===cms_current_origin();
$method=$_SERVER['REQUEST_METHOD']??'GET';$notice='';
if (!in_array($method,['GET','HEAD','POST'],true)) {http_response_code(405);exit;}
if ($method==='POST') {
    try {
        if (!$ready||!sps_same_origin()) throw new DomainException('Setup unavailable.');
        sps_site_setup_primary($_POST['primary_origin']??null,$origin);
        require_once DR.'/system/login-limit.php';
        if (sps_login_window(sps_data_path('temp/setup-rate'),IP,time())) throw new DomainException('Setup unavailable.');
        $given=$_POST['setup_token']??null;$password=$_POST['password']??null;
        if (!is_string($given)||!hash_equals($token,$given)||!is_string($password)||$password!==($_POST['confirm']??null)
            ||!is_string($_POST['title']??null)||!is_string($_POST['email']??null)) throw new DomainException('Setup unavailable.');
        sps_install_site(DR,$_POST['title'],$_POST['email'],$origin,$password,$_POST);
        header('Location: index.php',true,303);exit;
    } catch(Throwable $e) {http_response_code(403);$notice=cms_t('j0489');}
}
$vm=['ready'=>$ready,'notice'=>$notice,'origin'=>$origin];
if ($ready) $vm['builder']=cms_site_builder_model(null,cms_origin_normalize($origin));
require DR.'/templates/admin/setup.php';
