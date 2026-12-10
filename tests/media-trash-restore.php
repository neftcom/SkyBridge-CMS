<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
$root=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-media-trash-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function(): void {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}rmdir(DR);
});
require_once $root.'/system/storage/media-trash.php';
require_once __DIR__.'/media-record-fixture.php';
$n=0;
function tr_check(bool $ok,string $label): void {global $n;if(!$ok) throw new LogicException($label);++$n;}
function tr_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException|PDOException $e){tr_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
tr_reject(fn()=>sps_trash_entries());tr_reject(fn()=>sps_usage_report(DR));
tr_check(!cms_db_exists(),'unavailable database not created by read-only checks');
if(($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {
    if(!cms_sqlite_supported(cms_sqlite_version())) {fwrite(STDERR,"BLOCKED: target PDO_SQLITE required.\n");exit(1);}
    $db=fixture_media_database(DR);
}
foreach([1,2] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'u'.$i,'u'.$i.'@example.test','fixture']);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)');
$a=fixture_media($db,'library/a.txt','shared content');$b=fixture_media($db,'library/b.txt','shared content');
$parent=cms_transaction($db,static fn(PDO $db)=>cms_media_record_by_path($db,'library'));
$entry=static fn(string $id)=>cms_transaction($db,static fn(PDO $db)=>cms_media_trash_entry($db,$id));
$token=static fn(string $id)=>cms_media_trash_token($entry($id));
$trash=static function(string $id)use($db): void {cms_transaction($db,static function(PDO $db)use($id): void {
    $trail=cms_media_record_lineage($db,$id);$row=end($trail);cms_media_record_trash_inside($db,$id,(int)$row['revision'],false);
});};
$list=static fn()=>cms_transaction($db,'cms_media_trash_entries_inside')['entries'];
$restore=static fn(array $tokens,int $actor=1)=>cms_transaction($db,static fn(PDO $db)=>cms_media_trash_restore_inside($db,$actor,$tokens));
$live=static fn(string $address)=>cms_transaction($db,static fn(PDO $db)=>cms_media_record_by_address($db,$address));
$counts=static fn()=>[(int)$db->query('SELECT count(*) FROM core_workspace_versions')->fetchColumn(),(int)$db->query('SELECT count(*) FROM core_file_payloads')->fetchColumn()];
$original=$counts();
$trash($a['node_id']);$trash($b['node_id']);$ta=$token($a['node_id']);$tb=$token($b['node_id']);
tr_check(count($list())===2&&$live($a['address'])===null&&$live($b['address'])===null,'two independent trash roots');
foreach([[],[$ta,$ta],[$ta,'bad'],['x'=>$ta],[['bad']]] as $bad) tr_reject(fn()=>$restore($bad));
tr_reject(fn()=>$restore([$ta,$tb],2));tr_check(count($list())===2,'non-owner cannot restore');
cms_query($db,'UPDATE core_accounts SET banned_until=? WHERE id=1',[time()+3600]);
tr_reject(fn()=>$restore([$ta,$tb]));
cms_query($db,'UPDATE core_accounts SET banned_until=0 WHERE id=1');
$conflict=fixture_media($db,'library/b.txt','replacement');
tr_reject(fn()=>$restore([$ta,$tb]));
tr_check($live($a['address'])===null&&$live($b['address'])===null&&fixture_media_read($db,$conflict['address'])==='replacement','destination collision rolls back entire selection');
$trash($conflict['node_id']);$tc=$token($conflict['node_id']);
tr_reject(fn()=>$restore([$tb,$tc]));tr_check(count($list())===3,'two deleted versions of a name cannot both be restored');
cms_transaction($db,static fn(PDO $db)=>cms_media_record_move_inside($db,$parent['node_id'],(int)$parent['revision'],'','renamed'));
tr_reject(fn()=>$restore([$ta,$tb]));tr_check(count($list())===3,'ancestor rename invalidates reviewed paths');
$ta=$token($a['node_id']);$tb=$token($b['node_id']);
$db->exec("CREATE TEMP TRIGGER fixture_fail_trash BEFORE UPDATE OF deleted_at ON core_workspace_nodes WHEN OLD.node_id='".$b['node_id']."' AND NEW.deleted_at IS NULL BEGIN SELECT RAISE(ABORT,'fixture rollback'); END");
tr_reject(fn()=>$restore([$ta,$tb]));$db->exec('DROP TRIGGER fixture_fail_trash');
tr_check($live($a['address'])===null&&$live($b['address'])===null,'second write failure rolls back first write');
tr_check($restore([$ta,$tb])===['renamed/a.txt','renamed/b.txt'],'reviewed batch restored');
tr_check(fixture_media_read($db,$a['address'])==='shared content'&&fixture_media_read($db,$b['address'])==='shared content','original addresses and bytes preserved');
tr_check($counts()===[$original[0]+1,$original[1]+1],'restore creates no versions or payload copies');
tr_reject(fn()=>$restore([$ta]));
$trash($a['node_id']);$fresh=$token($a['node_id']);tr_reject(fn()=>$restore([$ta]));tr_check($fresh!==$ta,'second deletion has a new review identity');
$folder=fixture_media($db,'nested/folder/c.txt','nested');$child=fixture_media($db,'nested/folder/d.txt','child');
$folderId=cms_transaction($db,static fn(PDO $db)=>cms_media_record_by_path($db,'nested/folder')['node_id']);
$trash($child['node_id']);$childToken=$token($child['node_id']);$trash($folderId);
$roots=array_column($list(),'id');
tr_check(in_array($folderId,$roots,true)&&!in_array($child['node_id'],$roots,true),'hidden deleted descendant not independently listed');
$folderToken=$token($folderId);tr_reject(fn()=>$restore([$folderToken,$childToken]));
tr_check($restore([$folderToken])===['nested/folder']&&$live($folder['address'])!==null&&$live($child['address'])===null,'folder restoration preserves independent child deletion');
tr_check($restore([$token($child['node_id'])])===['nested/folder/d.txt']&&fixture_media_read($db,$child['address'])==='child','child can be reviewed and restored afterwards');
tr_check($db->query('PRAGMA foreign_key_check')->fetchAll()===[],'foreign keys intact');
echo "PASS: $n media trash reviewed batch, authorization, conflicts and rollback checks.\n";
