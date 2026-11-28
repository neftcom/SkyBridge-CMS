<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-access-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
require $source.'/system/core/owner.php';
require $source.'/system/core/access-admin.php';
require_once $source.'/system/admin-factor.php';
function access_check(bool $ok,string $label): void {if (!$ok) throw new LogicException($label);}
function access_reject(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException|RuntimeException $e){return;}throw new LogicException('Expected rejection');}
$manifest=['id'=>'fixture','api'=>1,'schema_version'=>1,'storage'=>'records','requires'=>[],'permissions'=>['interact']];
access_check(cms_module_manifest_validate($manifest,'fixture')['permissions']===['interact'],'declarative permission names');
foreach(['roles','groups','grants','memberships','role_assignments','default_grants'] as $key)
    access_reject(fn()=>cms_module_manifest_validate($manifest+[$key=>['member']],'fixture'));
$db=cms_db();
$id=cms_account_create('alice','alice@example.test','fixture-password-one',true);
$other=cms_account_create('bob','bob@example.test','fixture-password-two',true);
access_check(cms_access_allowed($db,$id,'files.private'),'core default access');
access_check(!cms_access_allowed($db,$id,'files.upload')&&!cms_access_allowed($db,$id,'module.forum.interact'),'no automatic module permission or upload');
$before=$db->query('SELECT * FROM core_role_permissions ORDER BY role_id,permission')->fetchAll();
cms_module_prepare('forum');
access_check($before===$db->query('SELECT * FROM core_role_permissions ORDER BY role_id,permission')->fetchAll(),'module installation cannot grant permissions');
access_reject(fn()=>cms_access_assign(['account_id'=>$id,'revision'=>1,'roles'=>['member']]));
access_reject(fn()=>cms_access_role_save(['role_id'=>'forged','title'=>'Forged','permissions'=>['files.upload']]));
access_reject(fn()=>cms_access_group_save(['group_id'=>'forged','title'=>'Forged','roles'=>['member']]));
access_reject(fn()=>cms_module_ddl('CREATE TRIGGER mod_forum__grant AFTER INSERT ON mod_forum__topics BEGIN INSERT INTO core_account_roles VALUES(1,\'member\'); END;','mod_forum__'));
// Trusted core fixtures perform the same relational writes as the admin API.
cms_query($db,"INSERT INTO core_roles(role_id,title) VALUES('editor','Editor')");
cms_query($db,"INSERT INTO core_role_permissions(role_id,permission) VALUES('editor','module.forum.interact')");
cms_query($db,"INSERT INTO core_account_roles(account_id,role_id) VALUES(?,'editor')",[$id]);
access_check(cms_access_allowed($db,$id,'module.forum.interact')&&!cms_access_allowed($db,$other,'module.forum.interact'),'explicit per-account core grant');
cms_query($db,"DELETE FROM core_account_roles WHERE account_id=? AND role_id='editor'",[$id]);
access_check(!cms_access_allowed($db,$id,'module.forum.interact'),'revocation applies immediately');
cms_query($db,"UPDATE core_groups SET quota_bytes=1000 WHERE group_id='members'");
access_check(cms_access_quota($db,$id)===1000&&!cms_access_allowed($db,$id,'files.upload'),'quota is not upload permission');
cms_transaction($db,static fn(PDO $db)=>cms_owner_create_inside($db,'owner@example.test','owner-fixture-password'));
$owner=cms_owner_id($db);
access_check(is_int($owner)&&cms_account_authenticate('owner','owner-fixture-password')===null,'no owner login through public account');
access_check(!cms_access_allowed($db,$owner,'files.upload'),'owner cannot use public role API');
$secret=sps_factor_secret();$code=sps_factor_code($secret,intdiv(time(),30));
[$marker,$codes]=sps_factor_enable('',$secret,$code);
access_check(str_starts_with($marker,'on-')&&sps_factor_auth($code)===false,'TOTP replay rejected');
access_check(sps_factor_auth($codes[0])===$marker&&sps_factor_auth($codes[0])===false,'single-use factor recovery');
access_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: core-owned authorization, no automatic grants, owner isolation and factor replay prevention.\n";
