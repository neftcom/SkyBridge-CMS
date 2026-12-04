<?php
// Address change uses the same confirmation store as registration and reset.
// Its stronger current-password and protected-owner checks remain here.
require_once __DIR__.'/account-lifecycle.php';
function cms_account_email_change_pending(PDO $db,int $id,bool $owner,string $origin,int $now): ?string {
    $row=cms_account_self_row($db,$id,$owner);$origin=cms_account_challenge_origin($origin);
    $proof=cms_account_challenge_active($db,'email-change',$id,$now);
    if (!$proof||$proof['origin']!==$origin||!cms_account_challenge_bound($proof,$row,$owner)) return null;
    return $proof['email'];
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
    [$email,$token]=cms_transaction($db,static function(PDO $db) use($id,$owner,$post,$origin,$now) {
        cms_account_challenge_expire_inside($db,$now);
        [$row,$email]=cms_account_email_change_input($db,$id,$owner,$post);
        $token=cms_account_challenge_issue_inside($db,'email-change',$email,$origin,$now,$row,$owner);
        if ($token===null) throw new DomainException(cms_t('account_email_code_active'));
        return [$email,$token];
    });
    if (!cms_account_challenge_deliver($db,$email,cms_t('account_change_email'),cms_t('account_code_mail')."\n".$origin,$token,$mail))
        throw new DomainException(cms_t('account_email_delivery_failed'));
}
function cms_account_email_change_finish(PDO $db,int $id,bool $owner,array $post,string $origin,int $now,?callable $mail=null,?callable $authorize=null): void {
    $origin=cms_account_challenge_origin($origin);
    $oldEmail=cms_transaction($db,static function(PDO $db) use($id,$owner,$post,$origin,$now,$authorize) {
        cms_account_challenge_expire_inside($db,$now);
        if ($authorize!==null) $authorize();
        [$row,$email]=cms_account_email_change_input($db,$id,$owner,$post);
        $proof=cms_account_challenge_lookup_inside($db,'email-change',$email,$origin,$post['code']??null,$now);
        if (!$proof||!cms_account_challenge_bound($proof,$row,$owner)) throw new DomainException(cms_t('account_code_invalid'));
        // Rehash the verified, unchanged password to invalidate all old
        // administrator sessions, which bind the stored credential hash.
        $next=cms_account_password($post['current_password']);
        if (cms_query($db,'UPDATE core_accounts SET email=?,email_checked=1,password_hash=?,revision=revision+1 WHERE id=? AND revision=?',
            [$email,$next,$id,(int)$row['revision']])->rowCount()!==1) throw new DomainException(cms_t('settings_conflict'));
        cms_account_revoke_security_inside($db,$id,[$row['email'],$email]);
        if ($owner) cms_query($db,"UPDATE core_site_owner SET recovery_hash='' WHERE account_id=?",[$id]);
        return $row['email'];
    });
    try {if (!($mail??'addmail')($oldEmail,cms_t('account_change_email'),cms_t('account_email_changed')."\n".$origin))
        error_log('CMS: previous email notification unavailable');}
    catch(Throwable $e) {error_log('CMS: previous email notification unavailable');}
}
