<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/owner.php';
require_once __DIR__.'/hosts.php';
require_once __DIR__.'/locale.php';
require_once __DIR__.'/account-notice.php';
require_once __DIR__.'/runtime-utilities.php';

require_once __DIR__.'/account-challenges.php';

// No unverified user row is created. Only possession of the email token
// permits choosing credentials. Reset tokens bind the current account revision.
function cms_account_challenge_issue(PDO $db,string $purpose,$email,string $origin,int $now): ?string {
    if (!in_array($purpose,['register','reset'],true)) return null;
    $email=cms_account_email($email);$origin=cms_account_challenge_origin($origin);
    return cms_transaction($db,static function(PDO $db) use($purpose,$email,$origin,$now) {
        cms_account_challenge_expire_inside($db,$now);
        if (!cms_owner_row($db)||!cms_account_challenge_allowed($purpose,(object)cms_site_config($db))) return null;
        $account=cms_query($db,'SELECT id,revision,password_hash,email_checked,banned_until FROM core_accounts WHERE email=?',[$email])->fetch();
        if ($purpose==='register'&&$account) return null;
        if ($purpose==='reset'&&(!$account||cms_access_owner($db,(int)$account['id'])||(int)$account['banned_until']>$now)) return null;
        return cms_account_challenge_issue_inside($db,$purpose,$email,$origin,$now,$account?:null);
    });
}
function cms_account_challenge_send(string $purpose,$email,string $origin): void {
    // All outcomes have the same public response; delivery failures are logged without addresses or tokens.
    try {
        $email=cms_account_email($email);
        $db=cms_db();
        $token=cms_account_challenge_issue($db,$purpose,$email,$origin,time());
        if ($token===null) return;
        cms_account_challenge_deliver($db,$email,cms_t($purpose==='register'?'account_register':'account_reset'),
            cms_t('j0046')."\n".$origin,$token);
    } catch(InvalidArgumentException $e) {} catch(Throwable $e) {error_log('CMS: account challenge unavailable');}
}
function cms_account_challenge_finish(PDO $db,string $purpose,$email,string $origin,$token,$login,$password,$confirm,int $now): bool {
    try {
        if (!in_array($purpose,['register','reset'],true)) return false;
        $email=cms_account_email($email);$origin=cms_account_challenge_origin($origin);
        if (cms_account_challenge_token($token)===null||!is_string($password)||$password!==$confirm) return false;
        if ($purpose==='register') {
            $login=cms_account_login($login);
            if (strcasecmp($login,'owner')===0) return false;
        }
        return cms_transaction($db,static function(PDO $db) use($purpose,$email,$origin,$token,$login,$password,$now) {
            // Reserve the writer before policy, token and account checks; no concurrent replay.
            cms_account_challenge_expire_inside($db,$now);
            if (!cms_owner_row($db)||!cms_account_challenge_allowed($purpose,(object)cms_site_config($db))) return false;
            $row=cms_account_challenge_lookup_inside($db,$purpose,$email,$origin,$token,$now);
            if (!$row) return false;
            $hash=cms_account_new_password($db,$password);
            if ($purpose==='register') {
                cms_account_create_inside($db,$login,$email,$hash,true);
            } else {
                $id=(int)$row['account_id'];
                $account=cms_query($db,'SELECT id,revision,password_hash FROM core_accounts WHERE id=? AND email=?',[$id,$email])->fetch();
                if (!$account||!cms_account_challenge_bound($row,$account,false)) return false;
                $q=cms_query($db,'UPDATE core_accounts SET password_hash=?,email_checked=1,revision=revision+1
                    WHERE id=? AND email=? AND revision=? AND banned_until<=? AND id NOT IN (SELECT account_id FROM core_site_owner)',
                    [$hash,$id,$email,(int)$row['account_revision'],$now]);
                if ($q->rowCount()!==1) return false;
                cms_account_revoke_security_inside($db,$id,[$email]);
            }
            cms_account_challenge_revoke_inside($db,'email',$email);
            return true;
        });
    } catch(InvalidArgumentException|PDOException $e) {return false;}
}

// Personal account writes use the authenticated actor, never a posted account
// ID, login, email, password hash, role, group or verification flag.
require_once __DIR__.'/plain-text.php';
require_once __DIR__.'/account-appearance.php';
function cms_account_self_row(PDO $db,int $id,bool $owner): array {
    $row=cms_query($db,'SELECT a.id,a.login,a.email,a.password_hash,a.profile_json,a.revision,a.created_at
        FROM core_accounts a WHERE a.id=? AND a.email_checked=1 AND a.banned_until<=?
        AND (EXISTS(SELECT 1 FROM core_site_owner o WHERE o.account_id=a.id))=?',[$id,time(),$owner?1:0])->fetch();
    if (!$row) throw new CmsAccountPublicError('access_denied');
    return $row;
}
function cms_account_self_profile(array $row): array {
    $profile=json_decode($row['profile_json'],true,32,JSON_THROW_ON_ERROR);
    if (!is_array($profile)||!is_array($profile['data']??[])) throw new RuntimeException('Invalid profile.');
    return $profile;
}
function cms_account_profile_fields(): array {
    return ['first_name'=>['account_first_name',120],
        'last_name'=>['account_last_name',120],'city'=>['account_city',160],
        'organization'=>['account_organization',240],'website'=>['account_website',2048],
        'phone'=>['account_phone',64],'telegram'=>['account_telegram',256],'max_contact'=>['account_max',256]];
}
function cms_account_timezones(): array {
    $zones=DateTimeZone::listIdentifiers(DateTimeZone::ALL);if (!in_array('UTC',$zones,true)) $zones[]='UTC';
    sort($zones,SORT_STRING);return $zones;
}
function cms_account_timezone($value): string {
    if (!is_string($value)||!in_array($value,cms_account_timezones(),true)) throw new InvalidArgumentException('Invalid time zone.');
    return $value;
}
function cms_account_password_current(array $row,$current): void {
    $hash=$row['password_hash'];
    if (!is_string($current)||$current===''||strlen($current)>4096||str_contains($current,"\0")||
        !str_starts_with($hash,'sps-v2:')||!password_verify(hash('sha256',$current),substr($hash,7)))
        throw new CmsAccountPublicError('account_password_wrong');
}
function cms_account_self_revision(array $row,array $post): void {
    $revision=$post['revision']??null;
    if ((!is_string($revision)&&!is_int($revision))||(string)$revision!==(string)$row['revision'])
        throw new CmsAccountPublicError('settings_conflict');
}
function cms_account_self_model(PDO $db,int $id,bool $owner): array {
    $row=cms_account_self_row($db,$id,$owner);$profile=cms_account_self_profile($row);
    $fields=[];foreach(cms_account_profile_fields() as $key=>$spec)
        $fields[$key]=is_string($profile['data'][$key]??null)?$profile['data'][$key]:'';
    try {$zone=cms_account_timezone($profile['data']['timezone']??'UTC');}catch(InvalidArgumentException $e){$zone='UTC';}
    $created=(new DateTimeImmutable('@'.(int)$row['created_at']))->setTimezone(new DateTimeZone($zone));
    return ['login'=>$row['login'],'email'=>$row['email'],'revision'=>(int)$row['revision'],
        'fields'=>$fields,'gender'=>in_array($profile['data']['gender']??null,['male','female'],true)?$profile['data']['gender']:'','has_avatar'=>!empty($profile['data']['avatar_png']),'timezone'=>$zone,'created'=>$created->format('Y-m-d H:i T'),
        'birthday'=>is_string($profile['birthday']??null)?$profile['birthday']:'',
        'about'=>is_string($profile['about']??null)?$profile['about']:'',
        'language'=>cms_language_pick(cms_ui_languages(),$profile['data']['ui_language']??null)??'',
        'appearance'=>cms_account_appearance($profile['data']??[])];
}
function cms_account_self_language_cookie($value): void {
    if (!is_string($value)||!isset(cms_ui_languages()[$value])) return;
    // Failure of an optional display preference must not invalidate an
    // already authenticated session or a committed profile mutation.
    if (!headers_sent()) setcookie('cms_lang',$value,['expires'=>time()+31536000,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
}
function cms_account_self_write_inside(PDO $db,int $id,bool $owner,string $act,array $post): void {
    if (!$db->inTransaction()) throw new LogicException('Account transaction required.');
    $row=cms_account_self_row($db,$id,$owner);
    cms_account_self_revision($row,$post);
    if ($act==='account_password') {
        $password=$post['new_password']??null;
        cms_account_password_current($row,$post['current_password']??null);
        if (!is_string($password)||$password!==($post['confirm_password']??null))
            throw new CmsAccountPublicError('setup_password_match');
        try {$next=cms_account_new_password($db,$password,$owner);}
        catch(InvalidArgumentException $e) {
            throw $owner?new CmsAccountPublicError('account_password_rules',null,$e):
                new CmsAccountPublicError('password_policy_hint',cms_password_policy(cms_site_settings_read($db)),$e);
        }
        if (cms_query($db,'UPDATE core_accounts SET password_hash=?,revision=revision+1 WHERE id=? AND revision=?',
            [$next,$id,(int)$row['revision']])->rowCount()!==1) throw new CmsAccountPublicError('settings_conflict');
        cms_account_revoke_security_inside($db,$id,[$row['email']]);
        // Existing administrator sessions are bound to the old credential.
        // Old recovery codes must not survive the owner's password change.
        if ($owner) cms_query($db,"UPDATE core_site_owner SET recovery_hash='' WHERE account_id=?",[$id]);
        return;
    }
    $profile=cms_account_self_profile($row);
    if ($act==='account_profile') {
        try {$birthday=cms_account_birthday($post['birthday']??null);}
        catch(InvalidArgumentException $e) {throw new CmsAccountPublicError('account_birthday_invalid');}
        $profile['birthday']=$birthday;
        try {
            $profile['about']=cms_plain_text($post['about']??null,4096,true);
            $profile['data']??=[];
            unset($profile['data']['display_name']);
            if (array_key_exists('gender',$post)) {
                if (!in_array($post['gender'],['','male','female'],true)) throw new InvalidArgumentException('Invalid gender.');
                $profile['data']['gender']=$post['gender'];
            }
            foreach(cms_account_profile_fields() as $key=>[$label,$max]) if (array_key_exists($key,$post)) {
                $value=cms_plain_text($post[$key],$max,true);
                if (preg_match('/\R/u',$value)) throw new InvalidArgumentException('Invalid profile field.');
                if ($key==='website'&&$value!=='') {
                    $url=parse_url($value);
                    if (!filter_var($value,FILTER_VALIDATE_URL)||!is_array($url)||!in_array(strtolower($url['scheme']??''),['http','https'],true)||isset($url['user'])||isset($url['pass']))
                        throw new InvalidArgumentException('Invalid website.');
                }
                if ($key==='phone'&&$value!==''&&!preg_match('/^\+?[0-9][0-9 ().-]*$/D',$value))
                    throw new InvalidArgumentException('Invalid phone.');
                $profile['data'][$key]=$value;
            }
        } catch(InvalidArgumentException $e) {throw new CmsAccountPublicError('request_rejected');}
    } elseif ($act==='account_preferences') {
        $language=$post['ui_language']??null;
        if (!is_string($language)||!isset(cms_ui_languages()[$language])) throw new CmsAccountPublicError('request_rejected');
        $profile['data']??=[];
        $profile['data']['ui_language']=$language;
        $profile['data']=cms_account_appearance_write($profile['data'],$post);
        if (array_key_exists('timezone',$post)) {
            try {$profile['data']['timezone']=cms_account_timezone($post['timezone']);}
            catch(InvalidArgumentException $e) {throw new CmsAccountPublicError('request_rejected');}
        }
    } else throw new CmsAccountPublicError('access_denied');
    if (cms_query($db,'UPDATE core_accounts SET profile_json=?,revision=revision+1 WHERE id=? AND revision=?',
        [json_encode((object)$profile,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id,(int)$row['revision']])->rowCount()!==1)
        throw new CmsAccountPublicError('settings_conflict');
}
function cms_account_self_tab(array $query,bool $owner): string {
    $tab=$query['tab']??((isset($query['manage_type'])||isset($query['manage_block']))?'structures':(isset($query['p'])?'files':'profile'));
    return is_string($tab)&&in_array($tab,$owner?['profile','preferences','security','chat']:['profile','preferences','security','chat','structures','files','projects','native','module'],true)?$tab:'profile';
}

require_once __DIR__.'/account-links.php';
