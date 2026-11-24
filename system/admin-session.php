<?php
// Server-side state for administrators. Public visitors do not acquire a session.
function sps_session_start() {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        ini_set('session.use_strict_mode', '1');
        session_name('sps_admin');
        session_set_cookie_params(['path'=>'/', 'secure'=>HTTPS, 'httponly'=>true, 'samesite'=>'Strict']);
        session_start();
    }
}
function sps_admin_login($config) {
    sps_session_start();
    session_regenerate_id(true);
    $_SESSION = ['credential'=>hash('sha256', $config->adminPassword), 'last'=>time(),
        'csrf'=>bin2hex(random_bytes(32))];
}
function sps_is_admin($config) {
    if (!isset($_COOKIE['sps_admin'])) return false;
    sps_session_start();
    if (empty($_SESSION['credential']) || empty($config->adminPassword)
        || !hash_equals($_SESSION['credential'], hash('sha256', $config->adminPassword))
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
