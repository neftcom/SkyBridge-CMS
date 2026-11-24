<?php
require('../system/global.dat');
if (session_status() === PHP_SESSION_ACTIVE) {
    $_SESSION = [];
    session_destroy();
    setcookie('sps_admin', '', ['expires'=>1,'path'=>'/','secure'=>HTTPS,'httponly'=>true,'samesite'=>'Strict']);
}
header('Location: index.php', true, 303);
