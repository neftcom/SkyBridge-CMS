<?php
require('../system/global.dat');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !sps_same_origin() || in_array(IP, $Config->ipBan)) {
    http_response_code(403); exit;
}
function sps_login_notice($code,$loginNotice) {
    global $Config,$act,$version;
    $status='gost';http_response_code($code);
    require DR.'/templates/admin/start.php';exit;
}
require_once DR.'/system/login-limit.php';
$rateDir=sps_data_root().'/temp/admin-login';
try { $retry=sps_login_window($rateDir,IP,time()); }
catch (Throwable $e) {http_response_code(503);exit('Вход временно недоступен.');}
if ($retry) {header('Retry-After: '.$retry);sps_login_notice(429,'Слишком много попыток. Повторите вход через '.ceil($retry/60).' мин.');}
$password = $_POST['password_form'] ?? '';
$hash = (string)$Config->adminPassword;
$valid = is_string($password) && $password !== '' && password_verify($password, $hash);
if (!$valid && is_string($password) && $password !== '' && preg_match('/^[a-f0-9]{32}$/D', $hash)) {
    // Upgrade an existing installation after a successful login.
    $valid = hash_equals($hash, cipherPass(cipherPass($password, $Config->salt), $Config->salt));
    if ($valid) {
        $Config->adminPassword = password_hash($password, PASSWORD_DEFAULT);
        $valid = System::saveConfig($Config);
    }
}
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
header('Location: index.php', true, 303);
