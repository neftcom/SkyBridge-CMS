<?php
// Ephemeral proof, never part of profile_json or the persistent backup.
// Same account, origin, revision and credential are required at both stages.
require_once __DIR__.'/account-lifecycle.php';
require_once dirname(__DIR__).'/private-storage.php';
require_once dirname(__DIR__).'/storage-atomic.php';
function cms_account_email_change_path(int $id): string {
    if ($id<1) throw new InvalidArgumentException('Invalid account.');
    return sps_private_mkdir(sps_data_path('temp/account-email-change')).'/'.$id.'.json';
}
function cms_account_email_change_pending(PDO $db,int $id,bool $owner,string $origin,int $now): ?string {
    $row=cms_account_self_row($db,$id,$owner);$origin=cms_account_challenge_origin($origin);
    $proof=sps_storage_json_read(cms_account_email_change_path($id),[]);
    if (($proof['account']??null)!==$id||($proof['owner']??null)!==$owner||
        ($proof['origin']??null)!==$origin||($proof['expires']??0)<=$now||
        ($proof['revision']??null)!==(int)$row['revision']||
        ($proof['credential']??null)!==hash('sha256',$row['password_hash'])) return null;
    try {return cms_account_email($proof['email']??null);}catch(InvalidArgumentException $e){return null;}
}
function cms_account_email_change_input(PDO $db,int $id,bool $owner,array $post): array {
    $row=cms_account_self_row($db,$id,$owner);
    cms_account_self_revision($row,$post);
    cms_account_password_current($row,$post['current_password']??null);
    try {$email=cms_account_email($post['new_email']??null);}
    catch(InvalidArgumentException $e) {throw new DomainException(cms_t('account_email_invalid'));}
    if ($email===$row['email']||cms_query($db,'SELECT 1 FROM core_accounts WHERE email=?',[$email])->fetchColumn()!==false)
        throw new DomainException(cms_t('account_email_invalid'));
    return [$row,$email];
}
function cms_account_email_change_request(PDO $db,int $id,bool $owner,array $post,string $origin,int $now,?callable $mail=null): void {
    $origin=cms_account_challenge_origin($origin);
    $path=cms_account_email_change_path($id);$lock=sps_storage_lock($path.'.lock',true);
    try {
        [$row,$email]=cms_account_email_change_input($db,$id,$owner,$post);
        $old=sps_storage_json_read($path,[]);
        // A live proof for this same revision is not replaced on repeat requests.
        if (($old['expires']??0)>$now&&($old['revision']??null)===(int)$row['revision']&&
            ($old['credential']??null)===hash('sha256',$row['password_hash'])&&
            ($old['origin']??null)===$origin&&($old['email']??null)===$email)
            throw new DomainException(cms_t('account_email_code_active'));
        $token=bin2hex(random_bytes(32));
        $proof=['account'=>$id,'owner'=>$owner,'origin'=>$origin,'email'=>$email,'revision'=>(int)$row['revision'],
            'credential'=>hash('sha256',$row['password_hash']),'token_hash'=>hash('sha256',$token),'expires'=>$now+1800];
        sps_storage_json_write($path,$proof);
        $sent=false;
        try {$sent=($mail??'addmail')($email,cms_t('account_change_email'),cms_t('account_code_mail')."\n".$origin."\n\n".$token);}
        catch(Throwable $e) {}
        if (!$sent) {
            if (is_file($path)) unlink($path);
            error_log('CMS: email change delivery unavailable');
            throw new DomainException(cms_t('account_email_delivery_failed'));
        }
    } finally {fclose($lock);}
}
function cms_account_email_change_finish(PDO $db,int $id,bool $owner,array $post,string $origin,int $now,?callable $mail=null,?callable $authorize=null): void {
    $origin=cms_account_challenge_origin($origin);
    $path=cms_account_email_change_path($id);$lock=sps_storage_lock($path.'.lock',true);
    try {
        $proof=sps_storage_json_read($path,[]);$token=$post['code']??null;
        $oldEmail=cms_transaction($db,static function(PDO $db) use($id,$owner,$post,$origin,$now,$proof,$token,$authorize) {
            if ($authorize!==null) $authorize();
            [$row,$email]=cms_account_email_change_input($db,$id,$owner,$post);
            if (($proof['account']??null)!==$id||($proof['owner']??null)!==$owner||($proof['origin']??null)!==$origin||
                ($proof['email']??null)!==$email||($proof['revision']??null)!==(int)$row['revision']||
                ($proof['credential']??null)!==hash('sha256',$row['password_hash'])||($proof['expires']??0)<=$now||
                !is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)||
                !is_string($proof['token_hash']??null)||!hash_equals($proof['token_hash'],hash('sha256',$token)))
                throw new DomainException(cms_t('account_code_invalid'));
            // Rehash the verified, unchanged password to invalidate all old
            // administrator sessions, which bind the stored credential hash.
            $next=cms_account_password($post['current_password']);
            if (cms_query($db,'UPDATE core_accounts SET email=?,email_checked=1,password_hash=?,revision=revision+1 WHERE id=? AND revision=?',
                [$email,$next,$id,(int)$row['revision']])->rowCount()!==1) throw new DomainException(cms_t('settings_conflict'));
            cms_query($db,'DELETE FROM core_user_sessions WHERE account_id=?',[$id]);
            cms_query($db,'DELETE FROM core_account_challenges WHERE account_id=? OR email IN (?,?)',[$id,$row['email'],$email]);
            if ($owner) cms_query($db,"UPDATE core_site_owner SET recovery_hash='' WHERE account_id=?",[$id]);
            return $row['email'];
        });
        // Even if cleanup is interrupted, the new revision and credential
        // make this proof unusable. Never report a committed change as failed.
        if (is_file($path)&&!@unlink($path)) error_log('CMS: stale email proof cleanup pending');
    } finally {fclose($lock);}
    try {if (!($mail??'addmail')($oldEmail,cms_t('account_change_email'),cms_t('account_email_changed')."\n".$origin))
        error_log('CMS: previous email notification unavailable');}
    catch(Throwable $e) {error_log('CMS: previous email notification unavailable');}
}
