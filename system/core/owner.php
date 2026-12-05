<?php
require_once __DIR__.'/accounts.php';
require_once __DIR__.'/login-policy.php';
function cms_owner_row(?PDO $db=null): ?array {
    if ($db===null) {if (!cms_db_exists()) return null;$db=cms_db();}
    return $db->query('SELECT a.id,a.email,a.password_hash,a.email_checked,a.banned_until,a.revision,o.recovery_hash,o.factor_marker FROM core_site_owner o JOIN core_accounts a ON a.id=o.account_id WHERE o.singleton=1')->fetch()?:null;
}
function cms_site_settings_read(?PDO $db=null): array {
    $values=sps_storage_json_read(sps_data_path('config/config.dat'),[],$db);
    // Credential columns have exactly one authoritative owner.
    foreach(['adminEmail','adminPassword','adminRecoveryHash'] as $k) if (array_key_exists($k,$values)) throw new RuntimeException('Invalid site settings.');
    return $values;
}
function cms_site_config(?PDO $db=null): array {
    $values=cms_site_settings_read($db);$owner=cms_owner_row($db);
    return $values+['adminEmail'=>$owner['email']??'','adminPassword'=>$owner['password_hash']??'','adminRecoveryHash'=>$owner['recovery_hash']??''];
}
function cms_owner_create_inside(PDO $db,string $email,string $password): void {
    if (!$db->inTransaction()||cms_owner_row($db)!==null) throw new DomainException('Site is already initialized.');
    cms_query($db,"INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES('owner',?,?,1,?)",[cms_account_email($email),cms_account_password($password),time()]);
    $id=(int)$db->lastInsertId();
    cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,?)',[$id]);
}
function cms_site_config_write_inside(PDO $db,array $next): void {
    if (!$db->inTransaction()) throw new LogicException('Settings transaction required.');
    $owner=cms_owner_row($db);
    if (!$owner) throw new DomainException('Initialize the site first.');
    $hash=$next['adminPassword']??null;$recovery=$next['adminRecoveryHash']??null;
    $email=cms_account_email($next['adminEmail']??null);
    if (!is_string($hash)||!str_starts_with($hash,'sps-v2:')||password_get_info(substr($hash,7))['algo']===null||
        !is_string($recovery)||($recovery!==''&&!preg_match('/^[a-f0-9]{64}$/D',$recovery))) throw new InvalidArgumentException('Invalid owner credentials.');
    if ($hash!==$owner['password_hash']||$email!==$owner['email']) {
        cms_query($db,'UPDATE core_accounts SET email=?,password_hash=?,revision=revision+1 WHERE id=?',[$email,$hash,(int)$owner['id']]);
        cms_account_revoke_security_inside($db,(int)$owner['id'],[$owner['email'],$email]);
    }
    if ($recovery!==$owner['recovery_hash']) cms_query($db,'UPDATE core_site_owner SET recovery_hash=? WHERE singleton=1',[$recovery]);
    unset($next['adminEmail'],$next['adminPassword'],$next['adminRecoveryHash']);
    $next=array_replace($next,cms_password_policy($next));
    if (!cms_login_public_accounts((object)$next)) cms_session_revoke($db,'all');
    foreach(['register','reset'] as $purpose)
        if (!cms_account_challenge_allowed($purpose,(object)$next))
            cms_account_challenge_revoke_inside($db,'purpose',$purpose);
    cms_store_write_inside($db,cms_store_address(sps_data_path('config/config.dat')),json_encode($next,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
}
