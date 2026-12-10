<?php
// Exercise the real submission adapter and CLI inspection-to-raster handoff.
if (PHP_SAPI!=='cli') exit(2);
$root=dirname(__DIR__);define('DR',sys_get_temp_dir().'/cms-document-inspect-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function(){
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return $id==='file_manager';}
}
require $root.'/system/core/blocks.php';
require $root.'/system/core/document-prepare-actions.php';
require $root.'/system/core/document-inspect-worker.php';
require __DIR__.'/media-record-fixture.php';
require __DIR__.'/pdf-fixture.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {
    if (!cms_sqlite_supported(cms_sqlite_version())) {fwrite(STDERR,"BLOCKED: target PDO_SQLITE required.\n");exit(1);}
    $db=fixture_media_database(DR);
}
$n=0;function di_check(bool $ok,string $why): void {global $n;if (!$ok) throw new LogicException($why);++$n;}
function di_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){di_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
di_check(cms_document_inspect_selection(' 3, 1-2, 2 ')==='1-3'&&cms_document_inspect_selection(' all ')==='all','canonical ranges');
foreach([null,[],true,'','0','2-1','1,all','2147483648',str_repeat('1,',32769)] as $bad) di_reject(fn()=>cms_document_inspect_selection($bad));
if (!cms_pdf_info_binary()||!function_exists('proc_open')) {fwrite(STDERR,"BLOCKED: pdfinfo and CLI proc_open required.\n");exit(1);}
foreach([1,2] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'u'.$i,'u'.$i.'@example.test','fixture']);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)');
$bytes=cms_test_pdf_fixture();$file=fixture_media($db,'documents/source.pdf',$bytes);$address=$file['address'];$url=cms_media_url($address);
$base=['csrf'=>'fixture','action'=>'submit','source'=>$url,'selection'=>'all','request_key'=>str_repeat('a',32)];
$submit=static fn(array $post,int $actor=1)=>cms_document_prepare_admin_action($db,$actor,$post,time()-2);
$new=static fn(string $key,string $selection='all')=>$submit(array_replace($base,['request_key'=>str_repeat($key,32),'selection'=>$selection]));
$get=static fn(string $id)=>cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$id])->fetch();
$claim=static fn(?int $now=null,int $lease=60)=>cms_transaction($db,static fn(PDO $db)=>cms_scheduler_claim($db,$now??time(),$lease));
$run=static fn(array $c)=>cms_scheduler_run_claim($db,$c['job_id'],$c['lease_token']);
$control=static fn(array $row,string $action,int $actor=1)=>cms_document_prepare_admin_action($db,$actor,['csrf'=>'fixture','action'=>$action,'job'=>$row['job_id'],'revision'=>(string)$row['revision']],time());
$count=static fn(string $op=CMS_DOCUMENT_PREPARE_OPERATION)=>(int)cms_query($db,'SELECT count(*) FROM core_scheduled_operations WHERE operation=?',[$op])->fetchColumn();
foreach([null,[],"https://example.test$url",$url.'?x=1','/files/../'.$address,'/files/'.str_repeat('a',32).'.png','/files/%'.dechex(ord($address[0])).substr($address,1)] as $bad) di_reject(fn()=>$submit(array_replace($base,['source'=>$bad])));
foreach(['page_count','plan','actor','provider','command','path'] as $k) di_reject(fn()=>$submit($base+[$k=>'untrusted']));
foreach([null,[],str_repeat('A',32),str_repeat('a',31)] as $bad) di_reject(fn()=>$submit(array_replace($base,['request_key'=>$bad])));
di_reject(fn()=>$submit($base,2));
$j=$submit($base);$id=$j['job_id'];$row=$get($id);$input=cms_document_inspect_row_input($row);
di_check($j['created']&&$j['operation']===CMS_DOCUMENT_INSPECT_OPERATION&&$j['state']==='queued','browser reserves only inspection');
di_check($input['selection']==='all'&&$input['source']['sha256']===hash('sha256',$bytes)&&!isset($input['page_count']),'source pinned; actual count not yet known');
di_check($count()===0&&!glob(DR.'/data/temp/media-projection/*')&&!is_dir(sps_derived_cache_dir(DR,'pdf-raster')),'no processing during submission');
$again=$submit($base);di_check(!$again['created']&&$again['job_id']===$id,'same submission is idempotent');
di_reject(fn()=>$submit(array_replace($base,['selection'=>'1'])));
di_check(cms_scheduler_list($db,1)===[],'hidden from ordinary scheduler');
require_once $root.'/system/core/scheduler-analysis.php';
di_check(cms_transaction($db,static fn(PDO $db)=>cms_scheduler_metadata_rows($db,1,[$id]))===[],'hidden even from direct AI task selector');
di_reject(fn()=>cms_scheduler_definition(CMS_DOCUMENT_INSPECT_OPERATION,$input));
di_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_scheduler_control($db,1,$id,(int)$row['revision'],time(),'cancel')));
$list=cms_document_prepare_list($db,1);di_check(count($list['items'])===1&&$list['items'][0]['stage']==='inspect'&&$list['items'][0]['child_job_id']===null,'owner inspection list');
$c=$claim();di_check($c['job_id']===$id&&$run($c)==='completed','real CLI pdfinfo dispatch');
$parent=$get($id);$receipt=json_decode($parent['last_result_json'],true,16,JSON_THROW_ON_ERROR);$child=$get($receipt['child_job_id']);
di_check($receipt===cms_document_inspect_result(null,$child['job_id'],1)&&$parent['state']==='completed','parent receipt and actual page count');
di_check($child['state']==='queued'&&cms_document_prepare_row_plan($child)===['schema'=>1,'source'=>$input['source'],'page_count'=>1,'ranges'=>[[1,1]]],'verified child plan');
di_check($run($c)==='stale'&&$count()===1&&!glob(DR.'/data/temp/media-projection/*'),'replay creates no child and releases projection');
$list=cms_document_prepare_list($db,1);di_check(count($list['items'])===2&&count(array_filter($list['items'],static fn($x)=>($x['child_job_id']??null)===$child['job_id']))===1,'parent and child visible');
$control($child,'cancel');
// Page range validation happens against the actual PDF, not a supplied count.
$j=$new('b','2');$c=$claim();di_check($c['job_id']===$j['job_id']&&$run($c)==='denied','actual out-of-range selection rejected');
di_check(json_decode($get($j['job_id'])['last_result_json'],true)===cms_document_inspect_result('invalid-selection')&&$count()===1,'no child on invalid selection');
// Pause and resume an inspection; cancellation during local I/O prevents handoff.
$j=$new('c');$c=$claim();$pause=$control($c,'pause');di_check($pause['state']==='paused'&&$run($c)==='stale','pause revokes inspection lease');
$resume=$control($pause,'resume');di_check($resume['state']==='queued','resume inspection');$c=$claim();
$cancelDuring=static function(string $path)use($db,$control,$c){di_check(!$db->inTransaction()&&is_file($path),'pdfinfo outside transaction');$control($c,'cancel');return 1;};
di_check(cms_document_inspect_run_claim($db,$c['job_id'],$c['lease_token'],$cancelDuring)==='stale'&&$get($c['job_id'])['state']==='cancelled'&&$count()===1,'cancelled inspection cannot hand off');
// Reclaim an expired lease. Only the current worker can commit a child.
$j=$new('d');$baseTime=time();$old=$claim($baseTime,1);$fresh=$claim($baseTime+2,60);$clock=static fn()=>$baseTime+2;
di_check(cms_document_inspect_run_claim($db,$old['job_id'],$old['lease_token'],null,$clock)==='stale','old lease refused');
di_check(cms_document_inspect_run_claim($db,$fresh['job_id'],$fresh['lease_token'],null,$clock)==='completed'&&$count()===2,'current lease creates one child');
$newChild=$get(json_decode($get($j['job_id'])['last_result_json'],true)['child_job_id']);$control($newChild,'cancel');
// Changing source bytes or version before or during inspection denies it.
$j=$new('e');$c=$claim();fixture_media_replace($db,$address,$bytes);
di_check($run($c)==='denied'&&json_decode($get($j['job_id'])['last_result_json'],true)['issue']==='changed','stale source before inspection');
$j=$new('f');$c=$claim();$change=static function(string $path)use($db,$address,$bytes){fixture_media_replace($db,$address,$bytes);return 1;};
di_check(cms_document_inspect_run_claim($db,$c['job_id'],$c['lease_token'],$change)==='denied'&&$count()===2,'changed source during inspection cannot hand off');
$j=$new('1');$c=$claim();cms_query($db,'UPDATE core_accounts SET banned_until=? WHERE id=1',[time()+3600]);
di_check($run($c)==='denied'&&$count()===2,'owner revoked');cms_query($db,'UPDATE core_accounts SET banned_until=0 WHERE id=1');
// Simulate failure after child insert by forcing parent completion to fail.
$j=$new('2');$c=$claim();$db->exec("CREATE TEMP TRIGGER fixture_fail_inspection BEFORE UPDATE OF state ON core_scheduled_operations WHEN NEW.operation='document.pdf.inspect' AND NEW.state='completed' BEGIN SELECT RAISE(ABORT,'fixture rollback'); END");
try {$run($c);throw new LogicException('Expected failed handoff');}catch(PDOException) {di_check(true,'parent commit failure surfaced');}
$db->exec('DROP TRIGGER fixture_fail_inspection');
di_check($count()===2&&$get($j['job_id'])['state']==='leased','child reservation rolled back with parent');
di_check($run($c)==='completed'&&$count()===3,'safe re-execution creates one child after rollback');
di_check(fixture_media_read($db,$address)===$bytes&&!glob(DR.'/data/temp/media-projection/*')&&!is_dir(sps_derived_cache_dir(DR,'pdf-raster')),'no raster or modification during inspection');
di_check((int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn()===0,'no publication');
di_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n document inspection, owner submission, real pdfinfo and atomic scheduler handoff checks.\n";
