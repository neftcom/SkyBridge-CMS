<?php
require('../system/global.dat');
if ($status !== 'admin') {http_response_code(403);exit;}
sps_admin_post();
if (session_status() === PHP_SESSION_ACTIVE) {
    $_SESSION = [];
    session_destroy();
    setcookie(cms_security_admin_cookie(HTTPS), '', ['expires'=>1,'path'=>'/','domain'=>'','secure'=>HTTPS,'httponly'=>true,'samesite'=>'Strict']);
}
header('Location: index.php', true, 303);
