<?php
require dirname(__DIR__).'/system/global.dat';
if (!HTTPS||$status!=='admin'||cms_current_origin()!==cms_primary_origin()) {http_response_code(404);exit;}
require_once DR.'/system/admin-release.php';
require_once DR.'/system/update-agent.php';
$method=$_SERVER['REQUEST_METHOD'];
if (!in_array($method,['GET','HEAD','POST'],true)) {header('Allow: GET, HEAD, POST');http_response_code(405);exit;}
$hasInstall=file_exists(DR.'/install')||is_link(DR.'/install');
$wizard=$hasInstall&&realpath(DR.'/install/index.php')===DR.'/install/index.php'&&is_file(DR.'/install/index.php');
$showSteps=$wizard&&$method==='GET'&&($_GET['steps']??null)==='1';
$build=(int)trim(file_get_contents(DR.'/system/build-id.txt'));
$offer=$_SESSION['release_offer']??null;$error='';
$agentRegistered=sps_agent_registered(DR);$agentStatus=$agentRegistered?sps_agent_status(DR):null;
$agentVerified=$agentRegistered&&($_SESSION['release_offer_agent']??false)===true;
$agentAjax=$agentRegistered&&$method==='POST'&&($_POST['release']??null)==='apply_agent'&&($_POST['ajax']??null)==='1';
if ($agentRegistered&&$method==='GET'&&($_GET['agent-status']??null)==='1') {
    header('Content-Type: application/json');header('Cache-Control: no-store');
    echo json_encode($agentStatus+['message'=>cms_t($agentStatus['label'])],JSON_THROW_ON_ERROR);exit;
}
if ($agentRegistered&&!$agentVerified) $offer=null;
$cleared=!empty($_SESSION['install_cleared']);unset($_SESSION['install_cleared']);
if ($method==='POST') {
    sps_admin_post();
    try {
        if (($_POST['release']??null)==='check') {
            unset($_SESSION['release_offer'],$_SESSION['release_offer_agent']);$offer=null;
            $offer=$agentRegistered?sps_agent_checked_offer(DR):sps_release_offer(sps_release_read('channel.json',65536));
            $_SESSION['release_offer']=$offer;$_SESSION['release_offer_agent']=$agentRegistered;
            header('Location: /vid/update.php',true,303);exit;
        } elseif (($_POST['release']??null)==='apply_agent'&&$agentRegistered&&$agentVerified&&$offer&&$offer['build']>$build) {
            if (!sps_admin_password_verify($_POST['password']??null,$GLOBALS['Config']->adminPassword)) throw new RuntimeException('mt_denied');
            $agentStatus=sps_agent_apply(DR,$offer,$_POST['build']??null,$_POST['sha']??null);
            if ($agentAjax) {
                header('Content-Type: application/json');header('Cache-Control: no-store');
                echo json_encode($agentStatus+['message'=>cms_t($agentStatus['label'])],JSON_THROW_ON_ERROR);exit;
            }
            header('Location: /vid/update.php',true,303);exit;
        } elseif (!$agentRegistered&&($_POST['release']??null)==='cleanup') {
            $package=$_POST['package']??null;
            if (!is_string($package)||!preg_match('/^[a-f0-9]{64}$/D',$package)) throw new RuntimeException('up_cleanup_failed');
            if ($package!==($_SESSION['last_cleared_package']??null)||sps_install_cleanup_target(DR)!==null)
                sps_install_cleanup(DR,$package);
            $_SESSION['last_cleared_package']=$package;$_SESSION['install_cleared']=true;
            header('Location: /vid/update.php',true,303);exit;
        } elseif (!$agentRegistered&&($_POST['release']??null)==='download'&&$offer&&$offer['build']>$build&&($_POST['sha']??null)===$offer['sha256']) {
            sps_release_download(DR,$offer);
            header('Location: /vid/update.php?steps=1#steps',true,303);exit;
        } else {
            if ($agentRegistered&&($_POST['release']??null)==='apply_agent') throw new RuntimeException('mt_stale');
            http_response_code(409);$error='up_existing';
        }
    } catch (Throwable $e) {
        if (($_POST['release']??null)==='cleanup') {http_response_code(409);$error='up_cleanup_failed';}
        else $error=in_array($e->getMessage(),['up_storage','up_existing','up_cleanup_failed','up_agent_offline','up_agent_rejected','mt_denied','mt_stale'],true)?$e->getMessage():($agentRegistered?'up_agent_rejected':'up_offline');
        if ($agentAjax) {http_response_code(409);header('Content-Type: application/json');header('Cache-Control: no-store');echo json_encode(['error'=>cms_t($error)],JSON_THROW_ON_ERROR);exit;}
    }
}
$schema=(int)cms_db()->query('PRAGMA user_version')->fetchColumn();
$writable=sps_release_can_install(DR);
$completed=false;
if (!$agentRegistered&&$wizard) {
    try {$completed=sps_release_folder_completed(DR);}
    catch (Throwable $e) {$error='up_existing';}
}
$cleanup=null;
if (!$agentRegistered) try {$cleanup=sps_install_cleanup_target(DR);} catch(Throwable $e) {$error='up_cleanup_failed';}
require DR.'/templates/admin/start.php';
require DR.'/templates/admin/update.php';
require DR.'/templates/admin/end.php';
