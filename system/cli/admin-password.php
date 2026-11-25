<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('DR', dirname(__DIR__, 2));
require_once DR.'/system/storage/paths.php';
sps_storage_assert_layout();
define('JSON_FLAGS', JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
require DR.'/system/function.dat';
require DR.'/system/classes/System.dat';
$password = rtrim((string)fgets(STDIN), "\r\n");
if ($password === '') { fwrite(STDERR, "Передайте новый пароль через stdin.\n"); exit(1); }
$config = System::getConfig();
$config->adminPassword = password_hash($password, PASSWORD_DEFAULT);
$config->salt = bin2hex(random_bytes(32));
$config->ticketSalt = bin2hex(random_bytes(32));
exit(System::saveConfig($config) ? 0 : 1);
