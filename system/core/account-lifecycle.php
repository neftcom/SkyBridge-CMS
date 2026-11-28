<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/owner.php';
require_once __DIR__.'/hosts.php';
require_once __DIR__.'/locale.php';
require_once __DIR__.'/runtime-utilities.php';

function cms_account_challenge_origin(string $origin): string {
    $origin=cms_origin_normalize($origin);
    if (!str_starts_with($origin,'https://')) throw new InvalidArgumentException('HTTPS required.');
    return $origin;
}
// No unverified user row is created. Only possession of the email token
// permits choosing credentials. Reset tokens bind the current account revision.
function cms_account_challenge_issue(PDO $db,string $purpose,$email,string $origin,int $now): ?string {
    $email=cms_account_email($email);$origin=cms_account_challenge_origin($origin);
    return cms_transaction($db,static function(PDO $db) use($purpose,$email,$origin,$now) {
        cms_query($db,'DELETE FROM core_account_challenges WHERE expires_at<=?',[$now]);
        if (!cms_owner_row($db)||!cms_account_challenge_allowed($purpose,(object)cms_site_config($db))) return null;
        $account=cms_query($db,'SELECT id,revision,email_checked,banned_until FROM core_accounts WHERE email=?',[$email])->fetch();
        if ($purpose==='register'&&$account) return null;
        if ($purpose==='reset'&&(!$account||cms_access_owner($db,(int)$account['id'])||(int)$account['banned_until']>$now)) return null;
        // A live code is not replaced until expiry; repeated requests cannot revoke it.
        if (cms_query($db,'SELECT 1 FROM core_account_challenges WHERE email=? AND purpose=?',[$email,$purpose])->fetchColumn()!==false) return null;
        $token=bin2hex(random_bytes(32));
        cms_query($db,'INSERT INTO core_account_challenges(email,purpose,origin,token_hash,account_id,account_revision,issued_at,expires_at) VALUES(?,?,?,?,?,?,?,?)',
            [$email,$purpose,$origin,hash('sha256',$token),$account?(int)$account['id']:null,$account?(int)$account['revision']:null,$now,$now+1800]);
        return $token;
    });
}
function cms_account_challenge_send(string $purpose,$email,string $origin): void {
    // All outcomes have the same public response; delivery failures are logged without addresses or tokens.
    try {
        $email=cms_account_email($email);
        $db=cms_db();
        $token=cms_account_challenge_issue($db,$purpose,$email,$origin,time());
        if ($token===null) return;
        $sent=false;
        try {$sent=@addmail($email,cms_t($purpose==='register'?'account_register':'account_reset'),
            cms_t('account_code_mail')."\n".$origin."\n\n".$token);}
        catch(Throwable $e) {}
        if (!$sent) {
            cms_query($db,'DELETE FROM core_account_challenges WHERE token_hash=?',[hash('sha256',$token)]);
            error_log('CMS: account email delivery unavailable');
        }
    } catch(InvalidArgumentException $e) {} catch(Throwable $e) {error_log('CMS: account challenge unavailable');}
}
function cms_account_challenge_finish(PDO $db,string $purpose,$email,string $origin,$token,$login,$password,$confirm,int $now): bool {
    try {
        $email=cms_account_email($email);$origin=cms_account_challenge_origin($origin);
        if (!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)||!is_string($password)||$password!==$confirm) return false;
        if ($purpose==='register') {
            $login=cms_account_login($login);
            if (strcasecmp($login,'owner')===0) return false;
        }
        return cms_transaction($db,static function(PDO $db) use($purpose,$email,$origin,$token,$login,$password,$now) {
            // Reserve the writer before policy, token and account checks; no concurrent replay.
            cms_query($db,'DELETE FROM core_account_challenges WHERE expires_at<=?',[$now]);
            if (!cms_owner_row($db)||!cms_account_challenge_allowed($purpose,(object)cms_site_config($db))) return false;
            $row=cms_query($db,'SELECT account_id,account_revision FROM core_account_challenges WHERE email=? AND purpose=? AND origin=? AND token_hash=? AND expires_at>?',
                [$email,$purpose,$origin,hash('sha256',$token),$now])->fetch();
            if (!$row) return false;
            $hash=cms_account_password($password);
            if ($purpose==='register') {
                cms_account_create_inside($db,$login,$email,$hash,true);
            } else {
                $id=(int)$row['account_id'];
                $q=cms_query($db,'UPDATE core_accounts SET password_hash=?,email_checked=1,revision=revision+1
                    WHERE id=? AND email=? AND revision=? AND banned_until<=? AND id NOT IN (SELECT account_id FROM core_site_owner)',
                    [$hash,$id,$email,(int)$row['account_revision'],$now]);
                if ($q->rowCount()!==1) return false;
                cms_query($db,'DELETE FROM core_user_sessions WHERE account_id=?',[$id]);
            }
            cms_query($db,'DELETE FROM core_account_challenges WHERE email=?',[$email]);
            return true;
        });
    } catch(InvalidArgumentException|PDOException $e) {return false;}
}
