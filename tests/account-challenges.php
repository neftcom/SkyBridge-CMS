<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);$bridge=($argv[1]??'')==='--bridge';
define('DR',sys_get_temp_dir().'/cms-account-proofs-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function() {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e)
        $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir(DR);
});
require $source.'/system/core/account-email-change.php';
if ($bridge) {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql) $db->exec($sql);}
// All mail is injected. Never send live mail from the test.
ini_set('error_log',DR.'/fixture.log');
$n=0;
function ap_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function ap_reject(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException|PDOException $e){ap_check(true,'rejected');return;}throw new LogicException('Unauthorized confirmation accepted.');}
function ap_row(PDO $db,int $id): array {return cms_query($db,'SELECT * FROM core_accounts WHERE id=?',[$id])->fetch();}
function ap_count(PDO $db,string $where='1=1',array $args=[]): int {return (int)cms_query($db,'SELECT count(*) FROM core_account_challenges WHERE '.$where,$args)->fetchColumn();}
function ap_verify(array $row,string $password): bool {return password_verify(hash('sha256',$password),substr($row['password_hash'],7));}
$now=time();$origin='https://example.test';$pw='fixture-password-123';$nextPw='fixture-password-456';
cms_access_initialize($db);
cms_transaction($db,static function(PDO $db)use($pw) {
    cms_owner_create_inside($db,'owner@example.test',$pw);
    cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('core','config.dat','json',?,1)",['{"registration":1,"userNewPassword":1,"publicAccounts":1}']);
});
$owner=(int)cms_owner_row($db)['id'];
$email='one@example.test';$token=cms_account_challenge_issue($db,'register',$email,$origin,$now);
ap_check(cms_account_challenge_token($token)!==null&&ap_count($db)===1,'registration proof only');
$proof=cms_account_challenge_active($db,'register',$email,$now);
ap_check($proof['token_hash']===hash('sha256',$token)&&$proof['credential_hash']===null&&$proof['account_id']===null,'only hash, no premature account');
ap_check(cms_account_challenge_issue($db,'register',$email,'https://alias.test',$now)===null,'live registration not replaced');
ap_check(cms_account_challenge_issue($db,'register','owner@example.test',$origin,$now)===null,'owner not registered again');
ap_check(!cms_account_challenge_finish($db,'reset',$email,$origin,$token,null,$pw,$pw,$now),'purpose separation');
ap_check(!cms_account_challenge_finish($db,'register',$email,'https://alias.test',$token,'one',$pw,$pw,$now),'origin separation');
ap_check(!cms_account_challenge_finish($db,'register',$email,$origin,$token,'owner',$pw,$pw,$now),'protected login');
ap_check(cms_account_challenge_finish($db,'register',$email,$origin,$token,'one',$pw,$pw,$now),'registration completed');
ap_check(!cms_account_challenge_finish($db,'register',$email,$origin,$token,'two',$pw,$pw,$now),'registration replay refused');
$one=(int)cms_query($db,"SELECT id FROM core_accounts WHERE login='one'")->fetchColumn();
ap_check(ap_verify(ap_row($db,$one),$pw)&&ap_count($db)===0,'registration consumed');
$two=cms_transaction($db,static fn(PDO $db)=>cms_account_create_inside($db,'two','two@example.test',cms_account_password($pw),true));
ap_check(cms_account_challenge_issue($db,'reset','owner@example.test',$origin,$now)===null,'protected owner reset forbidden');
$reset=cms_account_challenge_issue($db,'reset',$email,$origin,$now);
$proof=cms_account_challenge_active($db,'reset',$email,$now);
ap_check($proof['account_id']===$one&&$proof['owner_context']===0&&$proof['credential_hash']===hash('sha256',ap_row($db,$one)['password_hash']),'reset credential binding');
ap_check(!cms_account_challenge_finish($db,'reset',$email,$origin,str_repeat('0',64),null,$nextPw,$nextPw,$now),'wrong reset token');
cms_query($db,'INSERT INTO core_user_sessions VALUES(?,?,?,?)',[str_repeat('a',64),$one,$origin,$now+3600]);
ap_check(cms_account_challenge_finish($db,'reset',$email,$origin,$reset,null,$nextPw,$nextPw,$now),'reset completed');
ap_check(ap_verify(ap_row($db,$one),$nextPw)&&ap_count($db)===0&&(int)$db->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===0,'reset revokes proofs and sessions');
ap_check(!cms_account_challenge_finish($db,'reset',$email,$origin,$reset,null,$pw,$pw,$now),'reset replay refused');
$sent=[];$mail=static function(string $to,string $subject,string $body)use(&$sent,$db): bool {
    ap_check(!$db->inTransaction(),'mail outside write transaction');$sent[]=['to'=>$to,'body'=>$body];return true;
};
$code=static fn(array $m)=>trim(substr($m['body'],strrpos($m['body'],"\n")));
$post=static fn(int $id,string $password,string $target)=>['revision'=>ap_row($db,$id)['revision'],'current_password'=>$password,'new_email'=>$target];
$target='shared-target@example.test';$onePost=$post($one,$nextPw,$target);$twoPost=$post($two,$pw,$target);
ap_reject(fn()=>cms_account_email_change_request($db,$one,false,array_replace($onePost,['new_email'=>'owner@example.test']),$origin,$now,$mail));
ap_reject(fn()=>cms_account_email_change_request($db,$one,false,array_replace($onePost,['current_password'=>'wrong']),$origin,$now,$mail));
ap_reject(fn()=>cms_account_email_change_request($db,$one,false,$onePost,$origin,$now,static fn()=>false));
ap_check(ap_count($db)===0,'failed delivery revokes only proof');
cms_account_email_change_request($db,$one,false,$onePost,$origin,$now,$mail);$oneCode=$code(end($sent));
ap_check(cms_account_email_change_pending($db,$one,false,$origin,$now)===$target&&ap_row($db,$one)['email']===$email,'pending change not yet applied');
ap_reject(fn()=>cms_account_email_change_request($db,$one,false,$onePost,$origin,$now,$mail));
cms_account_email_change_request($db,$two,false,$twoPost,$origin,$now,$mail);$twoCode=$code(end($sent));
ap_check(ap_count($db,"purpose='email-change'")===2&&$oneCode!==$twoCode,'independent accounts may request same unclaimed address');
ap_reject(fn()=>cms_account_email_change_finish($db,$two,false,$twoPost+['code'=>$oneCode],$origin,$now,$mail));
ap_reject(fn()=>cms_account_email_change_finish($db,$one,false,$onePost+['code'=>$oneCode],'https://alias.test',$now,$mail));
ap_reject(fn()=>cms_account_email_change_finish($db,$one,false,$onePost+['code'=>$oneCode],$origin,$now+1800,$mail));
ap_check(ap_count($db)===2,'rejected transaction leaves original proofs');
ap_check(!cms_account_challenge_finish($db,'register',$target,$origin,$oneCode,'third',$pw,$pw,$now),'email change cannot register');
ap_reject(fn()=>cms_account_email_change_finish($db,$one,false,$onePost+['code'=>$oneCode],$origin,$now,$mail,static fn()=>throw new DomainException('fixture denied')));
ap_check(ap_count($db)===2&&ap_row($db,$one)['email']===$email,'reauthorization failure rolls back');
cms_query($db,'INSERT INTO core_user_sessions VALUES(?,?,?,?)',[str_repeat('b',64),$one,$origin,$now+3600]);
$before=ap_row($db,$one);cms_account_email_change_finish($db,$one,false,$onePost+['code'=>$oneCode],$origin,$now,$mail);
$after=ap_row($db,$one);
ap_check($after['email']===$target&&$after['id']===$one&&$after['revision']===$before['revision']+1&&$after['password_hash']!==$before['password_hash']&&ap_verify($after,$nextPw),'address change rotates credential');
ap_check(end($sent)['to']===$email&&ap_count($db)===0&&(int)$db->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===0,'old address notice, sessions and competing proofs revoked');
ap_reject(fn()=>cms_account_email_change_finish($db,$two,false,$twoPost+['code'=>$twoCode],$origin,$now,$mail));
ap_reject(fn()=>cms_account_email_change_finish($db,$one,false,$onePost+['code'=>$oneCode],$origin,$now,$mail));
// A failed mail callback may overlap a replacement request. Exact token
// cleanup never deletes the replacement.
$first=$post($two,$pw,'first@example.test');$second=$post($two,$pw,'second@example.test');$lost=null;
ap_reject(fn()=>cms_account_email_change_request($db,$two,false,$first,$origin,$now,static function($to,$subject,$body)use($db,$two,$second,$origin,$now,$mail,$code,&$lost) {
    $lost=$code(['body'=>$body]);cms_account_email_change_request($db,$two,false,$second,$origin,$now,$mail);return false;
}));
$secondCode=$code(end($sent));
ap_check(cms_account_email_change_pending($db,$two,false,$origin,$now)==='second@example.test'&&ap_count($db)===1,'concurrent replacement retained');
ap_reject(fn()=>cms_account_email_change_finish($db,$two,false,$first+['code'=>$lost],$origin,$now,$mail));
// A direct credential change invalidates both kinds of proof.
$reset=cms_account_challenge_issue($db,'reset','two@example.test',$origin,$now);
ap_check(ap_count($db)===2,'independent reset and email-change scopes');
cms_transaction($db,static fn(PDO $db)=>cms_account_self_write_inside($db,$two,false,'account_password',['revision'=>ap_row($db,$two)['revision'],'current_password'=>$pw,'new_password'=>$nextPw,'confirm_password'=>$nextPw]));
ap_check(ap_count($db)===0&&cms_account_email_change_pending($db,$two,false,$origin,$now)===null,'password change invalidates both');
ap_check(!cms_account_challenge_finish($db,'reset','two@example.test',$origin,$reset,null,$pw,$pw,$now),'revoked reset refused');
$ownerPost=$post($owner,$pw,'owner-new@example.test');
ap_reject(fn()=>cms_account_email_change_request($db,$owner,false,$ownerPost,$origin,$now,$mail));
cms_account_email_change_request($db,$owner,true,$ownerPost,$origin,$now,$mail);$ownerCode=$code(end($sent));
cms_query($db,'UPDATE core_site_owner SET recovery_hash=? WHERE account_id=?',[str_repeat('f',64),$owner]);
cms_account_email_change_finish($db,$owner,true,$ownerPost+['code'=>$ownerCode],$origin,$now,$mail);
ap_check(cms_owner_row($db)['email']==='owner-new@example.test'&&cms_owner_row($db)['recovery_hash']===''&&ap_count($db)===0,'owner protected address change clears recovery');
// Revocation by origin/purpose/account is shared, and read/expiry checks
// never substitute another purpose or actor.
$register=cms_account_challenge_issue($db,'register','other@example.test',$origin,$now);
$reset=cms_account_challenge_issue($db,'reset',$target,'https://alias.test',$now);
$twoPost=$post($two,$nextPw,'two-new@example.test');cms_account_email_change_request($db,$two,false,$twoPost,$origin,$now,$mail);
cms_transaction($db,static fn(PDO $db)=>cms_account_challenge_revoke_inside($db,'origin',$origin));
ap_check(ap_count($db)===1&&cms_account_challenge_active($db,'reset',$target,$now)!==null,'origin revocation isolated');
cms_transaction($db,static function(PDO $db) {$cfg=cms_site_config($db);$cfg['userNewPassword']=0;cms_site_config_write_inside($db,$cfg);});
ap_check(ap_count($db)===0&&cms_account_challenge_issue($db,'reset',$target,$origin,$now)===null,'policy revocation');
$expired=cms_account_challenge_issue($db,'register','late@example.test',$origin,$now);
ap_check(cms_account_challenge_active($db,'register','late@example.test',$now+1800)===null,'exact expiry');
ap_check(!cms_account_challenge_finish($db,'register','late@example.test',$origin,$expired,'late',$pw,$pw,$now+1800)&&ap_count($db)===0,'expiry cleanup');
ap_check(!file_exists(DR.'/data/temp/account-email-change'),'no independent JSON proof directory');
ap_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n shared account confirmation and domain lifecycle checks.\n";
