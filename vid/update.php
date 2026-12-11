<?php
require dirname(__DIR__).'/system/global.dat';
if (!HTTPS||$status!=='admin'||cms_current_origin()!==cms_primary_origin()) {http_response_code(404);exit;}
require_once DR.'/system/admin-release.php';
require_once DR.'/system/update-agent.php';
require_once DR.'/system/admin-update-routes.php';
require_once DR.'/system/admin-release-intake.php';
require_once DR.'/system/admin-candidate-host.php';
$method=$_SERVER['REQUEST_METHOD'];
if (!in_array($method,['GET','HEAD','POST'],true)) {header('Allow: GET, HEAD, POST');http_response_code(405);exit;}

$kind=sps_admin_update_kind($_GET['kind']??'core');
if($kind===null) {http_response_code(404);exit;}
if($kind==='centre') {
    require DR.'/system/admin-update-centre.php';
    try {
        $cataloguePage=sps_update_centre_page($_GET['catalogue_page']??'1');
        $historyPage=sps_update_centre_page($_GET['history_page']??'1');
    } catch(InvalidArgumentException $e) {http_response_code(400);exit;}
    if($method==='POST') {
        sps_admin_post();
        unset($_SESSION['update_centre_notice']);
        $submitted=false;
        try {
            if(!sps_admin_password_verify($_POST['password']??null,$GLOBALS['Config']->adminPassword))
                throw new RuntimeException('mt_denied');
            $request=sps_update_centre_request($_POST);
            $_SESSION['update_centre_submission']=sps_update_centre_submission($request);
            $submitted=true;
            $command=sps_update_centre_submit(DR,$_POST);
            $_SESSION['update_centre_submission']=$command;
        } catch(Throwable $e) {
            if(!$submitted) $_SESSION['update_centre_notice']=$e->getMessage()==='mt_denied'?'mt_denied':'up_agent_rejected';
            // Keep the unresolved exact identity even when the acknowledgement is lost.
        }
        header('Location: '.sps_update_centre_url($cataloguePage,$historyPage),true,303);exit;
    }
    $centreNotice=$_SESSION['update_centre_notice']??null;unset($_SESSION['update_centre_notice']);
    $centre=sps_update_centre_overview(DR,$cataloguePage,$historyPage);
    $centreSubmission=$_SESSION['update_centre_submission']??null;
    if($centreSubmission!==null) {
        $centreSubmission=sps_update_centre_reconcile($centreSubmission,$centre['command']??null);
        $_SESSION['update_centre_submission']=$centreSubmission;
    }
    require DR.'/templates/admin/start.php';
    require DR.'/templates/admin/components/update-centre.php';
    require DR.'/templates/admin/end.php';exit;
}
if($kind!=='core') {
    if(!in_array($method,$kind==='vendor'?['GET','HEAD','POST']:['GET','HEAD'],true)) {
        header('Allow: GET, HEAD');http_response_code(405);exit;
    }
    if($kind==='modules') {header('Location: /vid/'.sps_admin_update_routes()['modules'][1],true,303);exit;}
    require DR.'/system/admin-update-inventory.php';
    if($kind==='vendor') {
        require DR.'/system/admin-vendor-preparation.php';
        $vendorPreparation=sps_admin_vendor_preparation($method);
    }
    $inventory=sps_admin_update_inventory($kind);
    require DR.'/templates/admin/start.php';
    require DR.'/templates/admin/components/update-inventory.php';
    if($kind==='vendor')require DR.'/templates/admin/components/vendor-preparation.php';
    require DR.'/templates/admin/end.php';exit;
}
$hasInstall=file_exists(DR.'/install')||is_link(DR.'/install');
$wizard=$hasInstall&&realpath(DR.'/install/index.php')===DR.'/install/index.php'&&is_file(DR.'/install/index.php');
$showSteps=$wizard&&$method==='GET'&&($_GET['steps']??null)==='1';
$build=BUILD_ID;
$offer=$_SESSION['release_offer']??null;$error='';
$candidate=$_SESSION['release_candidate']??null;$candidateError=false;
$folderPin=sps_release_folder_pin();
$agentRegistered=sps_agent_registered(DR);$agentStatus=$agentRegistered?sps_agent_status(DR):null;
$candidateHostEnabled=!$agentRegistered&&sps_candidate_host_enabled(DR);
$candidateHost=$candidateHostEnabled?sps_candidate_host_status(DR):null;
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
        } elseif (($_POST['release']??null)==='check_candidate') {
            unset($_SESSION['release_candidate']);$candidate=null;
            try {$candidate=sps_release_candidate_offer(sps_release_read('candidate.json',65536));$_SESSION['release_candidate']=$candidate;}
            catch(Throwable $e) {$candidateError=true;}
        } elseif ($candidateHostEnabled&&in_array($_POST['release']??null,['prepare_candidate_host','apply_candidate_host'],true)) {
            if(!sps_admin_password_verify($_POST['password']??null,$GLOBALS['Config']->adminPassword)) throw new RuntimeException('mt_denied');
            $operation=$_POST['release']==='prepare_candidate_host'?'prepare':'apply';
            sps_candidate_host_action(DR,$candidateHost,$operation,$_POST['build']??null,$_POST['sha']??null);
            header('Location: /vid/update.php',true,303);exit;
        } elseif (!$agentRegistered&&in_array($_POST['release']??null,['upload_folder','download_candidate'],true)) {
            if(!sps_admin_password_verify($_POST['password']??null,$GLOBALS['Config']->adminPassword)) throw new RuntimeException('mt_denied');
            if(($_POST['release']??null)==='upload_folder') sps_release_receive_folder(DR,$_FILES['package']??[],$build);
            else {
                if(!is_array($candidate)||($_POST['sha']??null)!==$candidate['sha256']) throw new RuntimeException('mt_stale');
                sps_release_download_candidate(DR,$candidate,$build);
            }
            header('Location: /vid/update.php?steps=1#steps',true,303);exit;
        } elseif (($_POST['release']??null)==='apply_agent'&&$agentRegistered&&$agentVerified&&$offer&&cms_build_compare($offer['build'],$build)>0) {
            if (!sps_admin_password_verify($_POST['password']??null,$GLOBALS['Config']->adminPassword)) throw new RuntimeException('mt_denied');
            if (!sps_release_transition_compatible($offer,$build,(int)cms_db()->query('PRAGMA user_version')->fetchColumn())) throw new RuntimeException('up_agent_rejected');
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
        } elseif (!$agentRegistered&&($_POST['release']??null)==='download'&&$offer&&cms_build_compare($offer['build'],$build)>0&&($_POST['sha']??null)===$offer['sha256']) {
            sps_release_download(DR,$offer);
            header('Location: /vid/update.php?steps=1#steps',true,303);exit;
        } else {
            if ($agentRegistered&&($_POST['release']??null)==='apply_agent') throw new RuntimeException('mt_stale');
            http_response_code(409);$error='up_existing';
        }
    } catch (Throwable $e) {
        if (($_POST['release']??null)==='cleanup') {http_response_code(409);$error='up_cleanup_failed';}
        else $error=in_array($e->getMessage(),['up_storage','up_existing','up_cleanup_failed','up_agent_offline','up_agent_rejected','mt_denied','mt_stale','mt_upload_error','mt_wrong_sha'],true)?$e->getMessage():($agentRegistered?'up_agent_rejected':'up_offline');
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
