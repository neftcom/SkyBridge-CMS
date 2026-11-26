<?php
require_once __DIR__.'/admin-credentials.php';
// The recovery credential is separate from TOTP/recovery codes and is tied
// to the current password hash. No plaintext recovery code is persisted.
function sps_admin_recovery_normalize($code): ?string {
    if (!is_string($code) || strlen($code)>100) return null;
    $code=strtolower(str_replace(['-',' '],'',trim($code)));
    return preg_match('/^[0-9a-f]{48}$/D',$code)?$code:null;
}
function sps_admin_recovery_digest(string $passwordHash,string $code): string {
    return hash_hmac('sha256',$code,$passwordHash);
}
function sps_admin_recovery_issue(object $config,$password,callable $save): string {
    if (!sps_admin_password_verify($password,(string)$config->adminPassword,(string)($config->salt ?? '')))
        throw new RuntimeException('Текущий пароль не подтвержден.');
    $code=bin2hex(random_bytes(24));
    $next=clone $config;
    $next->adminRecoveryHash=sps_admin_recovery_digest((string)$config->adminPassword,$code);
    if (!$save($next,sps_admin_credential_revision($config))) throw new RuntimeException('Настройки изменились. Повторите операцию.');
    return strtoupper(implode('-',str_split($code,8)));
}
function sps_admin_recovery_reset(object $config,$code,$password,$confirmation,callable $save): bool {
    $raw=sps_admin_recovery_normalize($code);
    $stored=$config->adminRecoveryHash ?? '';
    if ($raw===null || !is_string($stored) || !preg_match('/^[a-f0-9]{64}$/D',$stored)
        || empty($config->adminPassword) || !hash_equals($stored,sps_admin_recovery_digest((string)$config->adminPassword,$raw))) return false;
    if (!sps_admin_password_valid($password) || !is_string($confirmation) || $password!==$confirmation) return false;
    $next=clone $config;
    $next->adminPassword=password_hash($password,PASSWORD_DEFAULT);
    $next->adminRecoveryHash='';
    // System::saveConfig uses optimistic comparison and the config write lock.
    // Both fields must change in the same transaction; concurrent reuse fails.
    return $save($next,sps_admin_credential_revision($config));
}
