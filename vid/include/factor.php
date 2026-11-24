<?php
if (($status ?? '')!=='admin') {http_response_code(403);exit;}
$marker=sps_factor_marker();$active=str_starts_with($marker,'on-');$message='';$codes=[];
$secure=HTTPS || (in_array($_SERVER['REMOTE_ADDR'] ?? '',['127.0.0.1','::1'],true)
    && in_array($_SERVER['SERVER_NAME'] ?? '',['localhost','127.0.0.1','[::1]'],true));
if (!$secure) {unset($_SESSION['factor_setup']);}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    sps_admin_post();
    try {
        if (!$secure)
            throw new RuntimeException('Для настройки входа откройте сайт по HTTPS.');
        $action=$_POST['action'] ?? '';
        if (in_array($action,['start','disable'],true) && !password_verify((string)($_POST['password'] ?? ''),$Config->adminPassword))
            throw new RuntimeException('Текущий пароль не подтвержден.');
        if ($action==='start' && !$active) {
            sps_private_area('login');
            $_SESSION['factor_setup']=['secret'=>sps_factor_secret(),'expires'=>time()+600,'attempts'=>0,'marker'=>$marker];
        } elseif ($action==='confirm' && !$active) {
            $setup=$_SESSION['factor_setup'] ?? [];
            if (($setup['expires'] ?? 0)<time() || $setup['attempts']>=5) {
                unset($_SESSION['factor_setup']); throw new RuntimeException('Начните подключение заново.');
            }
            $_SESSION['factor_setup']['attempts']++;
            [$marker,$codes]=sps_factor_enable($setup['marker'],$setup['secret'],(string)($_POST['code'] ?? ''));
            sps_admin_login($Config,$marker);$active=true;
        } elseif ($action==='disable' && $active) {
            $marker=sps_factor_auth($_POST['code'] ?? '',true,$marker);
            if ($marker===false) throw new RuntimeException('Проверьте код подтверждения.');
            sps_admin_login($Config,$marker);$active=false;$message='Вход по коду выключен.';
        } else throw new RuntimeException('Обновите страницу настроек.');
    } catch(Throwable $e) {$message=$e instanceof RuntimeException?$e->getMessage():'Не удалось изменить защиту входа.';}
}
$setup=$_SESSION['factor_setup'] ?? null;
if ($setup && $setup['expires']<time()) {unset($_SESSION['factor_setup']);$setup=null;}
$h=static fn($v)=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
?>
<div class="header"><h1>Защита входа</h1></div><div class="menu_page"><a class="link" href="setting.php">Настройки</a></div>
<div class="content"><?php if ($message): ?><p role="status"><?=$h($message)?></p><?php endif;?>
<?php if ($codes): ?><h2>Сохраните резервные коды</h2><p>Каждый код подходит для одного входа при потере телефона. Скопируйте список сейчас.</p><pre><?=$h(implode("\n",$codes))?></pre><?php endif;?>
<p>Вход по коду приложения <?=$active?'включен':'выключен'?>.</p>
<form method="post"><?=sps_admin_csrf_input()?>
<?php if (!$active && $setup): $uri='otpauth://totp/'.rawurlencode('SPS:'.SERVER).'?'.http_build_query(['secret'=>$setup['secret'],'issuer'=>'SPS','digits'=>6,'period'=>30]); ?>
<p><a href="<?=$h($uri)?>">Открыть в приложении-аутентификаторе</a> или введите ключ вручную <code><?=$h($setup['secret'])?></code>.</p>
<p><label>Код из приложения <input name="code" inputmode="numeric" autocomplete="one-time-code" required></label></p>
<button name="action" value="confirm">Подтвердить подключение</button>
<?php else: ?><label>Текущий пароль <input type="password" name="password" autocomplete="current-password" required></label>
<?php if ($active): ?><p><label>Код приложения или резервный код <input name="code" autocomplete="one-time-code" required></label></p><?php endif;?>
<button name="action" value="<?=$active?'disable':'start'?>"><?=$active?'Выключить вход по коду':'Подключить приложение'?></button>
<?php endif;?></form></div>
