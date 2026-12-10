<?php
if (PHP_SAPI!=='cli') exit(2);
$root=dirname(__DIR__);define('DR',sys_get_temp_dir().'/cms-document-prepare-'.bin2hex(random_bytes(12)));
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
require $root.'/system/core/document-prepare-worker.php';
require __DIR__.'/media-record-fixture.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {
    if (!cms_sqlite_supported(cms_sqlite_version())) {fwrite(STDERR,"BLOCKED: target PDO_SQLITE required.\n");exit(1);}
    $db=fixture_media_database(DR);
}
$n=0;function dp_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function dp_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){dp_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
function dp_pdf_fixture(): string {
    $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R 4 0 R 5 0 R 6 0 R] /Count 4 >>'];
    foreach(['72 144','144 72','72 72','144 144'] as $size) $objects[]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.$size.'] /Resources << >> >>';
    $pdf="%PDF-1.4\n";$offsets=[];
    foreach($objects as $i=>$object) {$offsets[]=strlen($pdf);$num=$i+1;$pdf.="$num 0 obj\n$object\nendobj\n";}
    $xref=strlen($pdf);$pdf.="xref\n0 7\n0000000000 65535 f \n";
    foreach($offsets as $o) $pdf.=sprintf("%010d 00000 n \n",$o);
    return $pdf."trailer\n<< /Size 7 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}
$all=cms_pdf_page_ranges('all',2147483647);
dp_check($all===[[1,2147483647]]&&cms_pdf_page_ranges_total($all)===2147483647&&cms_pdf_page_ranges_at($all,2147483646)===2147483647,'large range is compact');
dp_check(cms_pdf_page_ranges(' 4, 1-2, 2, 3 ',4)===[[1,4]],'ordered and merged');
$selection=cms_pdf_page_ranges('4,1-2',4);
dp_check($selection===[[1,2],[4,4]]&&cms_pdf_page_ranges_total($selection)===3,'disjoint selection');
dp_check(array_map(static fn($i)=>cms_pdf_page_ranges_at($selection,$i),[0,1,2,3])===[1,2,4,null],'ordered page cursor');
dp_check(cms_pdf_page_ranges_remaining($selection,1)===[[2,2],[4,4]]&&cms_pdf_page_ranges_remaining($selection,3)===[],'remaining suffix without expansion');
foreach(['','0','01','2-1','1-5','1,,2','1e2','1.5','-1','1-','all,2',str_repeat('1,',32769)] as $bad) dp_reject(fn()=>cms_pdf_page_ranges($bad,4));
foreach([[],[[1,2],[3,4]],[[2,2],[1,1]],[[1,2],[2,4]],[[1,5]],[['1',2]],[[1,2,3]]] as $bad) dp_reject(fn()=>cms_pdf_page_ranges_validate($bad,4));
dp_reject(fn()=>cms_pdf_page_ranges_at($selection,-1));
if (!cms_pdf_info_binary()||!cms_pdf_raster_binary()||!function_exists('proc_open')) {fwrite(STDERR,"BLOCKED: Poppler pdfinfo/pdftoppm and CLI proc_open required.\n");exit(1);}
foreach([1,2] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'u'.$i,'u'.$i.'@example.test','fixture']);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)');
$bytes=dp_pdf_fixture();$file=fixture_media($db,'documents/source.pdf',$bytes);$address=$file['address'];
$plan=cms_document_prepare_plan($db,1,DR,$address,'4,1-2');
dp_check($plan['page_count']===4&&$plan['ranges']===$selection&&$plan['source']['sha256']===hash('sha256',$bytes),'actual PDF count and verified identity');
dp_check(!glob(DR.'/data/temp/media-projection/*'),'count projection released');
dp_reject(fn()=>cms_document_prepare_plan($db,2,DR,$address,'all'));
dp_reject(fn()=>cms_document_prepare_plan($db,1,DR,$address,'5'));
$invalid=fixture_media($db,'documents/invalid.pdf','not a PDF');dp_reject(fn()=>cms_document_prepare_plan($db,1,DR,$invalid['address'],'all'));
$desc=cms_transaction($db,static fn(PDO $db)=>cms_document_prepare_authorize_inside($db,1,$plan)['descriptor']);
$now=time()-2;$key=str_repeat('a',32);
$enqueue=static fn(array $p,string $k,int $actor=1)=>cms_document_prepare_enqueue($db,$actor,$k,$p,time()-2);
$job=$enqueue($plan,$key);$id=$job['job_id'];
dp_check($job['created']&&$job['state']==='queued'&&$job['progress']['next_page']===1&&$job['progress']['total']===3,'common scheduler reservation');
$again=$enqueue($plan,$key);dp_check(!$again['created']&&$again['job_id']===$id,'idempotent submission');
dp_reject(fn()=>$enqueue(array_replace($plan,['ranges'=>[[1,1]]]),$key));
dp_reject(fn()=>$enqueue($plan,str_repeat('b',32),2));
dp_reject(fn()=>cms_document_prepare_list($db,2));
dp_reject(fn()=>cms_scheduler_definition(CMS_DOCUMENT_PREPARE_OPERATION,$plan));
dp_check(!isset(cms_core_api_definitions()[CMS_DOCUMENT_PREPARE_OPERATION]),'not an exposed account or AI operation');
require_once $root.'/system/core/scheduler-analysis.php';
dp_check(cms_scheduler_list($db,1)===[]&&cms_transaction($db,static fn(PDO $db)=>cms_scheduler_metadata_rows($db,1))===[],'internal preparation absent from account and AI listings');
$read=static fn(string $id)=>cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$id])->fetch();
$progress=static fn(string $id)=>cms_document_prepare_row_progress($read($id),cms_document_prepare_row_plan($read($id)));
$claim=static function(string $id,?int $now=null,int $lease=60)use($db):array {
    $r=cms_transaction($db,static fn(PDO $db)=>cms_scheduler_claim($db,$now??time(),$lease));
    dp_check($r!==null&&$r['job_id']===$id,'common scheduler claim');return $r;
};
$run=static fn(array $claim)=>cms_scheduler_run_claim($db,$claim['job_id'],$claim['lease_token']);
$c=$claim($id);dp_check($run($c)==='yielded','one local page yields');
dp_check($progress($id)===cms_document_prepare_progress($plan,1),'first page durable progress');
dp_check(cms_pdf_raster_cached(DR,$desc,1)!==null&&cms_pdf_raster_cached(DR,$desc,2)===null,'only selected current step rendered');
dp_check($run($c)==='stale','old lease cannot repeat advancement');
$c=$claim($id);$paused=cms_document_prepare_control($db,1,$id,(int)$c['revision'],time(),'pause');
dp_check($paused['state']==='paused'&&$run($c)==='stale','pause revokes lease');
dp_reject(fn()=>cms_document_prepare_control($db,2,$id,$paused['revision'],time(),'resume'));
$resumed=cms_document_prepare_control($db,1,$id,$paused['revision'],time(),'resume');dp_check($resumed['state']==='queued'&&$progress($id)['ready']===1,'resume retains page cursor');
$c=$claim($id);dp_check($run($c)==='yielded'&&$progress($id)['next_page']===4,'next selected page, skip unselected');
$c=$claim($id);dp_check($run($c)==='completed'&&$progress($id)===cms_document_prepare_progress($plan,3),'all selected pages complete');
dp_check(cms_pdf_raster_cached(DR,$desc,3)===null&&cms_pdf_raster_cached(DR,$desc,4)!==null,'unselected page not rendered');
$r1=cms_pdf_raster_cached(DR,$desc,1)['info'];$r2=cms_pdf_raster_cached(DR,$desc,2)['info'];
dp_check($r1['width']===900&&$r1['height']===1800&&$r2['width']===1800&&$r2['height']===900,'real distinct PDF pages rendered');
dp_check(fixture_media_read($db,$address)===$bytes&&!glob(DR.'/data/temp/media-projection/*'),'original unchanged and projections released');
$listed=cms_document_prepare_list($db,1);dp_check(count($listed['items'])===1&&!$listed['more']&&$listed['items'][0]['progress']['ready']===3,'owner job list');
dp_check((int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE subject=? AND kind='scheduler.yielded'",[$id])->fetchColumn()===2,'shared journal yields');
require __DIR__.'/document-vision-batch-plan-fixture.php';
// A lease lost during I/O cannot write progress, even if a derivative exists.
$single=array_replace($plan,['ranges'=>[[1,1]]]);$job=$enqueue($single,str_repeat('c',32));$id=$job['job_id'];$c=$claim($id);
$cancelDuring=static function($site,$address,$page,$resolve,$current)use($db,$c,$id){
    dp_check(!$db->inTransaction()&&$resolve(false)!==null,'local I/O outside transaction');
    cms_document_prepare_control($db,1,$id,(int)$c['revision'],time(),'cancel');return 'ready';
};
dp_check(cms_document_prepare_run_claim($db,$id,$c['lease_token'],$cancelDuring)==='stale'&&$read($id)['state']==='cancelled'&&$progress($id)['ready']===0,'cancel while running never advances');
// Cache lock contention is retryable; invalid rendering stops at its page.
$job=$enqueue($single,str_repeat('d',32));$id=$job['job_id'];$c=$claim($id);
dp_check(cms_document_prepare_run_claim($db,$id,$c['lease_token'],static fn()=>'busy')==='retry'&&$progress($id)['ready']===0&&$progress($id)['issue']==='busy','busy retry retains cursor');
$row=$read($id);$cancel=cms_document_prepare_control($db,1,$id,(int)$row['revision'],time(),'cancel');dp_check($cancel['state']==='cancelled','retry can be cancelled');
$job=$enqueue(array_replace($plan,['ranges'=>[[3,3]]]),str_repeat('e',32));$id=$job['job_id'];$c=$claim($id);
dp_check(cms_document_prepare_run_claim($db,$id,$c['lease_token'],static fn()=>'ready')==='denied'&&$progress($id)['issue']==='failed'&&$progress($id)['next_page']===3,'missing raster cannot claim readiness');
$failed=$read($id);$retry=cms_document_prepare_retry($db,1,$id,(int)$failed['revision'],str_repeat('5',32),time()-2);
dp_check($retry['created']&&$retry['plan']['ranges']===[[3,3]]&&$retry['job_id']!==$id&&$read($id)['state']==='denied','explicit retry has independent receipt');
$retryId=$retry['job_id'];$same=cms_document_prepare_retry($db,1,$id,(int)$failed['revision'],str_repeat('5',32),time()-2);
dp_check(!$same['created']&&$same['job_id']===$retryId,'idempotent explicit retry');
dp_reject(fn()=>cms_document_prepare_retry($db,2,$id,(int)$failed['revision'],str_repeat('6',32),time()-2));
dp_reject(fn()=>cms_document_prepare_retry($db,1,$id,(int)$failed['revision']-1,str_repeat('6',32),time()-2));
$c=$claim($retryId);dp_check($run($c)==='completed'&&$progress($retryId)['ready']===1,'explicit retry renders the failed page');
// Stop after a previously completed page and retry only the unprocessed suffix.
$batch=$enqueue($plan,str_repeat('7',32));$id=$batch['job_id'];$c=$claim($id);
dp_check($run($c)==='yielded','retained first step');$c=$claim($id);
dp_check(cms_document_prepare_run_claim($db,$id,$c['lease_token'],static fn()=>'failed')==='denied'&&$progress($id)['ready']===1,'failure preserves completed prefix');
$row=$read($id);$suffix=cms_document_prepare_retry($db,1,$id,(int)$row['revision'],str_repeat('8',32),time()-2);
dp_check($suffix['plan']['ranges']===[[2,2],[4,4]]&&$suffix['progress']['total']===2,'retry includes only unfinished pages');
$c=$claim($suffix['job_id']);dp_check($run($c)==='yielded','suffix first page');$c=$claim($suffix['job_id']);dp_check($run($c)==='completed','suffix completed');
// Recover an expired lease without repeating already committed progress.
$job=$enqueue($plan,str_repeat('f',32));$id=$job['job_id'];$c=$claim($id);
dp_check($run($c)==='yielded','first step uses valid cache');
$base=time();$old=$claim($id,$base,1);$fresh=$claim($id,$base+2,60);
dp_check($old['lease_token']!==$fresh['lease_token'],'expired lease has new token');
$clock=static fn()=>$base+2;
dp_check(cms_document_prepare_run_claim($db,$id,$old['lease_token'],null,$clock)==='stale','expired worker rejected');
dp_check(cms_document_prepare_run_claim($db,$id,$fresh['lease_token'],null,$clock)==='yielded'&&$progress($id)['ready']===2,'new lease resumes exact cursor');
$last=$claim($id,$base+2,60);dp_check(cms_document_prepare_run_claim($db,$id,$last['lease_token'],null,$clock)==='completed','recovered batch completes');
// A source replacement and permission change invalidate pending work.
$job=$enqueue($single,str_repeat('1',32));$id=$job['job_id'];$c=$claim($id);
fixture_media_replace($db,$address,$bytes);dp_check($run($c)==='denied'&&$progress($id)['issue']==='changed','source replacement denies old plan');
dp_reject(fn()=>$visionCheck($visionPlan,$visionAccess)); // source revision has changed since preview
dp_reject(fn()=>$enqueue($single,str_repeat('2',32)));
$row=$read($id);dp_reject(fn()=>cms_document_prepare_retry($db,1,$id,(int)$row['revision'],str_repeat('9',32),time()-2));
$plan2=cms_document_prepare_plan($db,1,DR,$address,'1');$job=$enqueue($plan2,str_repeat('3',32));$id=$job['job_id'];$c=$claim($id);
cms_query($db,'UPDATE core_accounts SET banned_until=? WHERE id=1',[time()+3600]);
dp_check($run($c)==='denied'&&$progress($id)['ready']===0,'revoked owner cannot prepare pages');
cms_query($db,'UPDATE core_accounts SET banned_until=0 WHERE id=1');
$job=$enqueue($plan2,str_repeat('4',32));$id=$job['job_id'];$c=$claim($id);$paused=cms_document_prepare_control($db,1,$id,(int)$c['revision'],time(),'pause');
fixture_media_replace($db,$address,$bytes);dp_reject(fn()=>cms_document_prepare_control($db,1,$id,$paused['revision'],time(),'resume'));
dp_check(cms_document_prepare_control($db,1,$id,$paused['revision'],time(),'cancel')['state']==='cancelled','stale paused job may be cancelled');
dp_check((int)cms_query($db,'SELECT count(*) FROM core_content_entries')->fetchColumn()===0&&(int)cms_query($db,'SELECT count(*) FROM core_content_import_receipts')->fetchColumn()===0,'preparation creates no publication or import');
dp_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n local document preparation, real Poppler, scheduler lease, progress and authorization checks.\n";
