<?php
require __DIR__.'/system/global.dat';
require_once DR.'/system/admin-entry.php';
require_once DR.'/system/site-templates.php';
require_once DR.'/system/core/account-lifecycle.php';
if (!cms_login_public_accounts($Config)) {http_response_code(404);header('Cache-Control: no-store');exit;}
header('Cache-Control: private, no-store');header('Content-Type: text/html; charset=utf-8');
header('Referrer-Policy: strict-origin');header('X-Robots-Tag: noindex, nofollow');
if (!HTTPS) {http_response_code(403);exit(cms_t('https_required'));}
require_once sps_site_template_root($Config->template).'/common/chrome.php';
require_once DR.'/system/core/personal-files.php';
require_once DR.'/system/core/content-management.php';
$method=$_SERVER['REQUEST_METHOD']??'GET';
if ($status==='admin'&&in_array($method,['GET','HEAD'],true)) {header('Location: /vid/index.php',true,303);exit;}
// The unqualified account address is the public login form; old links to
// private management views are not login entrypoints. Downloads keep 404.
if (!$User->authorized&&$status!=='admin'&&!array_key_exists('download',$_GET)&&
    (array_key_exists('manage_type',$_GET)||array_key_exists('p',$_GET))&&
    cms_request_redirect_home('/account.php',$_SERVER)) exit;

$notice='';$error=false;
if (!in_array($method,['GET','HEAD','POST'],true)) {header('Allow: GET, HEAD, POST');http_response_code(405);exit;}
try {
    if (isset($_GET['download'])) cms_personal_download($_GET['download']);
    if ($method==='POST') {
        if (!sps_same_origin()) throw new DomainException(cms_t('access_denied'));
        if (!$User->authorized&&$status!=='admin'&&in_array($act,['register_request','register_finish','reset_request','reset_finish'],true)) {
            if (!cms_security_token_match($_COOKIE['__Host-cms_login']??null,$_POST['csrf']??null)) throw new DomainException(cms_t('access_denied'));
            [$purpose,$phase]=explode('_',$act,2);
            if (!cms_account_challenge_allowed($purpose,$Config)) throw new DomainException(cms_t('access_denied'));
            $actor=hash('sha256',IP);
            if (!cms_rate_reserve('account-'.$phase,$actor,8,600)) {
                http_response_code(429);throw new DomainException(cms_t('j0044'));
            }
            if ($phase==='request') {
                cms_account_challenge_send($purpose,$_POST['email']??null,cms_current_origin());
                $notice=cms_t('j0043');
            } else {
                if (!cms_account_challenge_finish(cms_db(),$purpose,$_POST['email']??null,cms_current_origin(),
                    $_POST['code']??null,$_POST['login']??null,$_POST['password']??null,$_POST['confirm']??null,time()))
                    throw new DomainException(cms_t('j0044'));
                $notice=cms_t('j0045');
            }
        } elseif ($act==='login'&&!$User->authorized) {
            $token=$_COOKIE['__Host-cms_login']??null;$csrf=$_POST['csrf']??null;
            if (!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)||!is_string($csrf)||!hash_equals($token,$csrf))
                throw new DomainException(cms_t('access_denied'));
            if (cms_login_owner_identity($_POST['login']??null,$Config)) {
                $result=cms_owner_login_attempt($Config,'public',$_POST['login']??null,$_POST['password']??null,$_POST['factor_code']??'',$_POST['csrf']??null);
                if ($result!=='ok') {
                    http_response_code(cms_owner_login_status($result));
                    throw new DomainException(cms_t('j0486'));
                }
                header('Location: /vid/index.php',true,303);exit;
            }
            if (!sps_user_login_with_password($_POST['login']??null,$_POST['password']??null))
                throw new DomainException(cms_t('j0486'));
            setcookie('__Host-cms_login','',['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
        } elseif ($act==='logout'&&$User->authorized) {
            cms_user_require_post();
            sps_user_session_revoke($_COOKIE['__Host-cms_user']??null);
            setcookie('__Host-cms_user','',['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
        } elseif ($User->authorized&&$act==='scope_settings') {
            $type=cms_content_key($_POST['manage_type']??null);
            require_once DR.'/system/content-backup.php';
            $lock=sps_backup_lock(false);
            try {$params=cms_content_manage_action(cms_db(),$User->id,$type,$act,$_POST);}
            finally {fclose($lock);}
            header('Location: '.cms_local_path('/account.php?'.http_build_query(['manage_type'=>$type,'saved'=>1]+$params)),true,303);exit;
        } elseif ($User->authorized&&$act==='delete_file') {
            cms_personal_delete($_POST['file_id']??null);
        } else throw new DomainException(cms_t('access_denied'));
        if (!in_array($act,['register_request','register_finish','reset_request','reset_finish'],true)) {
            header('Location: '.cms_local_path('/account.php'),true,303);exit;
        }
    }
} catch(Throwable $e) {
    if (isset($_GET['download'])) {http_response_code(404);exit;}
    $error=true;$notice=$e instanceof DomainException?$e->getMessage():cms_t('j0397');
    if (http_response_code()<400) http_response_code($e instanceof DomainException?403:503);
}
$csrf=$User->authorized?cms_user_csrf():bin2hex(random_bytes(32));
if (!$User->authorized) setcookie('__Host-cms_login',$csrf,['expires'=>time()+900,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
$vm=['title'=>cms_t('j0385'),'login'=>$User->authorized?(string)$User->login:'',
    'authorized'=>$User->authorized,'notice'=>$notice,'error'=>$error,'csrf'=>$csrf,
    'owner_login'=>cms_login_owner_public($Config)&&cms_current_origin()===cms_primary_origin(),
    'register'=>cms_account_challenge_allowed('register',$Config),'reset'=>cms_account_challenge_allowed('reset',$Config),
    'challenge_action'=>$act];
$vm['management']=null;$vm['structures']=[];
if ($User->authorized) {
    require_once DR.'/system/core/site-section-routes.php';
    try {$vm['structures']=cms_transaction(cms_db(),static fn(PDO $db)=>cms_account_structure_catalog($db,$User->id,cms_primary_origin()));}
    catch(Throwable $e) {http_response_code(503);$vm['notice']=cms_t('j0397');$vm['error']=true;}
    try {$vm['management']=cms_transaction(cms_db(),static fn(PDO $db)=>cms_content_manage_model($db,$User->id,$_GET));}
    catch(Throwable $e) {http_response_code(403);$vm['notice']=cms_t('j0530');$vm['error']=true;}
}
$vm['personal']=null;
try {$vm['personal']=cms_personal_model($User,filter_var($_GET['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1);}
catch(Throwable $e){$vm['notice']=cms_t('j0397');$vm['error']=true;}
$page=Page::find($Config->indexPage,$Config);
if (!$page) {http_response_code(503);exit;}
require sps_site_template_root($Config->template).'/account/index.php';
ob_end_flush();
