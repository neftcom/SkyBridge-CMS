<?php
require_once __DIR__.'/admin-factor.php';
require_once __DIR__.'/admin-credentials.php';
require_once __DIR__.'/admin-actions.php';
// Server-side state for administrators. Public visitors do not acquire a session.
function sps_session_start() {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        ini_set('session.use_strict_mode', '1');
        require_once __DIR__.'/private-storage.php';
        session_save_path(sps_private_mkdir(sps_data_path('temp/sessions')));
        session_name('sps_admin');
        session_set_cookie_params(['path'=>'/', 'secure'=>HTTPS, 'httponly'=>true, 'samesite'=>'Strict']);
        session_start();
    }
}
function sps_admin_login($config,$factor=null) {
    $factor ??= $_SESSION['factor'] ?? '';
    sps_session_start();
    session_regenerate_id(true);
    $_SESSION = ['credential'=>hash('sha256', $config->adminPassword), 'last'=>time(),
        'factor'=>$factor,'csrf'=>bin2hex(random_bytes(32))];
}
function sps_is_admin($config) {
    if (!sps_admin_transport_allowed(HTTPS,$_SERVER) || !isset($_COOKIE['sps_admin'])) return false;
    sps_session_start();
    if (empty($_SESSION['credential']) || empty($config->adminPassword)
        || !hash_equals($_SESSION['credential'], hash('sha256', $config->adminPassword))
        || ($_SESSION['factor'] ?? '')!==sps_factor_marker()
        || time() - $_SESSION['last'] > (int)$config->timeAuth) return false;
    $_SESSION['last'] = time();
    return true;
}
function sps_same_origin() {
    $expected = (HTTPS ? 'https://' : 'http://').strtolower($_SERVER['HTTP_HOST']);
    if (isset($_SERVER['HTTP_ORIGIN'])) return strtolower($_SERVER['HTTP_ORIGIN']) === $expected;
    if (isset($_SERVER['HTTP_SEC_FETCH_SITE'])) return $_SERVER['HTTP_SEC_FETCH_SITE'] === 'same-origin';
    $parts = parse_url($_SERVER['HTTP_REFERER'] ?? '');
    return isset($parts['scheme'], $parts['host']) && strtolower($parts['scheme'].'://'.$parts['host']
        .(isset($parts['port']) ? ':'.$parts['port'] : '')) === $expected;
}
function sps_admin_post() {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_SESSION['csrf'])
        || !is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        http_response_code(403); exit('Запрос отклонен.');
    }
}

function sps_admin_csrf_input() {
    return '<input type="hidden" name="csrf" value="'.htmlspecialchars($_SESSION['csrf'],ENT_QUOTES,'UTF-8').'">';
}

function sps_admin_button($url,$params,$label,$confirm=false,?string $icon=null,bool $disabled=false) {
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $form='<form style="display:inline" method="post" action="'.$h($url).'"'
        .($confirm?' onsubmit="return confirm(\'Подтвердите действие\')"':'').'>'.sps_admin_csrf_input();
    foreach ($params as $key=>$value) $form.='<input type="hidden" name="'.$h($key).'" value="'.$h($value).'">';
    $attrs=$icon===null?'':sps_admin_icon_attrs($icon,$label);
    return $form.'<button type="submit"'.$attrs.($disabled?' disabled':'').'>'
        .($icon===null?$h($label):sps_admin_icon_svg($icon)).'</button></form>';
}

function sps_admin_row_button($module,$act,$position,$row,$label,bool $disabled=false) {
    $icon=match($act) {'up_link'=>'up','down_link'=>'down','dell'=>'delete',default=>null};
    return sps_admin_button('module.php?module='.$module, ['act'=>$act,'row'=>(string)$position,
        'revision'=>hash('sha256',rtrim($row,"\r\n"))],$label,$act==='dell',$icon,$disabled);
}
