<?php
require_once __DIR__.'/owner.php';
require_once __DIR__.'/security.php';

function sps_user_session_key($token): ?string {
    return is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)?hash('sha256',$token):null;
}
function cms_account_session_lookup(PDO $db,$token,string $origin,int $now,bool $profile=false): ?array {
    $key=sps_user_session_key($token);
    if ($key===null||!str_starts_with($origin,'https://')||cms_security_origin($origin)!==$origin||
        !cms_login_public_accounts((object)cms_site_settings_read($db))) return null;
    $projection=$profile?'a.*':'a.id';
    $row=cms_query($db,'SELECT '.$projection.' FROM core_user_sessions s JOIN core_accounts a ON a.id=s.account_id
        WHERE s.token_hash=? AND s.origin=? AND s.expires_at>? AND a.email_checked=1 AND a.banned_until<=?
        AND NOT EXISTS(SELECT 1 FROM core_site_owner o WHERE o.account_id=a.id)',[$key,$origin,$now,$now])->fetch();
    return $row?:null;
}
function cms_account_session_actor(PDO $db): ?int {
    $origin=$GLOBALS['cms_host']['origin']??null;
    if (!is_string($origin)) return null;
    $row=cms_account_session_lookup($db,$_COOKIE['__Host-cms_user']??null,$origin,time());
    return $row===null?null:(int)$row['id'];
}
