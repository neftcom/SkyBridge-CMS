<?php
require_once dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/core/login-policy.php';
require_once DR.'/system/admin-recovery.php';
require_once DR.'/system/login-limit.php';
foreach(['Content-Type: text/html; charset=utf-8','Cache-Control: private, no-store',
    'Referrer-Policy: strict-origin','X-Frame-Options: DENY','X-Content-Type-Options: nosniff'] as $line) header($line);
if (cms_current_origin()!==cms_primary_origin()||!sps_admin_transport_allowed(HTTPS,$_SERVER)||in_array(IP,$Config->ipBan,true)) {
    http_response_code(403);exit('Используйте защищённый адрес панели.');
}
$admin=$status==='admin';
$recoveryEntry='/vid/newpassword.php';
if (!$admin) {
    if (!empty($cmsPrivateRecovery)) {
        if (!cms_login_owner_entry_allowed('private',$Config)) {http_response_code(404);exit;}
        $recoveryEntry=cms_login_private_path($Config).'/recover';
    } elseif (!cms_login_owner_public($Config)&&!cms_login_owner_entry_allowed('direct',$Config)) {
        http_response_code(404);exit;
    }
}
$method=$_SERVER['REQUEST_METHOD']??'GET';
if (!in_array($method,['GET','HEAD','POST'],true)) {header('Allow: GET, HEAD, POST');http_response_code(405);exit;}
$message='';$code='';$done=false;
if ($method==='POST') {
    if (!sps_same_origin()) {http_response_code(403);exit;}
    if ($admin) sps_admin_post();
    $operation=$_POST['action']??null;
    $directory=sps_data_root().'/temp/admin-login';
    try {
        $wait=sps_login_window($directory,IP,time());
        if ($wait) {
            header('Retry-After: '.$wait);http_response_code(429);
            $message='Превышено число попыток. Повторите позже.';
        } elseif ($admin&&$operation==='issue') {
            $code=sps_admin_recovery_issue($Config,$_POST['password']??null,[System::class,'saveConfig']);
            sps_login_window($directory,IP,time(),true);
            $message='Создан новый одноразовый код. Прежний аннулирован.';
        } elseif (!$admin&&$operation==='reset') {
            $done=sps_admin_recovery_reset($Config,$_POST['recovery']??null,$_POST['password']??null,
                $_POST['confirm']??null,[System::class,'saveConfig']);
            if ($done) {
                sps_login_window($directory,IP,time(),true);
                $message='Пароль заменён. Войдите снова с действующим вторым фактором, если он включён.';
            } else {http_response_code(403);$message='Проверьте резервный код и новые пароли.';}
        } else {http_response_code(403);$message='Операция недоступна.';}
    } catch(Throwable $failure) {
        http_response_code(422);
        $message=$admin&&$failure instanceof RuntimeException?$failure->getMessage():'Не удалось восстановить пароль. Используйте серверный доступ.';
    }
}
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="referrer" content="strict-origin"><meta name="robots" content="noindex,nofollow"><title>Восстановление доступа</title><link rel="stylesheet" href="/templates/admin/assets/style.min.css"><link rel="stylesheet" href="/templates/admin/assets/panel.css"></head>
<body class="sps-panel"><main class="login-screen"><section class="login-card">
<h1><?=$admin?'Одноразовый резервный код':'Восстановление доступа'?></h1>
<?php if($message!==''): ?><p role="status"><?=cms_h($message)?></p><?php endif; ?>
<?php if($code!==''): ?><p>Сохраните код сейчас: повторно он не отображается.</p><pre style="overflow-wrap:anywhere;white-space:pre-wrap;user-select:all"><?=cms_h($code)?></pre><?php endif; ?>
<?php if($admin): ?>
<form method="post" action="<?=cms_h($recoveryEntry)?>"><?=sps_admin_csrf_input()?>
<input type="hidden" name="action" value="issue"><label>Текущий пароль<input name="password" type="password" autocomplete="current-password" required></label>
<button>Выпустить код</button></form>
<p>Код действует один раз, не заменяет второй фактор и становится недействительным после смены пароля.</p>
<p><a href="setting.php?act=pass">Настройки пароля</a></p>
<?php elseif(!$done): ?>
<form method="post" action="<?=cms_h($recoveryEntry)?>"><input type="hidden" name="action" value="reset">
<label>Резервный код<input name="recovery" autocomplete="off" spellcheck="false" maxlength="100" required></label>
<label>Новый пароль<input name="password" type="password" autocomplete="new-password" required></label>
<label>Подтверждение<input name="confirm" type="password" autocomplete="new-password" required></label>
<button>Восстановить</button></form>
<details><summary>Нет резервного кода?</summary><p>Владелец сервера может запустить <code>php system/cli/admin-password.php</code> и передать новый пароль через стандартный ввод.</p></details>
<?php endif; ?>
<p><a href="<?=cms_h($admin?'/vid/index.php':cms_login_owner_return($Config))?>">Вход в панель</a></p></section></main></body></html>
