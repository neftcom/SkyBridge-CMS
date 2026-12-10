<?php
// SPDX-License-Identifier: MIT
if (PHP_SAPI!=='cli') exit(2);
$root=dirname(__DIR__);define('DR',sys_get_temp_dir().'/cms-media-purge-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);mkdir(DR.'/templates/site',0700,true);
register_shutdown_function(static function(): void {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}rmdir(DR);
});
require_once $root.'/system/storage/media-trash-purge.php';
require_once __DIR__.'/media-record-fixture.php';
if (!cms_sqlite_supported(cms_sqlite_version())) {fwrite(STDERR,"BLOCKED: target PDO_SQLITE required.\n");exit(1);}
$db=fixture_media_database(DR);$n=0;
function pt_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function pt_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){pt_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
foreach([1,2] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'u'.$i,'u'.$i.'@example.test','fixture']);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)');
$review=static fn(array $sel=['all'],int $actor=1)=>cms_transaction($db,static fn(PDO $db)=>cms_media_trash_purge_plan_inside($db,$actor,DR,$sel));
$trash=static function(string $id)use($db): void {cms_transaction($db,static function(PDO $db)use($id): void {
    $trail=cms_media_record_lineage($db,$id);$row=end($trail);cms_media_record_trash_inside($db,$id,(int)$row['revision'],false);
});};
$token=static fn(string $id)=>cms_transaction($db,static fn(PDO $db)=>cms_media_trash_token(cms_media_trash_entry($db,$id)));
$counts=static fn()=>[(int)$db->query('SELECT count(*) FROM core_workspace_nodes')->fetchColumn(),
    (int)$db->query('SELECT count(*) FROM core_workspace_versions')->fetchColumn(),(int)$db->query('SELECT count(*) FROM core_file_payloads')->fetchColumn()];
pt_check(cms_media_trash_purge_summary($review())['state']==='EMPTY','empty trash review');
$a=fixture_media($db,'library/a.txt','shared');$b=fixture_media($db,'library/folder/b.txt','shared');
fixture_media_replace($db,$b['address'],'unique');
$c=fixture_media($db,'kept.txt','shared');
$private=str_repeat('a',32);
cms_transaction($db,static function(PDO $db)use($private): void {
    cms_query($db,'INSERT INTO core_workspaces(workspace_id,owner_account_id,created_at) VALUES(?,1,1)',[$private]);
    $id=cms_file_record_insert_inside($db,$private,'','private.txt','file');
    cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id) VALUES(?,?)',[$private,$id]);
    cms_file_record_write_inside($db,$private,$id,1,1,fixture_media_source('shared',true),'text/plain',1000);
});
$folder=cms_transaction($db,static fn(PDO $db)=>cms_media_record_by_path($db,'library/folder')['node_id']);
$trash($a['node_id']);$trash($folder);$before=$counts();
$plan=$review();$summary=cms_media_trash_purge_summary($plan);
pt_check($plan['ready']&&$summary['counts']===['roots'=>2,'nodes'=>3,'files'=>2,'versions'=>3,'logical_bytes'=>18,
    'unique_payloads'=>2,'unique_bytes'=>12,'shared_payloads'=>1,'releasable_payloads'=>1,'releasable_bytes'=>6],'full versions and shared payload accounting');
pt_check($counts()===$before&&$summary['filesystem_reclaimed_bytes']===null,'review is read only and makes no filesystem claim');
pt_reject(fn()=>$review(['all'],2));pt_reject(fn()=>$review([$token($a['node_id']),$token($a['node_id'])]));
$single=$review([$token($a['node_id'])]);pt_check($single['counts']['releasable_bytes']===0&&$single['stamp']!==$plan['stamp'],'single shared file releases no unique bytes');
$source=DR.'/templates/site/view.php';file_put_contents($source,'<a href="'.cms_media_url($b['address']).'">reference</a>');
$blocked=$review();pt_check(!$blocked['ready']&&$blocked['blockers']['referenced_addresses']>0,'fresh deployed reference blocks purge');
pt_reject(fn()=>cms_media_trash_purge_apply($db,1,DR,['all'],$plan['stamp']));
unlink($source);
file_put_contents($source,'<a href="/files/library/folder/b.txt">legacy</a>');
pt_check(!$review()['ready'],'legacy path is checked');unlink($source);
$big=DR.'/templates/site/big.html';$fp=fopen($big,'wb');ftruncate($fp,16*1024*1024+1);fclose($fp);
pt_check($review()['blockers']['scan_errors']>0&&!$review()['ready'],'incomplete scan blocks removal');unlink($big);
require_once $root.'/system/core/document-prepare-job.php';
// Reserve a legitimate preparation while live, then hide its source.
$pdf=fixture_media($db,'queued.pdf','fixture PDF bytes');
$prepared=cms_transaction($db,static fn(PDO $db)=>cms_document_prepare_live_inside($db,1,$pdf['address'])['source']);
$job=cms_document_prepare_enqueue($db,1,str_repeat('b',32),['schema'=>1,'source'=>$prepared,'page_count'=>1,'ranges'=>[[1,1]]],time());
$trash($pdf['node_id']);
pt_check($review()['blockers']['active_document_jobs']===1,'queued document source blocks purge');
cms_document_prepare_control($db,1,$job['job_id'],$job['revision'],time(),'cancel');
pt_check($review()['blockers']['active_document_jobs']===0,'cancelled job does not block purge');
$restoreToken=$token($pdf['node_id']);
cms_transaction($db,static fn(PDO $db)=>cms_media_trash_restore_inside($db,1,[$restoreToken]));
pt_check($review()['stamp']===$plan['stamp'],'unrelated restored source does not change reviewed selection');
$stamp=$plan['stamp'];$v=(int)$db->query('PRAGMA data_version')->fetchColumn();
$db->exec("CREATE TEMP TRIGGER fixture_fail_purge BEFORE DELETE ON core_workspace_nodes WHEN OLD.node_id='".$folder."' BEGIN SELECT RAISE(ABORT,'fixture rollback'); END");
$old=$counts();pt_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_media_trash_purge_commit_inside($db,1,DR,['all'],$stamp,$v)));
$db->exec('DROP TRIGGER fixture_fail_purge');pt_check($counts()===$old&&$review()['stamp']===$stamp,'failure rolls back entire subtree and payload release');
$extra=fixture_media($db,'new.txt','new trash');$trash($extra['node_id']);
pt_reject(fn()=>cms_media_trash_purge_apply($db,1,DR,['all'],$stamp));
$extraToken=$token($extra['node_id']);
cms_transaction($db,static fn(PDO $db)=>cms_media_trash_restore_inside($db,1,[$extraToken]));
pt_check($review()['stamp']===$stamp,'fresh review unchanged after removing unrelated trash root');
$result=cms_media_trash_purge_apply($db,1,DR,['all'],$stamp);
pt_check($result['state']==='PURGED'&&$result['counts']===$summary['counts']&&$review()['counts']['roots']===0,'explicit checkpointed purge completes');
$path=DR.'/data/private/core-backups/'.$result['checkpoint']['file'];
pt_check(is_file($path)&&hash_file('sha256',$path)===$result['checkpoint']['sha256'],'verified retained checkpoint');
$copy=cms_db_connect($path,true);
pt_check(cms_transaction($copy,static fn(PDO $db)=>cms_media_trash_purge_inventory_inside($db,1,['all']))['inventory_sha256']===$plan['inventory_sha256'],'recovery image contains original trash');
$copy=null;
pt_check(fixture_media_read($db,$c['address'])==='shared'&&cms_query($db,'SELECT bytes FROM core_file_payloads WHERE sha256=?',[hash('sha256','shared')])->fetchColumn()!==false,'shared bytes and live file preserved');
pt_check(cms_query($db,'SELECT bytes FROM core_file_payloads WHERE sha256=?',[hash('sha256','unique')])->fetchColumn()===false,'last-reference payload removed');
pt_check($db->query('PRAGMA foreign_key_check')->fetchAll()===[],'foreign keys intact');
pt_reject(fn()=>cms_media_trash_purge_apply($db,1,DR,['all'],$stamp));
echo "PASS: $n checkpointed media trash purge, references, deduplication and rollback checks.\n";
