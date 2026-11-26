<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/admin-recovery.php';
function recovery_check($ok,$msg) {if (!$ok) throw new LogicException($msg);}
$stored=(object)['adminPassword'=>password_hash('fixture-old',PASSWORD_DEFAULT),'salt'=>''];
$save=function($next) use (&$stored) {$stored=clone $next;return true;};
$code=sps_admin_recovery_issue($stored,'fixture-old',$save);
recovery_check(strlen($stored->adminRecoveryHash)===64 && !str_contains($stored->adminRecoveryHash,$code),'digest only');
$first=clone $stored;$next=sps_admin_recovery_issue($stored,'fixture-old',$save);
recovery_check(!sps_admin_recovery_reset($stored,$code,'new-password','new-password',$save),'old code revoked');
recovery_check(!sps_admin_recovery_reset($stored,$next,'new-password','other',$save),'confirmation');
recovery_check(!sps_admin_recovery_reset($stored,[],'new-password','new-password',$save),'reject malformed code');
recovery_check(sps_admin_recovery_reset($stored,strtolower($next),'new-password','new-password',$save),'valid reset');
recovery_check(password_verify('new-password',$stored->adminPassword) && $stored->adminRecoveryHash==='','updated and consumed');
recovery_check(!sps_admin_recovery_reset($stored,$next,'new-password2','new-password2',$save),'cannot reuse');
try {sps_admin_recovery_issue($stored,'bad',$save);throw new LogicException('wrong password accepted');}catch(RuntimeException $e){}
echo "PASS: password recovery binding, rotation, confirmation and single use.\n";

// Real file-backed optimistic transactions, including repeated saves in one
// request and credential changes concurrent with recovery-code issuance.
require __DIR__.'/../system/storage/paths.php';
require __DIR__.'/../system/classes/System.dat';
define('DR',sys_get_temp_dir().'/sps-config-'.bin2hex(random_bytes(8)));
define('JSON_FLAGS',JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
$n=0;function check($ok,$label){global $n;if(!$ok)throw new LogicException($label);++$n;}
mkdir(DR.'/data/config',0700,true);$p=DR.'/data/config/config.dat';
$write=static fn($c)=>file_put_contents($p,json_encode($c,JSON_THROW_ON_ERROR));
$read=static fn()=>json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);
try {
    $write(['header'=>'Original','adminPassword'=>'A','slogan'=>'Old']);
    $c=System::getConfig();$write(['header'=>'Original','adminPassword'=>'B','slogan'=>'Old']);
    $c->header='Edited';check(System::saveConfig($c),'independent edit accepted');
    $c->header='Edited again';check(System::saveConfig($c),'second own edit');
    check($read()['adminPassword']==='B' && $read()['header']==='Edited again','independent change preserved');
    $c->adminPassword='C';check(!System::saveConfig($c),'stale password still rejected after unrelated saves');
    check($read()['adminPassword']==='B','current password preserved');
    $c=System::getConfig();$new=$read();$new['slogan']='Parallel';$write($new);
    check(System::saveConfig($c),'no-op allowed');
    $c->slogan='Stale';check(!System::saveConfig($c),'no-op does not advance stale field baseline');
    check($read()['slogan']==='Parallel','parallel slogan preserved');
    $c=System::getConfig();$c->slogan='New slogan';check(System::saveConfig($c),'fresh save works');
    $c->slogan='Second slogan';check(System::saveConfig($c)&&$read()['slogan']==='Second slogan','successive own saves work');
    $old=password_hash('fixture-old',PASSWORD_DEFAULT);$new=password_hash('fixture-new',PASSWORD_DEFAULT);
    $write(['header'=>'Original','adminPassword'=>$old,'salt'=>'','adminRecoveryHash'=>'']);
    $c=System::getConfig();$actual=$read();$actual['adminPassword']=$new;$write($actual);
    try {sps_admin_recovery_issue($c,'fixture-old',[System::class,'saveConfig']);throw new LogicException('stale recovery issued');}
    catch(RuntimeException $expected){check(true,'recovery issue refused after password change');}
    check($read()['adminPassword']===$new&&$read()['adminRecoveryHash']==='','stale recovery does not modify state');
    $c=System::getConfig();$actual=$read();$actual['adminRecoveryHash']=str_repeat('a',64);$write($actual);
    $c->adminPassword=password_hash('fixture-third',PASSWORD_DEFAULT);$c->adminRecoveryHash='';
    check(!System::saveConfig($c),'password change conflicts with new recovery digest');
    check($read()['adminPassword']===$new&&$read()['adminRecoveryHash']===str_repeat('a',64),'credential pair preserved');
    $c=System::getConfig();$code=sps_admin_recovery_issue($c,'fixture-new',[System::class,'saveConfig']);
    check(strlen(sps_admin_recovery_normalize($code))===48,'fresh recovery issue');
    $c=System::getConfig();check(sps_admin_recovery_reset($c,$code,'fixture-final','fixture-final',[System::class,'saveConfig']),'fresh recovery reset');
    check(password_verify('fixture-final',$read()['adminPassword'])&&$read()['adminRecoveryHash']==='','password and recovery digest updated together');
    check(!sps_admin_recovery_reset($c,$code,'fixture-reuse','fixture-reuse',[System::class,'saveConfig']),'stale recovery reuse refused');
} finally {unlink($p.'.lock');unlink($p);rmdir(dirname($p));rmdir(DR.'/data');rmdir(DR);}
echo "PASS: $n configuration and credential concurrency assertions\n";
