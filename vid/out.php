<?php
require dirname(__DIR__).'/system/global.dat';
// Logout is a CSRF-protected state change, not a navigational GET.
sps_admin_post();
$scope=$_POST['scope']??'current';
if (!in_array($scope,['current','all'],true)) {http_response_code(422);exit(cms_t('request_rejected'));}
if ($scope==='all') {
    require_once DR.'/system/login-limit.php';
    try {
        $directory=sps_data_path('temp/admin-session-revoke');
        $wait=sps_login_window($directory,IP,time());
        if ($wait>0) {http_response_code(429);header('Retry-After: '.$wait);exit(cms_t('request_rejected'));}
        if (!sps_admin_password_verify($_POST['current_password']??null,(string)$Config->adminPassword)||!sps_is_admin($Config)) {
            http_response_code(403);exit(cms_t('account_password_wrong'));
        }
        sps_admin_generation_rotate($_SESSION['generation']);
        try {sps_login_window($directory,IP,time(),true);} catch(Throwable) {}
        System::notification(cms_t('admin_sessions_revoked'));
    } catch(Throwable) {http_response_code(503);exit(cms_t('request_rejected'));}
}
if (session_status()===PHP_SESSION_ACTIVE) {
    $_SESSION=[];
    session_destroy();
}
setcookie(cms_security_admin_cookie(HTTPS),'',[
    'expires'=>time()-86400,'path'=>'/','domain'=>'','secure'=>HTTPS,'httponly'=>true,'samesite'=>'Strict'
]);
header('Cache-Control: no-store');
header('Location: /',true,303);
exit;
