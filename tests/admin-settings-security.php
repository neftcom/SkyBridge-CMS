<?php
require __DIR__.'/../system/admin-settings.php';
require __DIR__.'/../system/admin-credentials.php';
function cipherPass($pass,$salt=''){return md5(md5($pass).$pass.$salt);}
$n=0;function check($ok,$name){global $n;if(!$ok) throw new RuntimeException($name);++$n;}
$p=['template'=>'sps-expert','header'=>'A & B','slogan'=>'Text','wysiwyg'=>'site-editor','timeZone'=>'UTC','slashRule'=>'1','gzip'=>'0','adminEmail'=>'a@example.org','timeAuth'=>'1800','ticketSalt'=>'secret','uriRule'=>'1','protocol'=>'https','httpsRule'=>'1','wwwRule'=>'0','errorReporting'=>'0','idToLowerCase'=>'1','spaceCharacter'=>'-','indexPage'=>'index'];
function validate($p){return sps_admin_settings_validate($p,['UTC'],fn($v)=>$v==='sps-expert',fn($v)=>$v==='site-editor',fn($v)=>$v==='index');}
$v=validate($p);check($v['header']==='A &amp; B' && $v['timeAuth']===1800,'normal');
check(validate(array_replace($p,['wysiwyg'=>'0','timeZone'=>'default']))['wysiwyg']==='0','defaults');
foreach (['timeAuth'=>'0','protocol'=>'javascript','timeZone'=>'Bad','gzip'=>'2','adminEmail'=>'bad','spaceCharacter'=>'/','indexPage'=>'missing','template'=>'missing','wysiwyg'=>'missing','header'=>[],'slogan'=>"x\n",'ticketSalt'=>str_repeat('x',4097)] as $k=>$bad){try{validate(array_replace($p,[$k=>$bad]));throw new RuntimeException('accepted '.$k);}catch(InvalidArgumentException $e){check(true,$k);}}
$q=(object)$v;$a=sps_admin_settings_revision($q);$q->adminPassword='new';check($a===sps_admin_settings_revision($q),'unrelated');$q->header='new';check($a!==sps_admin_settings_revision($q),'stale');
$pass=str_repeat('x',72);$hash=password_hash($pass,PASSWORD_DEFAULT);check(sps_admin_password_valid($pass) && sps_admin_password_verify($pass,$hash),'72');check(!sps_admin_password_valid($pass.'x') && !sps_admin_password_verify($pass.'x',$hash),'no truncation');check(!sps_admin_password_valid("a\0b") && !sps_admin_password_verify("a\0b",$hash),'nul');check(!sps_admin_password_valid([]) && !sps_admin_password_verify([],$hash),'array');$legacy=cipherPass(cipherPass('old','salt'),'salt');check(sps_admin_password_verify('old',$legacy,'salt') && !sps_admin_password_verify('wrong',$legacy,'salt'),'legacy');
$loop=['REMOTE_ADDR'=>'127.0.0.1','SERVER_NAME'=>'localhost'];check(sps_admin_transport_allowed(false,$loop,'cli-server'),'local');check(!sps_admin_transport_allowed(false,$loop,'apache2handler'),'not proxy');check(!sps_admin_transport_allowed(false,array_replace($loop,['REMOTE_ADDR'=>'1.2.3.4']),'cli-server'),'remote');check(sps_admin_transport_allowed(true,[],'apache2handler'),'https');
// Isolated security fixtures. No CMS, editor or network service required.
define('DR',sys_get_temp_dir().'/sps-auth-'.bin2hex(random_bytes(8)));
define('JSON_FLAGS',JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
require __DIR__.'/../system/admin-factor.php';
require __DIR__.'/../system/login-limit.php';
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
} finally {auth_clean(DR);}
echo "PASS: $n checks\n";
