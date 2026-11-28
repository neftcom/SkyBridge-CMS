<?php
require('../system/global.dat');
if (cms_current_origin()!==cms_primary_origin()||!sps_admin_transport_allowed(HTTPS,$_SERVER) || $_SERVER['REQUEST_METHOD'] !== 'POST' || !sps_same_origin() || in_array(IP, $Config->ipBan,true)) {
    http_response_code(403); exit;
}
function sps_login_notice($code,$loginNotice) {
    global $Config,$act,$version;
    $status='gost';http_response_code($code);
    require DR.'/templates/admin/start.php';exit;
}
if (!sps_admin_login_token_valid($_POST['login_csrf']??null)) sps_login_notice(403,'Обновите форму входа.');
require_once DR.'/system/login-limit.php';
$rateDir=sps_data_root().'/temp/admin-login';
try { $retry=sps_login_window($rateDir,IP,time()); }
catch (Throwable $e) {http_response_code(503);exit('Вход временно недоступен.');}
if ($retry) {header('Retry-After: '.$retry);sps_login_notice(429,'Слишком много попыток. Повторите вход через '.ceil($retry/60).' мин.');}
$password = $_POST['password_form'] ?? '';
$hash = (string)$Config->adminPassword;
$valid = sps_admin_password_verify($password,$hash,(string)$Config->salt);
if ($valid) {
    try { $factor=sps_factor_auth($_POST['factor_code'] ?? ''); }
    catch (Throwable $e) {http_response_code(503);exit('Не удалось проверить защиту входа.');}
    $valid=$factor!==false;
}
if (!$valid) {
    http_response_code(403);
    System::notification('Отклонен вход в панель управления.', 'r');
    sps_login_notice(403,'Проверьте данные для входа.');
}
sps_login_window($rateDir,IP,time(),true);
sps_admin_login($Config,$factor);
sps_admin_login_token_clear();
header('Location: index.php', true, 303);
