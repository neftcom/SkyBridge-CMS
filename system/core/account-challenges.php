<?php
// Internal one-time confirmation store. Domain services authorize the live
// actor, purpose, credential and requested operation in the same transaction.
require_once __DIR__.'/db.php';
require_once __DIR__.'/hosts.php';
function cms_account_challenge_origin(string $origin): string {
    $origin=cms_origin_normalize($origin);
    if (!str_starts_with($origin,'https://')) throw new InvalidArgumentException('HTTPS required.');
    return $origin;
}
function cms_account_challenge_purpose(string $purpose): void {
    if (!in_array($purpose,['register','reset','email-change'],true)) throw new InvalidArgumentException('Invalid confirmation purpose.');
}
function cms_account_challenge_token($token): ?string {
    return is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)?hash('sha256',$token):null;
}
function cms_account_challenge_transaction(PDO $db): void {
    if (!$db->inTransaction()) throw new LogicException('Confirmation transaction required.');
}
function cms_account_challenge_expire_inside(PDO $db,int $now): void {
    cms_account_challenge_transaction($db);
    if ($now<0||$now>PHP_INT_MAX-1800) throw new InvalidArgumentException('Invalid confirmation clock.');
    // Reserve the writer before authorization and token checks.
    cms_query($db,'DELETE FROM core_account_challenges WHERE expires_at<=?',[$now]);
}
function cms_account_challenge_scope(string $purpose,string|int $scope): string {
    cms_account_challenge_purpose($purpose);
    if ($purpose==='email-change') {
        if (!is_int($scope)||$scope<1) throw new InvalidArgumentException('Invalid confirmation account.');
        return 'account_id';
    }
    if (!is_string($scope)||cms_account_email($scope)!==$scope) throw new InvalidArgumentException('Invalid confirmation email.');
    return 'email';
}
function cms_account_challenge_active(PDO $db,string $purpose,string|int $scope,int $now): ?array {
    $key=cms_account_challenge_scope($purpose,$scope);
    $row=cms_query($db,"SELECT * FROM core_account_challenges WHERE purpose=? AND $key=? AND issued_at<=? AND expires_at>?",[$purpose,$scope,$now,$now])->fetch();
    return $row?:null;
}
function cms_account_challenge_binding(array $account,bool $owner): array {
    if (!is_int($account['id']??null)||$account['id']<1||!is_int($account['revision']??null)||$account['revision']<1||
        !is_string($account['password_hash']??null)||$account['password_hash']==='') throw new InvalidArgumentException('Invalid confirmation account binding.');
    return ['account_id'=>$account['id'],'account_revision'=>$account['revision'],'owner_context'=>$owner?1:0,'credential_hash'=>hash('sha256',$account['password_hash'])];
}
function cms_account_challenge_bound(array $proof,array $account,bool $owner): bool {
    $binding=cms_account_challenge_binding($account,$owner);
    foreach($binding as $key=>$value) if (($proof[$key]??null)!==$value) return false;
    return true;
}
// Registration/reset keep a live token until expiration. Address changes
// keep a matching proof but may replace it when the verified request changes.
function cms_account_challenge_issue_inside(PDO $db,string $purpose,string $email,string $origin,int $now,?array $account=null,bool $owner=false): ?string {
    cms_account_challenge_transaction($db);cms_account_challenge_purpose($purpose);
    if ($now<0||$now>PHP_INT_MAX-1800||cms_account_email($email)!==$email||cms_account_challenge_origin($origin)!==$origin||
        ($purpose==='register')!==($account===null)||($purpose!=='email-change'&&$owner)) throw new InvalidArgumentException('Invalid confirmation request.');
    $binding=$account===null?['account_id'=>null,'account_revision'=>null,'owner_context'=>null,'credential_hash'=>null]:cms_account_challenge_binding($account,$owner);
    $scope=$purpose==='email-change'?$binding['account_id']:$email;
    $key=cms_account_challenge_scope($purpose,$scope);
    // Do not consider a proof issued in the future active for consumption,
    // but do not replace a still-unexpired public proof after clock rollback.
    $previous=cms_query($db,"SELECT * FROM core_account_challenges WHERE purpose=? AND $key=? AND expires_at>?",[$purpose,$scope,$now])->fetch();
    if ($previous&&($purpose!=='email-change'||($previous['email']===$email&&$previous['origin']===$origin&&cms_account_challenge_bound($previous,$account,$owner)))) return null;
    cms_query($db,"DELETE FROM core_account_challenges WHERE purpose=? AND $key=?",[$purpose,$scope]);
    $token=bin2hex(random_bytes(32));
    cms_query($db,'INSERT INTO core_account_challenges(email,purpose,origin,token_hash,account_id,account_revision,owner_context,credential_hash,issued_at,expires_at) VALUES(?,?,?,?,?,?,?,?,?,?)',
        [$email,$purpose,$origin,cms_account_challenge_token($token),...array_values($binding),$now,$now+1800]);
    return $token;
}
function cms_account_challenge_lookup_inside(PDO $db,string $purpose,string $email,string $origin,$token,int $now): ?array {
    cms_account_challenge_transaction($db);cms_account_challenge_purpose($purpose);
    $hash=cms_account_challenge_token($token);
    if ($hash===null) return null;
    $row=cms_query($db,'SELECT * FROM core_account_challenges WHERE purpose=? AND email=? AND origin=? AND token_hash=? AND issued_at<=? AND expires_at>?',
        [$purpose,$email,$origin,$hash,$now,$now])->fetch();
    return $row?:null;
}
function cms_account_challenge_revoke_inside(PDO $db,string $kind,string|int $value): void {
    cms_account_challenge_transaction($db);
    $key=match($kind) {
        'account'=>is_int($value)&&$value>0?'account_id':null,
        'email'=>is_string($value)&&cms_account_email($value)===$value?'email':null,
        'origin'=>is_string($value)&&cms_account_challenge_origin($value)===$value?'origin':null,
        'purpose'=>in_array($value,['register','reset','email-change'],true)?'purpose':null,
        'token'=>is_string($value)&&preg_match('/^[a-f0-9]{64}$/D',$value)?'token_hash':null,
        default=>null
    };
    if ($key===null) throw new InvalidArgumentException('Invalid confirmation revocation.');
    cms_query($db,"DELETE FROM core_account_challenges WHERE $key=?",[$value]);
}
// Mail is outside the writer transaction. Failed delivery revokes only its
// own hash; a later independently issued confirmation must not be erased.
function cms_account_challenge_deliver(PDO $db,string $email,string $subject,string $body,string $token,?callable $mail=null): bool {
    if ($db->inTransaction()) throw new LogicException('Confirmation delivery requires committed proof.');
    $hash=cms_account_challenge_token($token);
    if ($hash===null) throw new InvalidArgumentException('Invalid confirmation token.');
    try {if (($mail??'addmail')($email,$subject,$body."\n\n".$token)) return true;}
    catch(Throwable $e) {}
    cms_transaction($db,static fn(PDO $db)=>cms_account_challenge_revoke_inside($db,'token',$hash));
    error_log('CMS: account confirmation delivery unavailable');
    return false;
}
