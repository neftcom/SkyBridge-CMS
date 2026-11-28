<?php
require_once __DIR__.'/access.php';
function cms_account_login($login): string {
    if (!is_string($login) || strlen($login)>35 || !preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$login))
        throw new InvalidArgumentException('Invalid login.');
    return $login;
}
function cms_account_email($email): string {
    if (!is_string($email) || strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL))
        throw new InvalidArgumentException('Invalid email.');
    return strtolower($email);
}
function cms_account_password(string $password): string {
    if (strlen($password)<12 || strlen($password)>4096 || str_contains($password,"\0"))
        throw new InvalidArgumentException('Password must contain 12–4096 bytes.');
    return 'sps-v2:'.password_hash(hash('sha256',$password),PASSWORD_DEFAULT);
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
    foreach (['about','ip','ua','numPost','causeBan','timeActive','preferences','salt','emailChecksum','newPasswordChecksum','data'] as $name)
        if (isset($record->$name)) $out[$name]=$record->$name;
    return json_encode((object)$out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}
function cms_account_create(string $login,string $email,string $password,bool $verified=false): int {
    $login=cms_account_login($login);$email=cms_account_email($email);
    $hash=cms_account_password($password);
    $db=cms_db();
    if (strcasecmp($login,'owner')===0) throw new InvalidArgumentException('Reserved owner login.');
    return cms_transaction($db,static function(PDO $db) use($login,$email,$hash,$verified) {
        cms_query($db,'INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,?)',[$login,$email,$hash,$verified?1:0,time()]);
        $id=(int)$db->lastInsertId();
        cms_query($db,"INSERT INTO core_account_groups(account_id,group_id) VALUES(?,'members')",[$id]);
        return $id;
    });
}
function cms_account_save(string $old,object $record): bool {
    if (!is_int($record->revision ?? null) || !is_int($record->id ?? null)) return false;
    $login=cms_account_login($record->login ?? null);$email=cms_account_email($record->email ?? null);
    if (strcasecmp($login,'owner')===0) return false;
    $hash=$record->password ?? '';
    if (!is_string($hash) || !str_starts_with($hash,'sps-v2:') || password_get_info(substr($hash,7))['algo']===null)
        throw new InvalidArgumentException('Invalid account credential.');
    $checked=!empty($record->emailChecked)?1:0;$ban=max(0,(int)($record->timeBan ?? 0));
    return cms_transaction(cms_db(),static function(PDO $db) use ($old,$record,$login,$email,$hash,$checked,$ban) {
        if (cms_access_owner($db,$record->id)) return false;
        $current=cms_query($db,'SELECT password_hash,email,email_checked,banned_until FROM core_accounts WHERE id=? AND login=? AND revision=?',[$record->id,$old,$record->revision])->fetch();
        if (!$current) return false;
        $changed=$current['password_hash']!==$hash || $current['email']!==$email || (int)$current['email_checked']!==$checked || (int)$current['banned_until']!==$ban;
        $q=cms_query($db,'UPDATE core_accounts SET login=?,email=?,password_hash=?,email_checked=?,banned_until=?,profile_json=?,revision=revision+1 WHERE id=? AND revision=?',
            [$login,$email,$hash,$checked,$ban,cms_account_profile($record),$record->id,$record->revision]);
        if ($q->rowCount()!==1) return false;
        if ($changed) cms_query($db,'DELETE FROM core_user_sessions WHERE account_id=?',[$record->id]);
        return true;
    });
}
function cms_account_authenticate(string $login,string $password): ?object {
    if ($password==='' || strlen($password)>4096 || str_contains($password,"\0")) return null;
    $record=cms_account_get($login);
    if (!$record || cms_access_owner(cms_db(),$record->id) || !str_starts_with($record->password,'sps-v2:') || !password_verify(hash('sha256',$password),substr($record->password,7))) return null;
    if (password_needs_rehash(substr($record->password,7),PASSWORD_DEFAULT)) {
        $record->password='sps-v2:'.password_hash(hash('sha256',$password),PASSWORD_DEFAULT);
        if (!cms_account_save($record->login,$record)) return null;
        $record=cms_account_get($record->login);
    }
    return $record;
}
function cms_account_list(): array {
    if (!cms_db_exists()) return [];
    return cms_db()->query('SELECT id,login,email,email_checked,banned_until,revision,created_at FROM core_accounts ORDER BY login')->fetchAll();
}
function cms_account_delete(string $login): bool {
    if (!cms_db_exists()) return false;
    return cms_query(cms_db(),'DELETE FROM core_accounts WHERE login=?',[cms_account_login($login)])->rowCount()===1;
}
