<?php
require dirname(__DIR__).'/system/global.dat';
// Logout is a CSRF-protected state change, not a navigational GET.
sps_admin_post();
if (session_status()===PHP_SESSION_ACTIVE) {
    $_SESSION=[];
    session_destroy();
}
setcookie(cms_security_admin_cookie(HTTPS),'',[
    'expires'=>time()-86400,'path'=>'/','domain'=>'','secure'=>HTTPS,'httponly'=>true,'samesite'=>'Strict'
]);
header('Cache-Control: no-store');
header('Location: index.php',true,303);
exit;
