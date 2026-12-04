<?php
require_once __DIR__.'/core/accounts.php';
require_once __DIR__.'/core/hosts.php';
require_once __DIR__.'/core/login-policy.php';
require_once __DIR__.'/core/owner.php';
require_once __DIR__.'/core/security.php';
function sps_user_session_key($token): ?string {
    return is_string($token) && preg_match('/^[a-f0-9]{64}$/D',$token)?hash('sha256',$token):null;
}
function sps_user_session_issue(User $user): string {
    if (!cms_login_public_accounts() || !$user->authorized || !$user->emailChecked || $user->timeBan>time() || !is_int($user->id))
        throw new RuntimeException('Login unavailable.');
    $origin=cms_current_origin();$token=bin2hex(random_bytes(32));
    cms_transaction(cms_db(),static function(PDO $db) use ($user,$origin,$token) {
        if (!cms_login_public_accounts((object)cms_site_config($db))) throw new DomainException('Public accounts disabled.');
        cms_query($db,'DELETE FROM core_user_sessions WHERE expires_at<=?',[time()]);
        $q=cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at)
            SELECT ?,id,?,? FROM core_accounts WHERE id=? AND revision=? AND email_checked=1 AND banned_until<=? AND id NOT IN (SELECT account_id FROM core_site_owner)',
            [sps_user_session_key($token),$origin,time()+86400,$user->id,$user->revision,time()]);
        if ($q->rowCount()!==1) throw new RuntimeException('Account changed.');
    });
    return $token;
}
function sps_user_session_user($token): User {
    if (!cms_login_public_accounts()) return new User();
    $hash=sps_user_session_key($token);
    if (!$hash) return new User();
    try {
        if (!cms_db_exists()) return new User();
        $row=cms_query(cms_db(),'SELECT a.* FROM core_user_sessions s JOIN core_accounts a ON a.id=s.account_id
            WHERE s.token_hash=? AND s.origin=? AND s.expires_at>? AND a.email_checked=1 AND a.banned_until<=? AND a.id NOT IN (SELECT account_id FROM core_site_owner)',
            [$hash,cms_current_origin(),time(),time()])->fetch();
        if (!$row) return new User();
        $record=cms_account_record($row);
        return User::fromAuthenticatedRecord($record->login,$record);
    } catch (Throwable $e) {return new User();}
}
function sps_user_session_revoke($token): void {
    $hash=sps_user_session_key($token);
    if ($hash && cms_db_exists()) cms_query(cms_db(),'DELETE FROM core_user_sessions WHERE token_hash=? AND origin=?',[$hash,cms_current_origin()]);
}
function sps_user_login_with_password($login,$password): bool {
    if (!cms_login_public_accounts() || !HTTPS || !is_string($login) || !is_string($password) || strlen($password)>4096) return false;
    require_once __DIR__.'/login-limit.php';
    $dir=sps_data_path('temp/user-login');
    if (sps_login_window($dir,IP,time())>0) return false;
    $user=new User($login,$password);
    if (!$user->authorized || !$user->emailChecked || $user->timeBan>time()) return false;
    $token=sps_user_session_issue($user);
    sps_login_window($dir,IP,time(),true);
    sps_user_session_revoke($_COOKIE['__Host-cms_user'] ?? null);
    setcookie('__Host-cms_user',$token,['expires'=>time()+86400,'path'=>'/','domain'=>'','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    require_once __DIR__.'/core/account-lifecycle.php';
    cms_account_self_language_cookie($user->data['ui_language']??null);
    return true;
}
function cms_user_csrf(): string {
    $token=$_COOKIE['__Host-cms_user'] ?? null;
    if (!sps_user_session_key($token) || !($GLOBALS['User']->authorized ?? false)) return '';
    return cms_security_user_csrf($token,cms_current_origin());
}
function cms_user_require_post(): void {
    $token=$_COOKIE['__Host-cms_user']??null;
    if (!cms_security_user_post($_SERVER,HTTPS,cms_current_origin(),$token,$_POST['csrf']??null))
        throw new DomainException('Request denied.');
    $current=sps_user_session_user($token);
    if (!$current->authorized||!($GLOBALS['User']->authorized??false)||$current->id!==($GLOBALS['User']->id??null)) throw new DomainException('Request denied.');
}
