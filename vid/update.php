<?php
require dirname(__DIR__).'/system/global.dat';
if (!HTTPS||$status!=='admin'||cms_current_origin()!==cms_primary_origin()) {http_response_code(404);exit;}
require_once DR.'/system/admin-release.php';
$method=$_SERVER['REQUEST_METHOD'];
if (!in_array($method,['GET','HEAD','POST'],true)) {header('Allow: GET, HEAD, POST');http_response_code(405);exit;}
$hasInstall=file_exists(DR.'/install')||is_link(DR.'/install');
$wizard=$hasInstall&&realpath(DR.'/install/index.php')===DR.'/install/index.php'&&is_file(DR.'/install/index.php');
$showSteps=$wizard&&$method==='GET'&&($_GET['steps']??null)==='1';
$build=(int)trim(file_get_contents(DR.'/system/build-id.txt'));
$offer=$_SESSION['release_offer']??null;$error='';
if ($method==='POST') {
    sps_admin_post();
    try {
        if (($_POST['release']??null)==='check') {
            unset($_SESSION['release_offer']);$offer=null;
            $offer=sps_release_offer(sps_release_read('channel.json',65536));
            $_SESSION['release_offer']=$offer;
            header('Location: /vid/update.php',true,303);exit;
        } elseif (($_POST['release']??null)==='cleanup') {
            sps_release_cleanup_pending(DR,true);
            header('Location: /vid/update.php',true,303);exit;
        } elseif (($_POST['release']??null)==='download'&&$offer&&$offer['build']>$build&&($_POST['sha']??null)===$offer['sha256']) {
            sps_release_download(DR,$offer);
            header('Location: /vid/update.php?steps=1#steps',true,303);exit;
        } else {http_response_code(409);$error='up_existing';}
    } catch (Throwable $e) {
        $error=in_array($e->getMessage(),['up_storage','up_existing','up_cleanup_failed'],true)?$e->getMessage():'up_offline';
    }
}
$schema=(int)cms_db()->query('PRAGMA user_version')->fetchColumn();
$writable=sps_release_can_install(DR);
$completed=false;
if ($wizard) {
    try {$completed=sps_release_folder_completed(DR);}
    catch (Throwable $e) {$error='up_existing';}
}
try {$cleanupPending=sps_release_cleanup_pending(DR);} catch(Throwable $e) {$cleanupPending=false;$error='up_cleanup_failed';}
require DR.'/templates/admin/start.php';
require DR.'/templates/admin/update.php';
require DR.'/templates/admin/end.php';
