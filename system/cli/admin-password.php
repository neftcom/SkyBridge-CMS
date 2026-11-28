<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('DR', dirname(__DIR__, 2));
require_once DR.'/system/storage/paths.php';
sps_storage_assert_layout();
define('JSON_FLAGS', JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
require DR.'/system/function.dat';
require DR.'/system/admin-credentials.php';
require DR.'/system/classes/System.dat';
$password = rtrim((string)fgets(STDIN), "\r\n");
if (!sps_admin_password_valid($password)) { fwrite(STDERR, "Передайте пароль длиной 12–4096 байт без нулевых символов через stdin.\n"); exit(1); }
$config = System::getConfig();
$credentialRevision = sps_admin_credential_revision($config);
$config->adminPassword = cms_account_password($password);
$config->adminRecoveryHash = '';
$config->salt = bin2hex(random_bytes(32));
$config->ticketSalt = bin2hex(random_bytes(32));
exit(System::saveConfig($config,$credentialRevision) ? 0 : 1);
