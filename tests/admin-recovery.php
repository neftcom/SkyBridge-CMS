<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/admin-recovery.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();} catch(RuntimeException $e) {ck(true,'rejected recovery issue');return;}throw new LogicException('Recovery issue accepted');}
$old='fixture-old-password';$new='fixture-new-password';
ck(sps_admin_password_verify(' fixture-password ',cms_account_password(' fixture-password ')),'exact whitespace password accepted');
ck(!sps_admin_password_verify('fixture-password',cms_account_password(' fixture-password ')),'password never trimmed');
$stored=(object)['adminPassword'=>cms_account_password($old),'salt'=>'','adminRecoveryHash'=>''];
// Model the compare-and-save boundary; the real SQLite writer is checked below.
$save=static function(object $next,string $revision) use (&$stored): bool {
    if (!hash_equals(sps_admin_credential_revision($stored),$revision)) return false;
    $stored=clone $next;return true;
};
$code=sps_admin_recovery_issue($stored,$old,$save);
ck(strlen($stored->adminRecoveryHash)===64&&!str_contains($stored->adminRecoveryHash,sps_admin_recovery_normalize($code)),'digest only');
$first=clone $stored;$next=sps_admin_recovery_issue($stored,$old,$save);
ck(!sps_admin_recovery_reset($stored,$code,$new,$new,$save),'old code revoked');
ck(!sps_admin_recovery_reset($stored,$next,$new,'other-password',$save),'confirmation');
ck(!sps_admin_recovery_reset($stored,$next,'short','short',$save),'password bounds');
ck(!sps_admin_recovery_reset($stored,[],$new,$new,$save),'malformed code');
reject(fn()=>sps_admin_recovery_issue($first,$old,$save));
ck(!sps_admin_recovery_reset($first,$code,$new,$new,$save),'stale revision refused');
$stale=clone $stored;
ck(sps_admin_recovery_reset($stored,strtolower($next),$new,$new,$save),'valid reset');
ck(sps_admin_password_verify($new,$stored->adminPassword)&&$stored->adminRecoveryHash==='','updated and consumed');
ck(!sps_admin_recovery_reset($stale,$next,$old,$old,$save),'concurrent reuse refused');
ck(!sps_admin_recovery_reset($stored,$next,$old,$old,$save),'cannot reuse');
reject(fn()=>sps_admin_recovery_issue($stored,$old,$save));
$legacy=(object)['adminPassword'=>password_hash($new,PASSWORD_DEFAULT),'salt'=>''];
reject(fn()=>sps_admin_recovery_issue($legacy,$new,$save));
if (($argv[1]??'')!=='--integration') {echo "PASS: $n owner recovery contract checks (mock compare-and-save).\n";exit;}
if (!cms_sqlite_supported(cms_sqlite_version())) {echo "BLOCKED: owner recovery transaction requires target PDO_SQLITE.\n";exit(1);}
// Current SQL-backed owner and settings, not the retired physical config.dat.
define('DR',sys_get_temp_dir().'/cms-owner-recovery-'.bin2hex(random_bytes(12)));mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function() {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)
        $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir(DR);
});
require dirname(__DIR__).'/system/classes/System.dat';
$db=cms_db();cms_transaction($db,static function(PDO $db) use($old) {cms_owner_create_inside($db,'owner@example.test',$old);$cfg=cms_site_config($db);$cfg['header']='Original';$cfg['slogan']='Old';cms_site_config_write_inside($db,$cfg);});
$write=static function(array $changes) use($db): void {cms_transaction($db,static function(PDO $db) use($changes) {cms_site_config_write_inside($db,array_replace(cms_site_config($db),$changes));});};
$c=System::getConfig();$write(['adminPassword'=>cms_account_password($new)]);$c->header='Edited';
ck(System::saveConfig($c)&&sps_admin_password_verify($new,cms_site_config()['adminPassword']),'independent credential change preserved');
$c->header='Edited again';ck(System::saveConfig($c),'successive own edit');
$c->adminPassword=cms_account_password($old);ck(!System::saveConfig($c),'credential write without expected revision');
$c=System::getConfig();$write(['slogan'=>'Parallel']);ck(System::saveConfig($c),'no-op allowed');$c->slogan='Stale';ck(!System::saveConfig($c)&&cms_site_config()['slogan']==='Parallel','no-op does not advance stale field');
$c=System::getConfig();$c->slogan='Fresh';ck(System::saveConfig($c),'fresh edit accepted');
$c=System::getConfig();$write(['adminPassword'=>cms_account_password($old)]);reject(fn()=>sps_admin_recovery_issue($c,$new,[System::class,'saveConfig']));
ck(cms_site_config()['adminRecoveryHash']==='','stale issue leaves state');
$c=System::getConfig();$code=sps_admin_recovery_issue($c,$old,[System::class,'saveConfig']);$c=System::getConfig();$snapshot=clone $c;
ck(sps_admin_recovery_reset($c,$code,$new,$new,[System::class,'saveConfig']),'SQL credential reset');
ck(sps_admin_password_verify($new,cms_site_config()['adminPassword'])&&cms_site_config()['adminRecoveryHash']==='','SQL credentials atomic');
ck(!sps_admin_recovery_reset($snapshot,$code,$old,$old,[System::class,'saveConfig']),'SQL stale reuse refused');
echo "PASS: $n owner recovery and SQL settings transaction checks.\n";
