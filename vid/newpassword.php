<?php
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/admin-recovery.php';
require_once DR.'/system/login-limit.php';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
if (cms_current_origin()!==cms_primary_origin()||!sps_admin_transport_allowed(HTTPS,$_SERVER) || in_array(IP,$Config->ipBan,true)) {
    http_response_code(403);exit('Откройте панель управления по HTTPS.');
}
$admin=$status==='admin';
$method=$_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method,['GET','POST','HEAD'],true)) {header('Allow: GET, HEAD, POST');http_response_code(405);exit;}
$message='';$code='';$done=false;
if ($method==='POST') {
    if (!sps_same_origin()) {http_response_code(403);exit('Запрос отклонен.');}
    if ($admin) sps_admin_post();
    try {
        $dir=sps_data_root().'/temp/admin-login';
        $retry=sps_login_window($dir,IP,time());
        if ($retry) {header('Retry-After: '.$retry);http_response_code(429);$message='Слишком много попыток. Повторите позже.';}
        elseif ($admin && ($_POST['action'] ?? '')==='issue') {
            $code=sps_admin_recovery_issue($Config,$_POST['password'] ?? null,[System::class,'saveConfig']);
            $message='Новый резервный код создан. Предыдущий код больше не действует.';
            sps_login_window($dir,IP,time(),true);
        } elseif (!$admin && ($_POST['action'] ?? '')==='reset') {
            if (sps_admin_recovery_reset($Config,$_POST['recovery'] ?? null,$_POST['password'] ?? null,$_POST['confirm'] ?? null,[System::class,'saveConfig'])) {
                $done=true;$message='Пароль изменен. Войдите заново. Если включен второй фактор, он по-прежнему потребуется.';
                sps_login_window($dir,IP,time(),true);
            } else {http_response_code(403);$message='Не удалось восстановить пароль. Проверьте код и совпадение новых паролей.';}
        } else {http_response_code(403);$message='Запрос отклонен.';}
    } catch(Throwable $e) {
        http_response_code(422);
        $message=$admin && $e instanceof RuntimeException?$e->getMessage():'Не удалось выполнить восстановление. Используйте доступ к серверу.';
    }
}
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Восстановление пароля</title>
<link rel="stylesheet" href="/templates/admin/assets/style.min.css"><link rel="stylesheet" href="/templates/admin/assets/panel.css?v=11">
</head><body class="sps-panel"><main class="login-screen"><section class="login-card">
<h1><?=$admin?'Резервный код восстановления':'Восстановление пароля'?></h1>
<?php if ($message!==''): ?><p role="status"><?=$h($message)?></p><?php endif; ?>
<?php if ($code!==''): ?><p>Сохраните код в защищенном месте. Он показывается только один раз.</p><pre style="white-space:pre-wrap;overflow-wrap:anywhere;user-select:all"><?=$h($code)?></pre><?php endif; ?>
<?php if ($admin): ?><form method="post" action="newpassword.php"><?=sps_admin_csrf_input()?>
<input type="hidden" name="action" value="issue"><label>Текущий пароль<input type="password" name="password" autocomplete="current-password" required></label>
<button type="submit">Создать новый резервный код</button></form>
<p>Код одноразовый. Смена пароля аннулирует его. Он не заменяет код приложения второго фактора.</p><a href="setting.php?act=pass">К настройкам пароля</a>
<?php elseif (!$done): ?><form method="post" action="newpassword.php"><input type="hidden" name="action" value="reset">
<label>Резервный код восстановления пароля<input name="recovery" autocomplete="off" spellcheck="false" required maxlength="100"></label>
<label>Новый пароль<input type="password" name="password" autocomplete="new-password" required></label>
<label>Повторите новый пароль<input type="password" name="confirm" autocomplete="new-password" required></label>
<button type="submit">Восстановить пароль</button></form>
<details><summary>Нет резервного кода?</summary><p>Если код не был создан заранее или утрачен, владелец хостинга может изменить пароль через серверную команду <code>php system/cli/admin-password.php</code> (пароль передается через стандартный ввод). Обратитесь к администратору хостинга.</p></details>
<?php endif; ?><a href="index.php">Вернуться ко входу</a>
</section></main></body></html>
