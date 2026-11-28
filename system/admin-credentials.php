<?php
// PASSWORD_DEFAULT is currently bcrypt; never silently truncate a new password.
require_once __DIR__.'/core/accounts.php';
function sps_admin_password_valid($value): bool {
    return is_string($value)&&strlen($value)>=12&&strlen($value)<=4096&&!str_contains($value,"\0");
}
function sps_admin_password_verify($value,string $hash,string $salt=''): bool {
    return sps_admin_password_valid($value)&&str_starts_with($hash,'sps-v2:')&&password_verify(hash('sha256',$value),substr($hash,7));
}
// Only PHP's loopback development server may use plain HTTP for local tests.
function sps_admin_transport_allowed(bool $https,array $server,string $sapi=PHP_SAPI): bool {
    if ($https) return true;
    return $sapi==='cli-server' && in_array($server['REMOTE_ADDR'] ?? '',['127.0.0.1','::1'],true)
        && in_array($server['SERVER_NAME'] ?? '',['localhost','127.0.0.1','[::1]','::1'],true);
}

// Bind a credential mutation to all values used by the authenticated caller.
function sps_admin_credential_revision(object $config): string {
    return hash('sha256',json_encode([$config->adminPassword ?? '',$config->salt ?? '',
        $config->adminRecoveryHash ?? ''],JSON_THROW_ON_ERROR));
}
