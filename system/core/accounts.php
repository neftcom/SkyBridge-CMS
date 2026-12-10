<?php
require_once __DIR__.'/access.php';
require_once __DIR__.'/account-challenges.php';
require_once __DIR__.'/password-policy.php';
require_once __DIR__.'/login-policy.php';
function cms_account_login($login): string {
    if (!is_string($login) || strlen($login)>35 || !preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$login))
        throw new InvalidArgumentException('Invalid login.');
    return $login;
}
// Trusted exact-login lookup. No public account directory is exposed.
function cms_account_id_by_login(PDO $db,string $login,bool $public=false): ?int {
    $sql='SELECT a.id FROM core_accounts a WHERE a.login=?';$args=[cms_account_login($login)];
    if ($public) {$sql.=' AND '.cms_access_public_actor_predicate('?');$args[]=time();}
    $id=cms_query($db,$sql,$args)->fetchColumn();
    return $id===false?null:(int)$id;
}
function cms_account_email($email): string {
    if (!is_string($email) || strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL))
        throw new InvalidArgumentException('Invalid email.');
    return strtolower($email);
}
// Both the administrator's account editor and the personal profile use this
// validation. A birthday is private profile data, not a credential.
function cms_account_birthday($value): string {
    if (!is_string($value)||($value!==''&&(!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$parts)
        ||!checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])||$value>gmdate('Y-m-d'))))
        throw new InvalidArgumentException('Invalid birthday.');
    return $value;
}
function cms_account_password_algo(): string {return in_array('argon2id',password_algos(),true)?PASSWORD_ARGON2ID:PASSWORD_DEFAULT;}
function cms_account_password(string $password): string {
    if (strlen($password)<12 || strlen($password)>4096 || str_contains($password,"\0"))
        throw new InvalidArgumentException('Password must contain 12–4096 bytes.');
    return 'sps-v2:'.password_hash(hash('sha256',$password),cms_account_password_algo());
}
// Validate against live site settings only at a new-password write.
function cms_account_new_password(PDO $db,string $password,bool $owner=false): string {
    if (!$db->inTransaction()) throw new LogicException('Account transaction required.');
    if (!$owner) {
        require_once __DIR__.'/owner.php';
        $policy=cms_password_policy(cms_site_settings_read($db));
        try {cms_password_policy_validate($password,$policy);}
        catch(InvalidArgumentException $e) {
            require_once __DIR__.'/locale.php';
            throw new InvalidArgumentException(cms_password_policy_hint($policy),0,$e);
        }
    }
    return cms_account_password($password);
}
function cms_account_get($login): ?object {
    try {$login=cms_account_login($login);} catch (InvalidArgumentException $e) {return null;}
    if (!cms_db_exists()) return null;
    $row=cms_query(cms_db(),'SELECT * FROM core_accounts WHERE login=?',[$login])->fetch();
    return $row?cms_account_record($row):null;
}
function cms_account_record(array $row): object {
    $profile=json_decode($row['profile_json'],true,32,JSON_THROW_ON_ERROR);
    if (!is_array($profile)) throw new RuntimeException('Invalid account profile.');
    return (object)array_replace(['preferences'=>1,'data'=>[],'numPost'=>0],$profile,[
        'id'=>(int)$row['id'],'login'=>$row['login'],'email'=>$row['email'],'password'=>$row['password_hash'],
        'emailChecked'=>(int)$row['email_checked'],'timeBan'=>(int)$row['banned_until'],
        'timeRegistration'=>(int)$row['created_at'],'revision'=>(int)$row['revision'],'authorized'=>false
    ]);
}
function cms_account_profile(object $record): string {
    $out=[];
    foreach (['birthday','about','ip','ua','numPost','causeBan','timeActive','preferences','salt','emailChecksum','newPasswordChecksum','data'] as $name)
        if (isset($record->$name)) $out[$name]=$record->$name;
    return json_encode((object)$out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}
function cms_account_create(string $login,string $email,string $password,bool $verified=false): int {
    $login=cms_account_login($login);$email=cms_account_email($email);
    return cms_transaction(cms_db(),static fn(PDO $db)=>cms_account_create_inside($db,$login,$email,cms_account_new_password($db,$password),$verified));
}
function cms_account_create_inside(PDO $db,string $login,string $email,string $hash,bool $verified): int {
    if (!$db->inTransaction()) throw new LogicException('Account transaction required.');
    $login=cms_account_login($login);$email=cms_account_email($email);
    if (strcasecmp($login,'owner')===0||!str_starts_with($hash,'sps-v2:')||password_get_info(substr($hash,7))['algo']===null)
        throw new InvalidArgumentException('Invalid account credentials.');
    $id=cms_insert_id($db,'INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,?)',[$login,$email,$hash,$verified?1:0,time()]);
    cms_access_relation_replace_inside($db,'site.account.groups',[$id],['members']);
    return $id;
}
function cms_account_save(string $old,object $record): bool {
    return cms_transaction(cms_db(),static fn(PDO $db)=>cms_account_save_inside($db,$old,$record));
}
function cms_account_save_inside(PDO $db,string $old,object $record): bool {
    if (!$db->inTransaction()) throw new LogicException('Account transaction required.');
    if (!is_int($record->revision ?? null) || !is_int($record->id ?? null)) return false;
    $login=cms_account_login($record->login ?? null);$email=cms_account_email($record->email ?? null);
    if (strcasecmp($login,'owner')===0) return false;
    $hash=$record->password ?? '';
    if (!is_string($hash) || !str_starts_with($hash,'sps-v2:') || password_get_info(substr($hash,7))['algo']===null)
        throw new InvalidArgumentException('Invalid account credential.');
    $checked=!empty($record->emailChecked)?1:0;$ban=max(0,(int)($record->timeBan ?? 0));
    if (cms_access_owner($db,$record->id)) return false;
    $current=cms_query($db,'SELECT password_hash,email,email_checked,banned_until FROM core_accounts WHERE id=? AND login=? AND revision=?',[$record->id,$old,$record->revision])->fetch();
    if (!$current) return false;
    $changed=$current['password_hash']!==$hash || $current['email']!==$email || (int)$current['email_checked']!==$checked || (int)$current['banned_until']!==$ban;
    $q=cms_query($db,'UPDATE core_accounts SET login=?,email=?,password_hash=?,email_checked=?,banned_until=?,profile_json=?,revision=revision+1 WHERE id=? AND revision=?',
        [$login,$email,$hash,$checked,$ban,cms_account_profile($record),$record->id,$record->revision]);
    if ($q->rowCount()!==1) return false;
    if ($changed) {
        cms_account_revoke_security_inside($db,$record->id,[$current['email'],$email]);
    }
    return true;
}
function cms_account_authenticate(string $login,string $password): ?object {
    if ($password==='' || strlen($password)>4096 || str_contains($password,"\0")) return null;
    $identity=cms_login_identity($login);
    $record=$identity===null?null:cms_account_get($identity);
    // Spend comparable password-verification work for unknown/owner accounts.
    $eligible=$record&&!cms_access_owner(cms_db(),$record->id)&&str_starts_with($record->password,'sps-v2:');
    $dummy=cms_account_password_algo()==='argon2id'?'$argon2id$v=19$m=65536,t=4,p=1$WUZVM2YxUzZzekViOU80bQ$h+CfmrRYIyWFkcPIdCGEOrazbgA2jXaG1Qvz/INMnQo':'$2y$12$5rjklyGMaflo.W2g.BbWfufESuFMOjg58zRJ5KYfC3alWznmQPgHq';
    $valid=password_verify(hash('sha256',$password),$eligible?substr($record->password,7):$dummy);
    if (!$eligible||!$valid) return null;
    if (password_needs_rehash(substr($record->password,7),cms_account_password_algo())) {
        $record->password='sps-v2:'.password_hash(hash('sha256',$password),cms_account_password_algo());
        if (!cms_account_save($record->login,$record)) return null;
        $record=cms_account_get($record->login);
    }
    return $record;
}
function cms_account_list(): array {
    if (!cms_db_exists()) return [];
    return cms_db()->query('SELECT id,login,email,email_checked,banned_until,revision,created_at FROM core_accounts ORDER BY login')->fetchAll();
}
// Account removal is a single lifecycle transaction, including resource
// dependencies. A transport may require a confirmation, not a second writer.
function cms_account_delete_inside(PDO $db,int $id,string $login,int $revision,bool $confirmFiles): void {
    if (!$db->inTransaction()) throw new LogicException('Account transaction required.');
    require_once __DIR__.'/project-groups.php';
    require_once __DIR__.'/workspaces.php';
    $row=cms_query($db,'SELECT email FROM core_accounts WHERE id=? AND login=? AND revision=? AND id NOT IN (SELECT account_id FROM core_site_owner)',[$id,$login,$revision])->fetch();
    if (!$row) throw new DomainException('Account changed.');
    if (!cms_project_account_delete_inside($db,$id)) throw new DomainException('Resolve project ownership first.');
    cms_workspace_account_delete_inside($db,$id,$confirmFiles);
    cms_account_revoke_security_inside($db,$id,[$row['email']]);
    if (cms_query($db,'DELETE FROM core_accounts WHERE id=? AND revision=?',[$id,$revision])->rowCount()!==1)
        throw new DomainException('Account changed.');
}
function cms_account_delete(string $login,?int $revision=null,bool $confirmFiles=false): bool {
    if (!cms_db_exists()) return false;
    $login=cms_account_login($login);$db=cms_db();
    require_once dirname(__DIR__).'/content-backup.php';
    $row=cms_query($db,'SELECT id,revision FROM core_accounts WHERE login=? AND id NOT IN (SELECT account_id FROM core_site_owner)',[$login])->fetch();
    if (!$row||($revision!==null&&$revision!==(int)$row['revision'])) return false;
    $id=(int)$row['id'];$revision=(int)$row['revision'];$gate=sps_backup_lock(false);
    try {
        cms_transaction($db,static function(PDO $db) use($id,$login,$revision,$confirmFiles): void {cms_account_delete_inside($db,$id,$login,$revision,$confirmFiles);});
        return true;
    } finally {fclose($gate);}
}
// Credential changes invalidate both sessions and pending account challenges.
// A changed email invalidates challenges to both the old and new addresses.
function cms_account_revoke_security_inside(PDO $db,int $id,array $emails=[]): void {
    if (!$db->inTransaction()) throw new LogicException('Account transaction required.');
    cms_session_revoke($db,'account',[$id]);
    cms_account_challenge_revoke_inside($db,'account',$id);
    foreach(array_unique($emails) as $email) cms_account_challenge_revoke_inside($db,'email',cms_account_email($email));
}
