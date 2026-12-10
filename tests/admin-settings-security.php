<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/../system/admin-settings.php';
require __DIR__.'/../system/admin-credentials.php';
$n=0;function check($ok,$name){global $n;if(!$ok) throw new RuntimeException($name);++$n;}
$p=['template'=>'base-minimal','header'=>'A & B','slogan'=>'Text','timeZone'=>'UTC','slashRule'=>'1','gzip'=>'0','adminEmail'=>'a@example.org','timeAuth'=>'1800','ticketSalt'=>'secret','uriRule'=>'1','protocol'=>'https','httpsRule'=>'1','wwwRule'=>'0','errorReporting'=>'0','idToLowerCase'=>'1','spaceCharacter'=>'-','indexPage'=>'index','publicAccounts'=>'1','registration'=>'0','userNewPassword'=>'0','adminLoginMode'=>'auto','adminLoginSlug'=>'','userAvatarUpload'=>'0','userPasswordMin'=>'12','userPasswordComplexity'=>'length'];
function validate($p){return sps_admin_settings_validate($p,['UTC'],fn($v)=>$v==='base-minimal',fn($v)=>$v==='index');}
$hidden=validate(array_replace($p,['publicAccounts'=>'0']));
check(preg_match('/^login-[a-f0-9]{32}$/D',$hidden['adminLoginSlug'])===1,'hidden route automatically assigned');
$hidden=validate(array_replace($p,['adminLoginMode'=>'hidden']));
check(cms_login_owner_entry_allowed('private',(object)$hidden),'always hidden mode');
$v=validate($p);check($v['header']==='A &amp; B' && $v['timeAuth']===1800,'normal');
check(validate(array_replace($p,['wysiwyg'=>'0','timeZone'=>'default']))['timeZone']==='default','defaults');
check(validate(array_replace($p,['slogan'=>'']))['slogan']==='','neutral optional slogan');
check(!array_key_exists('wysiwyg',validate(array_replace($p,['wysiwyg'=>'0']))),'editor cannot be selected or disabled');
foreach (['timeAuth'=>'0','protocol'=>'javascript','timeZone'=>'Bad','gzip'=>'2','adminEmail'=>'bad','spaceCharacter'=>'/','indexPage'=>'missing','template'=>'missing','header'=>[],'slogan'=>"x\n",'ticketSalt'=>str_repeat('x',4097)] as $k=>$bad){try{validate(array_replace($p,[$k=>$bad]));throw new RuntimeException('accepted '.$k);}catch(InvalidArgumentException $e){check(true,$k);}}
$q=(object)$v;$a=sps_admin_settings_revision($q);$q->adminPassword='new';check($a===sps_admin_settings_revision($q),'unrelated');$q->header='new';check($a!==sps_admin_settings_revision($q),'stale');
$pass=str_repeat('x',100);$hash=cms_account_password($pass);
check(sps_admin_password_valid($pass)&&sps_admin_password_verify($pass,$hash),'current password hash');
check(sps_admin_password_valid($pass.'x')&&!sps_admin_password_verify($pass.'x',$hash),'no truncation');
check(!sps_admin_password_valid(str_repeat('x',11))&&!sps_admin_password_valid(str_repeat('x',4097)),'bounds');
check(!sps_admin_password_valid("a\0b")&&!sps_admin_password_verify("a\0b",$hash),'nul');
check(!sps_admin_password_valid([])&&!sps_admin_password_verify([],$hash),'array');
check(!sps_admin_password_verify($pass,password_hash($pass,PASSWORD_DEFAULT)),'retired format rejected');
$loop=['REMOTE_ADDR'=>'127.0.0.1','SERVER_NAME'=>'localhost'];check(sps_admin_transport_allowed(false,$loop,'cli-server'),'local');check(!sps_admin_transport_allowed(false,$loop,'apache2handler'),'not proxy');check(!sps_admin_transport_allowed(false,array_replace($loop,['REMOTE_ADDR'=>'1.2.3.4']),'cli-server'),'remote');check(sps_admin_transport_allowed(true,[],'apache2handler'),'https');
// Independent current-format checks, without a live owner or network.
define('DR',sys_get_temp_dir().'/cms-auth-'.bin2hex(random_bytes(12)));mkdir(DR.'/data/config',0700,true);
require __DIR__.'/../system/admin-factor.php';
require __DIR__.'/../system/login-limit.php';
require __DIR__.'/../system/admin-session-generation.php';
function auth_clean($dir) {
    foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $file) {
        if ($file->isDir()&&!$file->isLink()) auth_clean($file->getPathname());else unlink($file->getPathname());
    }
    rmdir($dir);
}
function auth_reject(callable $fn) {
    try {$fn();} catch(RuntimeException|JsonException $expected) {check(true,'rejected malformed or linked state');return;}
    throw new LogicException('Unsafe authentication state accepted');
}
try {
    check(sps_admin_generation()===null,'missing generation does not authorize or initialize');
    $generation=sps_admin_generation(true);$session=['generation'=>$generation];
    check(sps_admin_generation_valid($generation)&&sps_admin_generation(true)===$generation,'stable initialized generation');
    check(sps_admin_generation_matches($session,$generation)&&!sps_admin_generation_matches([],$generation),'legacy sessions fail closed');
    sps_admin_generation_rotate($generation);$next=sps_admin_generation();
    check($next!==$generation&&!sps_admin_generation_matches($session,$next),'rotation invalidates prior sessions');
    try {sps_admin_generation_rotate($generation);throw new RuntimeException('Stale rotation accepted.');}
    catch(DomainException) {check(true,'stale generation rejected');}
    check(sps_admin_generation()===$next,'stale rotation leaves current generation');
    $path=sps_admin_generation_directory().'/admin-generation';unlink($path);
    check(!sps_admin_generation_matches(['generation'=>$next],sps_admin_generation()),'missing state invalidates sessions');
    $fresh=sps_admin_generation(true);check($fresh!==$next,'reinitialization does not revive revoked sessions');
    file_put_contents($path,'malformed');auth_reject(fn()=>sps_admin_generation(true));
    check(file_get_contents($path)==='malformed','malformed marker not overwritten');
    unlink($path);$target=DR.'/data/config/generation-protected';file_put_contents($target,'unchanged');symlink($target,$path);
    auth_reject(fn()=>sps_admin_generation(true));check(file_get_contents($target)==='unchanged','linked generation target preserved');unlink($path);
    $parallelGeneration=sps_admin_generation(true);
    if (function_exists('pcntl_fork')&&function_exists('pcntl_waitpid')) {
        $pids=[];for($i=0;$i<6;$i++) {
            $pid=pcntl_fork();if($pid===0) {try {sps_admin_generation_rotate($parallelGeneration);exit(0);}catch(DomainException){exit(1);}catch(Throwable){exit(2);}}
            if($pid<0) throw new RuntimeException('Could not fork generation test');$pids[]=$pid;
        }
        $accepted=0;$stale=0;foreach($pids as $pid) {pcntl_waitpid($pid,$result);if(pcntl_wifexited($result)&&pcntl_wexitstatus($result)===0) ++$accepted;elseif(pcntl_wifexited($result)&&pcntl_wexitstatus($result)===1) ++$stale;}
        check($accepted===1&&$stale===5,'one concurrent rotation succeeds');
    }
    check(sps_factor_code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ',1,8)==='94287082','RFC TOTP vector');
    $secret=sps_factor_secret();$now=30000;$code=sps_factor_code($secret,1000);
    check(sps_factor_step($secret,$code,999,$now)===1000,'valid TOTP');
    check(sps_factor_step($secret,$code,1000,$now)===null,'TOTP replay');
    check(sps_factor_step($secret,[],-1,$now)===null,'invalid TOTP type');
    $rateDir=DR.'/data/temp/admin-login';$ip='192.0.2.1';$bucket=$rateDir.'/'.substr(hash('sha256',$ip),0,2).'.dat';
    for($i=0;$i<8;$i++)check(sps_login_window($rateDir,$ip,1000)===0,'rate reservation');
    check(sps_login_window($rateDir,$ip,1001)===599,'rate delay');
    check(sps_login_window($rateDir,$ip,1600)===0,'rate expiry');
    check(sps_login_window($rateDir,$ip,1601,true)===0,'rate reset');
    file_put_contents($bucket,'null');auth_reject(fn()=>sps_login_window($rateDir,$ip,1602));
    unlink($bucket);$target=DR.'/data/config/protected';file_put_contents($target,'unchanged');symlink($target,$bucket);
    auth_reject(fn()=>sps_login_window($rateDir,$ip,1602));check(file_get_contents($target)==='unchanged','linked target preserved');
    unlink($bucket);
    if (function_exists('pcntl_fork')&&function_exists('pcntl_waitpid')) {
        $pids=[];$parallel=DR.'/data/temp/parallel';
        for($i=0;$i<16;$i++) {
            $pid=pcntl_fork();if($pid===0) {try {exit(sps_login_window($parallel,$ip,2000)===0?0:1);}catch(Throwable){exit(2);}}
            if($pid<0) throw new RuntimeException('Could not fork test process');$pids[]=$pid;
        }
        $allowed=0;$blocked=0;
        foreach($pids as $pid) {pcntl_waitpid($pid,$result);if(pcntl_wifexited($result)&&pcntl_wexitstatus($result)===0) ++$allowed;elseif(pcntl_wifexited($result)&&pcntl_wexitstatus($result)===1) ++$blocked;}
        check($allowed===8&&$blocked===8,'concurrent reservations');
    } else {echo "BLOCKED: concurrent login reservations require PCNTL.\n";}
} finally {auth_clean(DR);}
echo "PASS: $n administrative settings, password, TOTP and login rate checks.\n";
