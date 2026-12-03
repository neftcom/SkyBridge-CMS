<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/core/login-policy.php';
require_once __DIR__.'/admin-session.php';
require_once __DIR__.'/login-limit.php';

// Both owner entrypoints share identity, password, factor, rate limit and
// privileged session. A visitor token cannot grant owner permissions.
function cms_owner_login_attempt(object $config,string $entry,$login,$password,$factorCode,$csrf): string {
    if (!cms_login_owner_entry_allowed($entry,$config)||cms_current_origin()!==cms_primary_origin()||
        !sps_admin_transport_allowed(HTTPS,$_SERVER)||($_SERVER['REQUEST_METHOD']??'')!=='POST'||
        !sps_same_origin()||in_array(IP,$config->ipBan??[],true)) return 'denied';
    $tokenOk=$entry==='public'?cms_security_token_match($_COOKIE['__Host-cms_login']??null,$csrf):
        sps_admin_login_token_valid($csrf);
    if (!$tokenOk) return 'denied';
    $directory=sps_data_path('temp/admin-login');$policyGuard=null;
    try {
        $policyGuard=sps_storage_lock(sps_data_path('config/config.dat').'.lock',false);
        $live=(object)cms_site_config();
        if (!cms_login_owner_entry_allowed($entry,$live)||!hash_equals(cms_login_private_path($config),cms_login_private_path($live))) return 'denied';
        $config=$live;
        $wait=sps_login_window($directory,IP,time());
        if ($wait>0) {header('Retry-After: '.$wait);return 'limit';}
        $valid=sps_admin_password_verify($password,(string)$config->adminPassword,(string)($config->salt??''));
        if (!$valid||!cms_login_owner_identity($login,$config)) {System::notification('Отклонена попытка входа.','r');return 'denied';}
        $factor=sps_factor_auth($factorCode);
        if ($factor===false) {System::notification('Отклонена попытка входа.','r');return 'denied';}
        sps_user_session_revoke($_COOKIE['__Host-cms_user']??null);
        setcookie('__Host-cms_user','',['expires'=>1,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
        sps_login_window($directory,IP,time(),true);
        sps_admin_login($config,$factor);
        // The owner's protected session is independent of display preferences.
        try {
            require_once __DIR__.'/core/account-lifecycle.php';
            $profile=cms_account_self_model(cms_db(),(int)$_SESSION['account_id'],true);
            cms_account_self_language_cookie($profile['language']);
        } catch(Throwable $e) {error_log('CMS: account language preference unavailable');}
        sps_admin_login_token_clear();
        setcookie('__Host-cms_login','',['expires'=>1,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
        return 'ok';
    } catch(Throwable $failure) {
        error_log('CMS: owner login failed: '.get_class($failure));
        return 'unavailable';
    } finally {if (is_resource($policyGuard)) fclose($policyGuard);}
}
function cms_owner_login_status(string $result): int {
    return match($result) {'ok'=>200,'limit'=>429,'unavailable'=>503,default=>403};
}

// Dispatch only from the public router after an exact private route match.
function cms_private_login_view(object $config,string $status): void {
    if (!cms_login_owner_entry_allowed('private',$config)||cms_current_origin()!==cms_primary_origin()||
        !sps_admin_transport_allowed(HTTPS,$_SERVER)||cms_owner_row()===null) {http_response_code(404);return;}
    header('Cache-Control: private, no-store');header('Referrer-Policy: strict-origin');header('X-Robots-Tag: noindex, nofollow');
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    if (!in_array($method,['GET','HEAD','POST'],true)) {header('Allow: GET, HEAD, POST');http_response_code(405);return;}
    if ($status==='admin') {header('Location: /vid/index.php',true,303);return;}
    $notice='';
    if ($method==='POST') {
        $result=cms_owner_login_attempt($config,'private',$_POST['login']??null,$_POST['password_form']??null,
            $_POST['factor_code']??'',$_POST['login_csrf']??null);
        if ($result==='ok') {header('Location: /vid/index.php',true,303);return;}
        http_response_code(cms_owner_login_status($result));$notice=cms_t('j0486');
    }
    $entry=cms_login_private_path($config);
    require DR.'/templates/admin/private-login.php';
}
