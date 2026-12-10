<?php
require_once __DIR__.'/admin-factor.php';
require_once __DIR__.'/core/hosts.php';
require_once __DIR__.'/admin-credentials.php';
require_once __DIR__.'/admin-actions.php';
require_once __DIR__.'/core/security.php';
require_once __DIR__.'/admin-session-generation.php';
// Server-side state for administrators. Public visitors do not acquire a session.
function sps_session_start() {
    if (filter_var(ini_get('session.auto_start'),FILTER_VALIDATE_BOOLEAN))
        throw new RuntimeException('Отключите автоматический запуск сеанса PHP.');
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (session_name()!==cms_security_admin_cookie(HTTPS)) throw new RuntimeException('Недопустимый автоматический сеанс PHP.');
        return;
    }
    // PHP 8.4 deprecates non-default SID settings and URL-based sessions.
    // Keep the existing ID format; enforce cookie-only transport and strict IDs.
    if (ini_get('session.save_handler')!=='files')
        throw new RuntimeException('Настройте файловые сеансы PHP без автоматического запуска.');
    foreach (['session.use_cookies'=>'1','session.use_only_cookies'=>'1','session.use_trans_sid'=>'0','session.use_strict_mode'=>'1'] as $key=>$value) {
        $enabled=$value==='1';
        if (filter_var(ini_get($key),FILTER_VALIDATE_BOOLEAN)!==$enabled && ini_set($key,$value)===false)
            throw new RuntimeException('Не удалось настроить защиту сеанса.');
        if (filter_var(ini_get($key),FILTER_VALIDATE_BOOLEAN)!==$enabled) throw new RuntimeException('Недопустимые настройки сеанса PHP.');
    }
    if ((int)ini_get('session.gc_maxlifetime')<86400 && ini_set('session.gc_maxlifetime','86400')===false)
        throw new RuntimeException('Invalid session storage lifetime.');
    require_once __DIR__.'/private-storage.php';
    if (session_save_path(sps_admin_generation_directory())===false
        || session_name(cms_security_admin_cookie(HTTPS))===false
        || !session_set_cookie_params(['lifetime'=>0,'path'=>'/','domain'=>'','secure'=>HTTPS,'httponly'=>true,'samesite'=>'Strict'])
        || !session_start()) throw new RuntimeException('Не удалось открыть сессию.');
}
function sps_admin_login($config,$factor=null) {
    $factor ??= $_SESSION['factor'] ?? '';
    $owner=cms_owner_row();
    if (!$owner||!cms_access_current(cms_db(),(int)$owner['id'])||!hash_equals($owner['password_hash'],(string)$config->adminPassword)||$owner['factor_marker']!==$factor||cms_current_origin()!==cms_primary_origin())
        throw new RuntimeException('Owner credentials changed.');
    sps_session_start();
    if (!session_regenerate_id(true)) throw new RuntimeException('Не удалось обновить сессию.');
    $generation=sps_admin_generation(true);
    $_SESSION = ['generation'=>$generation,'account_id'=>(int)$owner['id'],'credential'=>hash('sha256', $owner['password_hash']), 'created'=>time(),'last'=>time(),
        'factor'=>$factor,'origin'=>cms_current_origin(),'csrf'=>bin2hex(random_bytes(32))];
}
function sps_is_admin($config) {
    $cookie=$_COOKIE[cms_security_admin_cookie(HTTPS)] ?? null;
    if (!sps_admin_transport_allowed(HTTPS,$_SERVER) || in_array($_SERVER['HTTP_SEC_FETCH_SITE']??null,['cross-site','same-site'],true) || !is_string($cookie)
        || !preg_match('/^[a-zA-Z0-9,-]{1,256}$/D',$cookie)) return false;
    try {
        sps_session_start();
        $owner=cms_owner_row();
        if (!$owner||($_SESSION['account_id']??null)!==(int)$owner['id']||!cms_access_current(cms_db(),(int)$owner['id'])||cms_current_origin()!==cms_primary_origin()) return false;
        $now=time();$credential=$_SESSION['credential'] ?? null;
        if (!is_string($credential) || !is_string($config->adminPassword ?? null) || $config->adminPassword===''
            || !hash_equals($credential,hash('sha256',$owner['password_hash']))
            || !sps_admin_generation_matches($_SESSION,sps_admin_generation())
            || !cms_security_session_time($_SESSION,$now,(int)$config->timeAuth)
            || !is_string($_SESSION['csrf'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D',$_SESSION['csrf'])
            || ($_SESSION['factor'] ?? null)!==sps_factor_marker() || ($_SESSION['origin'] ?? null)!==cms_current_origin()) return false;
        // Cross-site requests are rejected by the common bootstrap and must
        // not extend the lifetime of a valid session.
        if (!in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['cross-site','same-site'],true)
            && (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST' || sps_same_origin())) $_SESSION['last']=$now;
        return true;
    } catch (Throwable $error) {return false;}
}
function sps_same_origin() {
    $host=$_SERVER['HTTP_HOST']??null;
    if (!is_string($host)) return false;
    $expected=cms_security_origin((HTTPS?'https://':'http://').$host);
    // Host validation occurs in the common bootstrap. Never trust proxy headers.
    return $expected!==null&&cms_security_same_origin($_SERVER,$expected);
}
function sps_admin_login_token(): string {
    if (!sps_admin_transport_allowed(HTTPS,$_SERVER)||cms_current_origin()!==cms_primary_origin()) return '';
    $token=bin2hex(random_bytes(32));
    if (!setcookie(cms_security_login_cookie(HTTPS),$token,['expires'=>time()+900,'path'=>'/','domain'=>'','secure'=>HTTPS,'httponly'=>true,'samesite'=>'Strict']))
        throw new RuntimeException('Cannot issue login token.');
    return $token;
}
function sps_admin_login_token_valid($form): bool {
    return cms_security_token_match($_COOKIE[cms_security_login_cookie(HTTPS)]??null,$form);
}
function sps_admin_login_token_clear(): void {
    setcookie(cms_security_login_cookie(HTTPS),'',['expires'=>1,'path'=>'/','domain'=>'','secure'=>HTTPS,'httponly'=>true,'samesite'=>'Strict']);
}
function sps_admin_post() {
    if (($GLOBALS['status']??'')!=='admin'||!sps_is_admin($GLOBALS['Config'])||!sps_same_origin()||($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_SESSION['csrf'])
        || !is_string($_SESSION['csrf']) || !is_string($_POST['csrf'] ?? null)
        || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        require_once __DIR__.'/core/locale.php';
        http_response_code(403); exit(cms_t('request_rejected'));
    }
}

function sps_admin_csrf_input() {
    return '<input type="hidden" name="csrf" value="'.htmlspecialchars($_SESSION['csrf'],ENT_QUOTES,'UTF-8').'">';
}

function sps_admin_button($url,$params,$label,$confirm=false,?string $icon=null,bool $disabled=false) {
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    require_once __DIR__.'/core/locale.php';
    $confirmation='return confirm('.json_encode(cms_t('project_confirm'),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE).')';
    $form='<form style="display:inline" method="post" action="'.$h($url).'"'
        .($confirm?' onsubmit="'.$h($confirmation).'"':'').'>'.sps_admin_csrf_input();
    foreach ($params as $key=>$value) $form.='<input type="hidden" name="'.$h($key).'" value="'.$h($value).'">';
    $attrs=$icon===null?'':sps_admin_icon_attrs($icon,$label);
    return $form.'<button type="submit"'.$attrs.($disabled?' disabled':'').'>'
        .($icon===null?$h($label):sps_admin_icon_svg($icon)).'</button></form>';
}

