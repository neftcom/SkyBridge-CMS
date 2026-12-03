<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-account-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
require $source.'/system/core/account-lifecycle.php';
function ac(bool $ok,string $label): void {if (!$ok) throw new LogicException($label);}
$db=cms_db();$now=time();$origin='https://example.test';
cms_transaction($db,static function(PDO $db) {
    cms_owner_create_inside($db,'owner@example.test','owner-test-password');
    $cfg=cms_site_config($db);$cfg['registration']=1;$cfg['userNewPassword']=1;
    cms_site_config_write_inside($db,$cfg);
});
$email='visitor@example.test';
$code=cms_account_challenge_issue($db,'register',$email,$origin,$now);
ac(is_string($code)&&strlen($code)===64,'registration token');
ac(cms_account_get('visitor')===null,'no pending account');
ac(cms_account_challenge_issue($db,'register',$email,$origin,$now)===null,'live code not replaced');
ac(cms_account_challenge_issue($db,'register','owner@example.test',$origin,$now)===null,'owner excluded');
ac(!cms_account_challenge_finish($db,'register',$email,'https://other.test',$code,'visitor','visitor-password','visitor-password',$now),'origin binding');
ac(!cms_account_challenge_finish($db,'register',$email,$origin,$code,'owner','visitor-password','visitor-password',$now),'reserved login');
ac(cms_account_challenge_finish($db,'register',$email,$origin,$code,'visitor','visitor-password','visitor-password',$now),'register');
ac(!cms_account_challenge_finish($db,'register',$email,$origin,$code,'other','visitor-password','visitor-password',$now),'replay rejected');
$a=cms_account_get('visitor');ac($a->emailChecked===1&&cms_account_authenticate('visitor','visitor-password')!==null,'verified account');
cms_query($db,'INSERT INTO core_user_sessions VALUES(?,?,?,?)',[str_repeat('a',64),$a->id,$origin,$now+1000]);
ac(cms_account_challenge_issue($db,'reset','owner@example.test',$origin,$now)===null,'owner reset excluded');
$reset=cms_account_challenge_issue($db,'reset',$email,$origin,$now);
ac(!cms_account_challenge_finish($db,'reset',$email,$origin,str_repeat('0',64),null,'new-visitor-password','new-visitor-password',$now),'wrong code');
ac(cms_account_challenge_finish($db,'reset',$email,$origin,$reset,null,'new-visitor-password','new-visitor-password',$now),'reset');
ac(cms_account_authenticate('visitor','visitor-password')===null&&cms_account_authenticate('visitor','new-visitor-password')!==null,'password rotated');
ac((int)$db->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===0,'sessions revoked');
ac(!cms_account_challenge_finish($db,'reset',$email,$origin,$reset,null,'other-password','other-password',$now),'reset replay');
// Direct self-service never permits arbitrary role/credential mutation.
$a=cms_account_get('visitor');$actor=$a->id;$revision=$a->revision;
$write=static fn($id,$owner,$act,$post)=>cms_transaction($db,static fn(PDO $db)=>cms_account_self_write_inside($db,$id,$owner,$act,$post));
$reject=static function(callable $fn): void {try {$fn();} catch(DomainException $e) {return;} throw new LogicException('Invalid profile action accepted');};
$write($actor,false,'account_profile',['revision'=>$revision,'birthday'=>'2000-02-29','about'=>'<private>','gender'=>'female','login'=>'forged','email'=>'forged@example.test']);
$profile=cms_account_self_model($db,$actor,false);
ac($profile['login']==='visitor'&&$profile['email']===$email&&$profile['about']==='<private>'&&$profile['birthday']==='2000-02-29'&&$profile['gender']==='female'&&!isset($profile['password_hash']),'private self projection');
$reject(fn()=> $write($actor,false,'account_profile',['revision'=>$profile['revision'],'birthday'=>'','about'=>'','gender'=>['male']]));
$reject(fn()=> $write($actor,false,'account_profile',['revision'=>$revision,'birthday'=>'','about'=>'stale']));
$reject(fn()=> $write($actor,false,'account_profile',['revision'=>$profile['revision'],'birthday'=>'2001-02-29','about'=>'invalid']));
$reject(fn()=> $write((int)cms_owner_row($db)['id'],false,'account_profile',['revision'=>1,'birthday'=>'','about'=>'forged']));
$write($actor,false,'account_preferences',['revision'=>$profile['revision'],'ui_language'=>'en']);
$profile=cms_account_self_model($db,$actor,false);
ac($profile['language']==='en'&&$profile['about']==='<private>','settings preserve profile');
cms_query($db,'INSERT INTO core_user_sessions VALUES(?,?,?,?)',[str_repeat('b',64),$actor,$origin,$now+1000]);
$resetBefore=cms_account_challenge_issue($db,'reset',$email,$origin,$now);
$reject(fn()=> $write($actor,false,'account_password',['revision'=>$profile['revision'],'current_password'=>'wrong-password','new_password'=>'self-new-password','confirm_password'=>'self-new-password']));
$reject(fn()=> $write($actor,false,'account_password',['revision'=>$profile['revision'],'current_password'=>'new-visitor-password','new_password'=>'self-new-password','confirm_password'=>'different']));
$write($actor,false,'account_password',['revision'=>$profile['revision'],'current_password'=>'new-visitor-password','new_password'=>'self-new-password','confirm_password'=>'self-new-password']);
ac(cms_account_authenticate('visitor','self-new-password')!==null&&cms_account_authenticate('visitor','new-visitor-password')===null,'direct password changed');
ac((int)$db->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===0,'direct change revokes sessions');
ac(!cms_account_challenge_finish($db,'reset',$email,$origin,$resetBefore,null,'invalid-reset-password','invalid-reset-password',$now),'direct change revokes recovery challenge');
$owner=cms_owner_row($db);$ownerId=(int)$owner['id'];
cms_query($db,"UPDATE core_site_owner SET recovery_hash=? WHERE account_id=?",[str_repeat('a',64),$ownerId]);
$write($ownerId,true,'account_profile',['revision'=>$owner['revision'],'birthday'=>'','about'=>'Owner profile']);
$ownerProfile=cms_account_self_model($db,$ownerId,true);
$write($ownerId,true,'account_password',['revision'=>$ownerProfile['revision'],'current_password'=>'owner-test-password','new_password'=>'owner-new-password','confirm_password'=>'owner-new-password']);
ac(cms_owner_row($db)['recovery_hash']===''&&cms_account_authenticate('owner','owner-new-password')===null,'owner credential retains separate authentication');
ac(cms_account_self_tab(['manage_type'=>'forum'],false)==='structures'&&cms_account_self_tab(['p'=>'2'],false)==='files'&&cms_account_self_tab(['tab'=>'files'],true)==='profile','account route compatibility');
$expired=cms_account_challenge_issue($db,'reset',$email,$origin,$now);
ac(!cms_account_challenge_finish($db,'reset',$email,$origin,$expired,null,'other-password','other-password',$now+1800),'expiry');
$next=cms_account_challenge_issue($db,'reset',$email,$origin,$now+1801);
$backup=cms_db_snapshot();$copy=cms_db_connect(sps_data_path('private/core-backups/'.$backup));
ac((int)$copy->query('SELECT count(*) FROM core_account_challenges')->fetchColumn()===0,'backup excludes codes');
$copy=null;
cms_transaction($db,static function(PDO $db) {
    $cfg=cms_site_config($db);$cfg['publicAccounts']=0;cms_site_config_write_inside($db,$cfg);
});
ac(!cms_account_challenge_finish($db,'reset',$email,$origin,$next,null,'other-password','other-password',$now+1801),'disabled policy');
ac((int)$db->query('SELECT count(*) FROM core_account_challenges')->fetchColumn()===0,'policy revokes codes');
echo "PASS: registration, mail proof, owner isolation, reset, replay, expiry, sessions and backups.\n";
