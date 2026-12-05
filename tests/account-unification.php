<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);$bridge=($argv[1]??'')==='--bridge';
define('DR',sys_get_temp_dir().'/cms-account-unification-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function() {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)
        $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir(DR);
});
require $source.'/system/core/account-session.php';
require_once $source.'/system/core/project-groups.php';
require_once $source.'/system/core/workspaces.php';
require_once $source.'/system/core/locale.php';
if ($bridge) {require $source.'/tests/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql) $db->exec($sql);}
$n=0;
function au_policy(PDO $db,int $enabled): void {
    cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('core','config.dat','json',?,1) ON CONFLICT(space,record_key) DO UPDATE SET payload=excluded.payload",[json_encode(['publicAccounts'=>$enabled],JSON_THROW_ON_ERROR)]);
}
function au_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function au_reject(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException|PDOException $e){au_check(true,'rejected');return;}throw new LogicException('Expected lifecycle denial.');}
function au_count(PDO $db,string $sql,array $args=[]): int {return (int)cms_query($db,$sql,$args)->fetchColumn();}
au_policy($db,1);
$now=time();$origin='https://example.test';$token=str_repeat('a',64);$ownerToken=str_repeat('b',64);$otherToken=str_repeat('c',64);
foreach(range(1,5) as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'user'.$i,'user'.$i.'@example.test','fixture']);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)');
foreach([[2,$token],[1,$ownerToken],[3,$otherToken]] as [$id,$secret]) cms_query($db,'INSERT INTO core_user_sessions VALUES(?,?,?,?)',[sps_user_session_key($secret),$id,$origin,$now+60]);
$row=cms_account_session_lookup($db,$token,$origin,$now,true);
au_check($row['id']===2&&$row['login']==='user2','full profile uses live principal');
au_check(cms_account_session_lookup($db,$token,$origin,$now)===['id'=>2],'minimal projection');
$GLOBALS['cms_host']=['origin'=>$origin];$_COOKIE=['__Host-cms_user'=>$token];
au_check(cms_account_session_actor($db)===2,'dispatcher uses same lookup');
foreach([[$token,'https://different.test',$now],[$token,$origin,$now+60],[$ownerToken,$origin,$now],['bad',$origin,$now]] as [$secret,$host,$at])
    au_check(cms_account_session_lookup($db,$secret,$host,$at)===null,'session denied');
cms_query($db,'UPDATE core_accounts SET banned_until=? WHERE id=2',[$now+120]);
au_check(cms_account_session_actor($db)===null&&cms_account_session_lookup($db,$token,$origin,$now,true)===null,'ban applies to both projections');
cms_query($db,'UPDATE core_accounts SET banned_until=0,email_checked=0 WHERE id=2');
au_check(cms_account_session_actor($db)===null,'unverified denied');
cms_query($db,'UPDATE core_accounts SET email_checked=1 WHERE id=2');
au_policy($db,0);
au_check(cms_account_session_actor($db)===null&&cms_account_session_lookup($db,$token,$origin,$now,true)===null,'disabled public accounts');
au_policy($db,1);
$g=str_repeat('d',32);$w=str_repeat('e',32);$folder=str_repeat('f',32);$personal=str_repeat('9',32);
cms_transaction($db,static function(PDO $db) use($g,$w,$folder,$personal) {
    cms_query($db,'INSERT INTO core_group_records(kind,group_id,title,owner_account_id,created_at) VALUES(\'project\',?,\'Group\',3,1)',[$g]);
    cms_query($db,"INSERT INTO core_group_memberships(kind,group_id,account_id,state,joined_at) VALUES('project',?,3,'active',1),('project',?,2,'active',1)",[$g,$g]);
    cms_query($db,"INSERT INTO core_group_memberships(kind,group_id,account_id,state,invited_by) VALUES('project',?,4,'invited',2)",[$g]);
    cms_query($db,'INSERT INTO core_project_owner_offers VALUES(?,3,2,1,1)',[$g]);
    cms_query($db,'INSERT INTO core_workspaces(workspace_id,owner_account_id,created_at) VALUES(?,3,1)',[$w]);
    cms_query($db,"INSERT INTO core_workspace_nodes(workspace_id,node_id,name,kind,created_at,updated_at) VALUES(?,?,'folder','folder',1,1)",[$w,$folder]);
    cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id) VALUES(?,?)',[$w,$folder]);
    cms_query($db,"INSERT INTO core_workspace_grants(workspace_id,scope_id,principal,account_id,mask) VALUES(?,?,'account',2,3)",[$w,$folder]);
    $owned=str_repeat('8',32);
    cms_query($db,'INSERT INTO core_workspaces(workspace_id,owner_account_id,created_at) VALUES(?,2,1)',[$owned]);
    cms_query($db,"INSERT INTO core_workspace_nodes(workspace_id,node_id,name,kind,head_version,created_at,updated_at) VALUES(?,?,'file.txt','file',1,1,1)",[$owned,$personal]);
    cms_query($db,'INSERT OR IGNORE INTO core_file_payloads(sha256,bytes) VALUES(?,0)',[hash('sha256','')]);
    cms_query($db,"INSERT INTO core_workspace_versions VALUES(?,?,1,'text/plain',0,?,2,1)",[$owned,$personal,hash('sha256','')]);
    cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id) VALUES(?,?)',[$owned,$personal]);
});
$delete=static fn(int $id,int $revision,bool $confirmed)=>cms_transaction($db,static fn(PDO $db)=>cms_account_delete_inside($db,$id,'user'.$id,$revision,$confirmed));
au_reject(fn()=>$delete(1,1,true));au_reject(fn()=>$delete(3,1,true));au_reject(fn()=>$delete(2,2,true));au_reject(fn()=>$delete(2,1,false));
au_check(au_count($db,'SELECT revision FROM core_project_groups WHERE group_id=?',[$g])===1&&au_count($db,'SELECT revision FROM core_workspaces WHERE workspace_id=?',[$w])===1,'denials leave revisions untouched');
au_check(au_count($db,'SELECT count(*) FROM core_project_members WHERE account_id=2')===1&&au_count($db,'SELECT count(*) FROM core_workspace_grants WHERE account_id=2')===1,'denials leave membership and grants');
$delete(2,1,true);au_check(au_count($db,"SELECT count(*) FROM core_workspaces WHERE owner_account_id IS NULL AND state='archived'")===1,'confirmed owner archive');
au_check(au_count($db,'SELECT count(*) FROM core_accounts WHERE id=2')===0&&cms_account_session_actor($db)===null,'account and session removed');
au_check(au_count($db,'SELECT count(*) FROM core_workspace_versions WHERE node_id=?',[$personal])===1,'owned file history retained');
au_check(au_count($db,'SELECT count(*) FROM core_project_members WHERE account_id=2')===0&&au_count($db,'SELECT count(*) FROM core_project_members WHERE account_id=4 AND invited_by IS NULL')===1,'membership revoked, invitation origin cleared');
au_check(au_count($db,'SELECT count(*) FROM core_project_owner_offers WHERE group_id=?',[$g])===0,'ownership offer invalidated');
au_check(au_count($db,'SELECT count(*) FROM core_operation_events WHERE subject=? AND kind=\'project.account.removed\' AND actor_id=1',[$g])===1&&au_count($db,'SELECT revision FROM core_project_groups WHERE group_id=?',[$g])===2,'group deletion audit and revision');
au_check(au_count($db,'SELECT count(*) FROM core_workspace_grants WHERE account_id=2')===0&&au_count($db,'SELECT count(*) FROM core_operation_events WHERE subject=? AND kind=\'file.account.removed\' AND actor_id=1',[$w])===1&&au_count($db,'SELECT revision FROM core_workspaces WHERE workspace_id=?',[$w])===2,'resource grant deletion audit and revision');
au_check(au_count($db,'SELECT count(*) FROM core_workspace_nodes WHERE workspace_id=?',[$w])===1,'shared resource retained');
au_check(cms_account_session_lookup($db,$otherToken,$origin,$now)===['id'=>3],'other account session retained');
au_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo 'PASS: '.$n.' common account session, lifecycle, ACL revocation and rollback checks'.($bridge?' (SQLite bridge).':'.')."\n";
