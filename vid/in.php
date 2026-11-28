<?php
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/login-limit.php';

function cms_admin_login_failed(int $code,string $message): never {
    global $Config,$act,$version,$ADMIN_HEAD_HTML,$ADMIN_END_HTML;
    $status='gost';$loginNotice=$message;
    http_response_code($code);
    require DR.'/templates/admin/start.php';
    exit;
}
if (($_SERVER['REQUEST_METHOD']??'')!=='POST'||!sps_admin_transport_allowed(HTTPS,$_SERVER)||
    cms_primary_origin()!==cms_current_origin()||!sps_same_origin()||in_array(IP,$Config->ipBan,true)) {
    http_response_code(403);exit;
}
if (!sps_admin_login_token_valid($_POST['login_csrf']??null))
    cms_admin_login_failed(403,'Откройте новую форму входа.');

$attempts=sps_data_root().'/temp/admin-login';
try {$delay=sps_login_window($attempts,IP,time());}
catch(Throwable) {cms_admin_login_failed(503,'Сервис входа временно недоступен.');}
if ($delay>0) {
    header('Retry-After: '.$delay);
    cms_admin_login_failed(429,'Повторите вход через '.ceil($delay/60).' мин.');
}
$factor=false;
if (sps_admin_password_verify($_POST['password_form']??null,(string)$Config->adminPassword,(string)$Config->salt)) {
    try {$factor=sps_factor_auth($_POST['factor_code']??'');}
    catch(Throwable) {cms_admin_login_failed(503,'Не удалось проверить второй фактор.');}
}
if ($factor===false) {
    System::notification('Отклонена попытка входа.','r');
    cms_admin_login_failed(403,'Проверьте пароль и код подтверждения.');
}
try {
    sps_login_window($attempts,IP,time(),true);
    sps_admin_login($Config,$factor);
    sps_admin_login_token_clear();
} catch(Throwable) {cms_admin_login_failed(503,'Не удалось открыть сессию.');}
header('Location: index.php',true,303);exit;
