<?php
require __DIR__.'/../system/admin-settings.php';
require __DIR__.'/../system/admin-credentials.php';
$n=0;function check($ok,$name){global $n;if(!$ok) throw new RuntimeException($name);++$n;}
$p=['template'=>'base-minimal','header'=>'A & B','slogan'=>'Text','timeZone'=>'UTC','slashRule'=>'1','gzip'=>'0','adminEmail'=>'a@example.org','timeAuth'=>'1800','ticketSalt'=>'secret','uriRule'=>'1','protocol'=>'https','httpsRule'=>'1','wwwRule'=>'0','errorReporting'=>'0','idToLowerCase'=>'1','spaceCharacter'=>'-','indexPage'=>'index','publicAccounts'=>'1','adminLoginMode'=>'auto','adminLoginSlug'=>''];
function validate($p){return sps_admin_settings_validate($p,['UTC'],fn($v)=>$v==='base-minimal',fn($v)=>$v==='index');}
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
// Isolated security fixtures. No CMS, editor or network service required.
define('DR',sys_get_temp_dir().'/sps-auth-'.bin2hex(random_bytes(8)));
define('JSON_FLAGS',JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
require __DIR__.'/../system/admin-factor.php';
require __DIR__.'/../system/login-limit.php';
require __DIR__.'/../system/contact-limit.php';
require __DIR__.'/../system/classes/System.dat';
function auth_clean($dir) {
    foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $file) {
        if ($file->isDir()&&!$file->isLink()) auth_clean($file->getPathname());else unlink($file->getPathname());
    }
    rmdir($dir);
}
function auth_reject(callable $fn) {
    try {$fn();} catch (RuntimeException|JsonException $expected) {check(true,'rejected malformed or linked state');return;}
    throw new LogicException('Unsafe authentication state accepted');
}
mkdir(DR.'/data/config',0700,true);
try {
    $configPath=DR.'/data/config/config.dat';
    file_put_contents($configPath,'{"header":"Old","adminPassword":"fixture"}');
    $config=System::getConfig();$inode=fileinode($configPath);
    check(System::saveConfig($config),'unchanged config');
    clearstatcache(true,$configPath);
    check(fileinode($configPath)===$inode,'no needless config rewrite');
    $config->header='Changed';
    check(System::saveConfig($config)&&System::getConfig()->header==='Changed','normal save');
    $config=System::getConfig();$config->header='Stale';
    file_put_contents($configPath,'{"header":"Parallel","adminPassword":"fixture"}');
    check(!System::saveConfig($config)&&System::getConfig()->header==='Parallel','stale field rejected');
    $config=System::getConfig();$config->header='Edited';
    file_put_contents($configPath,'{"header":"Parallel","adminPassword":"rotated"}');
    check(System::saveConfig($config)&&System::getConfig()->adminPassword==='rotated','independent update retained');
    symlink($configPath,$configPath.'.lock-link');
    unlink($configPath.'.lock');rename($configPath.'.lock-link',$configPath.'.lock');
    $config=System::getConfig();$config->header='Rejected';
    check(!System::saveConfig($config)&&System::getConfig()->header==='Edited','linked lock rejected');
    unlink($configPath.'.lock');
    check(sps_factor_code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ',1,8)==='94287082','RFC TOTP vector');
    $secret=sps_factor_secret();
    [$marker,$codes]=sps_factor_enable('',$secret,sps_factor_code($secret,intdiv(time(),30)));
    check(sps_factor_marker()===$marker&&count($codes)===8,'enrollment without editor');
    $markerPath=DR.'/data/config/admin-factor.dat';
    $statePath=DR.'/data/private/login/'.$marker.'.json';
    unlink($markerPath);
    check(sps_factor_marker()===$marker,'recover marker from private state');
    check(sps_factor_auth($codes[0])===$marker&&sps_factor_auth($codes[0])===false,'single use');
    $state=file_get_contents($statePath);file_put_contents($statePath,'{}');
    auth_reject(fn()=>sps_factor_auth($codes[1]));
    file_put_contents($statePath,$state);
    file_put_contents($markerPath,$marker);rename($statePath,$statePath.'.old');
    auth_reject(fn()=>sps_factor_marker());
    symlink($statePath.'.old',$statePath);auth_reject(fn()=>sps_factor_marker());unlink($statePath);
    rename($statePath.'.old',$statePath);
    check(str_starts_with(sps_factor_auth($codes[1],true,$marker),'off-'),'disable factor');
    check(!is_file($statePath)&&!function_exists('sps_article_atomic'),'no editor dependency');
    $rateDir=DR.'/data/temp/admin-login';$ip='192.0.2.1';$bucket=$rateDir.'/'.substr(hash('sha256',$ip),0,2).'.dat';
    for($i=0;$i<8;$i++)check(sps_login_window($rateDir,$ip,1000)===0,'rate reservation');
    check(sps_login_window($rateDir,$ip,1001)===599,'rate delay');
    check(sps_login_window($rateDir,$ip,1600)===0,'rate expiry');
    check(sps_login_window($rateDir,$ip,1601,true)===0,'rate reset');
    file_put_contents($bucket,'null');auth_reject(fn()=>sps_login_window($rateDir,$ip,1602));
    unlink($bucket);symlink($configPath,$bucket);
    auth_reject(fn()=>sps_login_window($rateDir,$ip,1602));
    check(System::getConfig()->header==='Edited','linked rate file not overwritten');
    $bytes=file_get_contents($configPath);
    foreach (['null','[]','{"header":'] as $bad) {
        file_put_contents($configPath,$bad);
        auth_reject(fn()=>System::getConfig());
        check(!System::saveConfig($config),'bad config not overwritten');
    }
    file_put_contents($configPath,$bytes);
    rename($configPath,$configPath.'.old');symlink($configPath.'.old',$configPath);
    auth_reject(fn()=>System::getConfig());
    check(!System::saveConfig($config),'linked config not overwritten');
    unlink($configPath);rename($configPath.'.old',$configPath);
    if (function_exists('pcntl_fork') && function_exists('pcntl_waitpid')) {
        $pids=[];$parallel=DR.'/data/temp/parallel';
        for ($i=0;$i<16;$i++) {
            $pid=pcntl_fork();
            if ($pid===0) {try {exit(sps_login_window($parallel,$ip,2000)===0?0:1);}catch(Throwable $error){exit(2);}}
            if ($pid<0) throw new RuntimeException('Could not fork test process');
            $pids[]=$pid;
        }
        $allowed=0;$blocked=0;
        foreach($pids as $pid) {
            pcntl_waitpid($pid,$result);
            if (pcntl_wifexited($result)&&pcntl_wexitstatus($result)===0) ++$allowed;
            elseif (pcntl_wifexited($result)&&pcntl_wexitstatus($result)===1) ++$blocked;
        }
        check($allowed===8&&$blocked===8,'concurrent reservations');
    }
    // Public contact limiter uses the same checked ordinary-file lock.
    $contact=DR.'/data/contact-rate';mkdir($contact,0700);
    $rate=$contact.'/rate.lock';
    for ($i=0;$i<5;$i++) check(sps_contact_allowed($contact,$ip,1000),'contact reservation');
    check(!sps_contact_allowed($contact,$ip,1001),'contact rate reached');
    check(sps_contact_allowed($contact,$ip,1600),'contact expiry');
    foreach (['null','{}','{"bad":1}','[null]','[["invalid",1000]]','[["'.str_repeat('a',64).'", "1000"]]','['] as $broken) {
        file_put_contents($rate,$broken);
        check(!sps_contact_allowed($contact,$ip,1601)&&file_get_contents($rate)===$broken,'damaged rate not reset');
    }
    unlink($rate);symlink($configPath,$rate);
    check(!sps_contact_allowed($contact,$ip,1601)&&file_get_contents($configPath)===$bytes,'linked contact rate not overwritten');
    unlink($rate);mkdir($rate);
    check(!sps_contact_allowed($contact,$ip,1601),'directory rate rejected');rmdir($rate);
    if (function_exists('posix_mkfifo')) {
        posix_mkfifo($rate,0600);
        check(!sps_contact_allowed($contact,$ip,1601),'FIFO rate rejected');unlink($rate);
    }
    for ($i=0;$i<200;$i++) check(sps_contact_allowed($contact,'test-'.$i,2000),'global contact reservation');
    check(!sps_contact_allowed($contact,'overflow',2000),'global contact rate reached');
    check(sps_contact_allowed($contact,'overflow',2600),'global contact rate expires');
    if (function_exists('pcntl_fork') && function_exists('pcntl_waitpid')) {
        unlink($rate);$children=[];
        for ($i=0;$i<12;$i++) {
            $pid=pcntl_fork();
            if ($pid===0) exit(sps_contact_allowed($contact,$ip,3000)?0:1);
            if ($pid<0) throw new RuntimeException('Could not fork contact test');
            $children[]=$pid;
        }
        $allowed=0;$blocked=0;
        foreach ($children as $pid) {
            pcntl_waitpid($pid,$result);
            if (pcntl_wifexited($result)&&pcntl_wexitstatus($result)===0) ++$allowed;
            elseif (pcntl_wifexited($result)&&pcntl_wexitstatus($result)===1) ++$blocked;
        }
        check($allowed===5&&$blocked===7,'concurrent contact reservations');
    }
    define('HTTPS',true);
    require_once __DIR__.'/../system/admin-session.php';
    $config=(object)['adminPassword'=>password_hash('test fixture',PASSWORD_DEFAULT),'timeAuth'=>1800];
    $_SERVER['REQUEST_METHOD']='GET';$_SERVER['HTTP_HOST']='example.test';
    $_COOKIE=[];check(!sps_is_admin($config)&&session_status()!==PHP_SESSION_ACTIVE,'no guest session');
    foreach ([[],'bad space','a/b',str_repeat('a',257)] as $bad) {
        $_COOKIE['sps_admin']=$bad;
        check(!sps_is_admin($config)&&session_status()!==PHP_SESSION_ACTIVE,'bad cookie');
    }
    $_COOKIE=[];sps_session_start();$old=session_id();sps_admin_login($config,sps_factor_marker());
    $_COOKIE['sps_admin']=session_id();check($old!==session_id(),'session rotated');
    check(sps_is_admin($config),'valid session');$saved=$_SESSION;
    foreach (['last'=>[null,[],(string)time(),time()+10,time()-1900],
        'credential'=>[[],null,'wrong'],'csrf'=>[[],null,'bad'],'factor'=>[[],null,'off-wrong']] as $key=>$bad)
        foreach ($bad as $value) {
            $_SESSION=$saved;$_SESSION[$key]=$value;
            check(!sps_is_admin($config),'invalid '.$key);
        }
    $_SESSION=$saved;$_SESSION['last']=time()-100;$_SERVER['HTTP_SEC_FETCH_SITE']='cross-site';
    $previous=$_SESSION['last'];
    check(sps_is_admin($config)&&$_SESSION['last']===$previous,'cross-site not extended');
    unset($_SERVER['HTTP_SEC_FETCH_SITE']);$_SERVER['REQUEST_METHOD']='POST';$_SERVER['HTTP_ORIGIN']='https://foreign.test';
    check(sps_is_admin($config)&&$_SESSION['last']===$previous,'invalid POST origin not extended');
    $_SERVER['HTTP_ORIGIN']='https://example.test';check(sps_is_admin($config)&&$_SESSION['last']>$previous,'valid post refreshed');
    $_POST=['csrf'=>$_SESSION['csrf']];sps_admin_post();check(true,'valid post token');
    $_SERVER['HTTP_ORIGIN']=['bad'];check(!sps_same_origin(),'malformed origin');unset($_SERVER['HTTP_ORIGIN']);
    $_SERVER['HTTP_REFERER']='https://example.test/vid/index.php';check(sps_same_origin(),'referer');
    $_SERVER['HTTP_HOST']='evil.test/path';check(!sps_same_origin(),'malformed host');
    $_SERVER['HTTP_HOST']='[::1]:8443';$_SERVER['HTTP_ORIGIN']='https://[::1]:8443';check(sps_same_origin(),'ipv6');
    $_SERVER['HTTP_HOST']='example.test';$_SERVER['HTTP_ORIGIN']='https://example.test';
    $changed=clone $config;$changed->adminPassword='different';check(!sps_is_admin($changed),'password rotation invalidates');
    $off=sps_factor_marker();file_put_contents($markerPath,'on-'.str_repeat('a',32));
    check(!sps_is_admin($config),'missing enabled factor state');
    file_put_contents($markerPath,$off);check(sps_is_admin($config),'restored valid marker');
    $params=session_get_cookie_params();check($params['secure']&&$params['httponly']&&$params['samesite']==='Strict','cookie properties');
} finally {
    if (session_status()===PHP_SESSION_ACTIVE) {$_SESSION=[];session_destroy();}
    auth_clean(DR);
}
echo "PASS: $n checks\n";
