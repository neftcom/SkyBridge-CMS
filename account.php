<?php
require __DIR__.'/system/global.dat';
require_once DR.'/system/admin-entry.php';
require_once DR.'/system/site-templates.php';
require_once DR.'/system/core/account-lifecycle.php';
require_once DR.'/system/core/account-email-change.php';
if (!cms_login_public_accounts($Config)&&$status!=='admin') {http_response_code(404);header('Cache-Control: no-store');exit;}
header('Cache-Control: private, no-store');header('Content-Type: text/html; charset=utf-8');
header('Referrer-Policy: strict-origin');header('X-Robots-Tag: noindex, nofollow');
if (!HTTPS) {http_response_code(403);exit(cms_t('https_required'));}
require_once sps_site_template_root($Config->template).'/common/chrome.php';
require_once DR.'/system/core/content-management.php';
$method=$_SERVER['REQUEST_METHOD']??'GET';
$owner=$status==='admin';
$actor=$owner?(int)($_SESSION['account_id']??0):($User->authorized?(int)$User->id:0);
$tab=cms_account_self_tab($_GET,$owner);
if (array_key_exists('avatar',$_GET)) {
    if (!in_array($method,['GET','HEAD'],true)||$actor<1||$_GET['avatar']!=='1') {http_response_code(404);exit;}
    require_once DR.'/system/core/account-avatar.php';
    try {$avatar=cms_account_avatar_display(cms_db(),$actor,$owner);}
    catch(Throwable $e) {http_response_code(404);exit;}
    header('Content-Type: '.$avatar['mime']);header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Content-Length: '.strlen($avatar['bytes']));if ($method==='GET') echo $avatar['bytes'];exit;
}
// The unqualified account address is the public login form; old links to
// private management views are not login entrypoints. Downloads keep 404.
if (!$User->authorized&&$status!=='admin'&&
    (array_key_exists('manage_type',$_GET)||array_key_exists('manage_block',$_GET)||array_key_exists('p',$_GET))&&
    cms_request_redirect_home('/account.php',$_SERVER)) exit;

$notice='';$error=false;$nativeReview=null;
if (!in_array($method,['GET','HEAD','POST'],true)) {header('Allow: GET, HEAD, POST');http_response_code(405);exit;}
if ($method==='POST'&&$tab!=='module') require DR.'/system/core/account-post.php';
$csrf=$owner?(string)$_SESSION['csrf']:($User->authorized?cms_user_csrf():bin2hex(random_bytes(32)));
if ($actor===0) setcookie('__Host-cms_login',$csrf,['expires'=>time()+900,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
if ($notice===''&&$actor>0&&($_GET['saved']??null)==='1') $notice=cms_t('saved');
if ($notice===''&&$actor===0&&($_GET['password_changed']??null)==='1') $notice=cms_t('account_password_changed');
if ($notice===''&&$actor===0&&($_GET['email_changed']??null)==='1') $notice=cms_t('account_email_changed');
if ($notice===''&&$actor>0&&($_GET['email_sent']??null)==='1') $notice=cms_t('account_email_code_sent');
$vm=['title'=>cms_t('account'),'login'=>$owner?'owner':($User->authorized?(string)$User->login:''),
    'authorized'=>$actor>0,'owner'=>$owner,'tab'=>$tab,'notice'=>$notice,'error'=>$error,'csrf'=>$csrf,
    'owner_login'=>cms_login_owner_public($Config)&&cms_current_origin()===cms_primary_origin(),
    'register'=>cms_account_challenge_allowed('register',$Config),'reset'=>cms_account_challenge_allowed('reset',$Config),
    'challenge_action'=>$act,'profile'=>null,'management'=>null,'structures'=>[],'chats'=>[],'email_pending'=>null,'avatar_upload'=>false,'creations'=>[],'profile_sections'=>[],'projects'=>null,'workspaces'=>null];
if (!$owner&&$User->authorized&&$tab==='native') {
    require_once DR.'/system/core/native-auth.php';
    $vm['native_review']=$nativeReview;$vm['native_grants']=[];
    if(cms_current_origin()===cms_primary_origin()&&!empty($GLOBALS['cms_host']['primary'])) {
        try {$vm['native_grants']=cms_transaction(cms_db(),static fn(PDO $db)=>cms_native_account_grants($db,$actor,cms_current_origin(),time()));}
        catch(Throwable $e) {http_response_code(503);$vm['notice']=cms_t('native_request_failed');$vm['error']=true;}
    } else {$vm['notice']=cms_t('native_primary_required');$vm['error']=true;}
}
if ($actor>0) {
    try {
        if(!$owner&&$User->authorized) {
            [$vm['module_tabs'],$vm['module_workspace']]=cms_transaction(cms_db(),static function(PDO $db)use($User,$Config,$tab): array {
                $tabs=cms_account_module_tabs($db,$User,$Config);
                $id=$_GET['module']??null;
                $entry=$tab==='module'&&is_string($id)?($tabs[$id]??null):null;
                $section=$entry?($_GET['section']??array_key_first($entry['sections'])):null;
                $workspace=$entry&&is_string($section)&&isset($entry['sections'][$section])
                    ?cms_account_module_section($db,$User,$Config,$entry,$section):null;
                return [$tabs,$workspace];
            });
        }
        if($tab==='chat'&&isset($vm['module_tabs']['ai-chat'])) {header('Location: '.$vm['module_tabs']['ai-chat']['href'],true,302);exit;}
        if($tab==='module') {
            if(empty($vm['module_workspace'])) {http_response_code(404);exit;}
            $vm['module_id']=$vm['module_workspace']['entry']['module'];
        } else $vm['profile']=cms_account_self_model(cms_db(),$actor,$owner);
        if ($tab==='security') $vm['email_pending']=cms_account_email_change_pending(cms_db(),$actor,$owner,cms_current_origin(),time());
        if ($tab==='profile') {
            require_once DR.'/system/core/account-avatar.php';
            $vm['avatar_upload']=cms_account_avatar_upload_allowed($owner,$Config);
        }
    }
    catch(Throwable $e) {http_response_code(503);$vm['notice']=cms_t('j0397');$vm['error']=true;}
}
if (!$owner&&$User->authorized&&in_array($tab,['profile','projects'],true)) {
    require_once DR.'/system/core/project-account.php';
    try {
        $context=CmsCoreApiContext::session(cms_db(),cms_current_origin());
        if ($tab==='profile') {
            $surfaces=cms_profile_surface_model($context);
            $vm['profile_sections']=$surfaces['section'];unset($surfaces['section']);
            $vm['profile_surfaces']=$surfaces;
        } else $vm['projects']=cms_project_account_read($_GET,$context);
    } catch(Throwable $e) {
        $vm['notice']=cms_t('project_request_rejected');$vm['error']=true;
        if (http_response_code()<400) http_response_code($e instanceof DomainException||$e instanceof InvalidArgumentException?403:503);
    }
}
if (!$owner&&$User->authorized&&$tab==='preferences') {
    try {$vm['creations']=cms_account_creation_links(cms_db(),$User,$Config);}
    catch(Throwable $e) {http_response_code(503);$vm['notice']=cms_t('j0397');$vm['error']=true;}
}
if (!$owner&&$User->authorized&&$tab==='chat') {
    try {$vm['chats']=cms_account_chat_links(cms_db(),$User,$Config);}
    catch(Throwable $e) {http_response_code(503);$vm['notice']=cms_t('j0397');$vm['error']=true;}
}
if (!$owner&&$User->authorized&&$tab==='structures') {
    require_once DR.'/system/core/api.php';
    try {$vm['structures']=cms_core_api_call('structures.catalog',[],CmsCoreApiContext::session(cms_db(),cms_primary_origin()))['structures'];}
    catch(Throwable $e) {http_response_code(503);$vm['notice']=cms_t('j0397');$vm['error']=true;}
    try {
        $input=array_intersect_key($_GET,array_flip(['manage_type','manage_block']));
        if (array_key_exists('manage_block',$input)&&$input['manage_block']!=='') $input['manage_block']=cms_content_revision($input['manage_block'],1);
        else unset($input['manage_block']);
        $vm['management']=cms_core_api_call('content.management',$input,CmsCoreApiContext::session(cms_db(),cms_current_origin()))['model'];
    }
    catch(Throwable $e) {http_response_code(403);$vm['notice']=cms_t('j0530');$vm['error']=true;}
}
if (!$owner&&$User->authorized&&$tab==='files') {
    try {
        require_once DR.'/system/core/workspace-account.php';
        $vm['workspaces']=cms_workspace_account_read($_GET,CmsCoreApiContext::session(cms_db(),cms_current_origin()));
    } catch(Throwable $e) {
        $vm['notice']=cms_t('workspace_request_rejected');$vm['error']=true;
        if (http_response_code()<400) http_response_code($e instanceof DomainException||$e instanceof InvalidArgumentException?403:503);
    }
}
require_once DR.'/system/core/ui-surfaces.php';
$vm['shell_surfaces']=cms_ui_surface_shell();
$page=Page::find($Config->indexPage,$Config);
if (!$page) {http_response_code(503);exit;}
require sps_site_template_root($Config->template).'/account/index.php';
ob_end_flush();
