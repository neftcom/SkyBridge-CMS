<?php
// PASSWORD_DEFAULT is currently bcrypt; never silently truncate a new password.
function sps_admin_password_valid($value): bool {
    return is_string($value) && $value!=='' && strlen($value)<=72 && !str_contains($value,"\0");
}
function sps_admin_password_verify($value,string $hash,string $salt=''): bool {
    if (!is_string($value) || $value==='' || strlen($value)>4096 || str_contains($value,"\0")) return false;
    if (preg_match('/^[a-f0-9]{32}$/D',$hash))
        return hash_equals($hash,cipherPass(cipherPass($value,$salt),$salt));
    if (str_starts_with($hash,'$2') && strlen($value)>72) return false;
    return password_verify($value,$hash);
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
