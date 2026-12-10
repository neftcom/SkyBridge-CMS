<?php
// Exercise the exact owner POST adapter, shared scheduler transitions and
// source verification. No browser, external provider or worker required.
if (PHP_SAPI!=='cli') exit(2);
$root=dirname(__DIR__);define('DR',sys_get_temp_dir().'/cms-document-control-'.bin2hex(random_bytes(12)));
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
require __DIR__.'/media-record-fixture.php';
require __DIR__.'/pdf-fixture.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {
    if (!cms_sqlite_supported(cms_sqlite_version())) {fwrite(STDERR,"BLOCKED: target PDO_SQLITE required.\n");exit(1);}
    $db=fixture_media_database(DR);
}
$n=0;function dc_check(bool $ok,string $why): void {global $n;if (!$ok) throw new LogicException($why);++$n;}
function dc_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){dc_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
$job=str_repeat('a',32);$base=['csrf'=>'fixture','action'=>'pause','job'=>$job,'revision'=>'3'];
dc_check(cms_document_prepare_admin_input($base)===['action'=>'pause','job'=>$job,'revision'=>3],'strict typed input');
foreach(['action'=>['',null,[],true,'delete','run','enqueue'],'job'=>[null,[],'../job',str_repeat('A',32),str_repeat('a',31)],'revision'=>[null,[],1,'0','-1','01','1e2','1.0',(string)PHP_INT_MAX,str_repeat('9',40)]] as $key=>$values)
    foreach($values as $bad) dc_reject(fn()=>cms_document_prepare_admin_input(array_replace($base,[$key=>$bad])));
foreach(['actor','plan','page_count','source','request_key'] as $k) dc_reject(fn()=>cms_document_prepare_admin_input($base+[$k=>'untrusted']));
dc_check(cms_document_prepare_admin_retry_key($job,3)===cms_document_prepare_admin_retry_key($job,3)&&cms_document_prepare_admin_retry_key($job,3)!==cms_document_prepare_admin_retry_key($job,4),'stable retry identity');
foreach([1,2] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'u'.$i,'u'.$i.'@example.test','fixture']);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)');
$bytes=cms_test_pdf_fixture();$file=fixture_media($db,'documents/source.pdf',$bytes);$address=$file['address'];
// Use the actual verified CLI plan. No browser-controlled page count.
if (!cms_pdf_info_binary()||!function_exists('proc_open')) {fwrite(STDERR,"BLOCKED: pdfinfo and CLI proc_open required.\n");exit(1);}
$plan=cms_document_prepare_plan($db,1,DR,$address,'all');$now=time();
$enqueue=static fn(string $key)=>cms_document_prepare_enqueue($db,1,$key,$plan,time()-2);
$get=static fn(string $id)=>cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$id])->fetch();
$post=static fn(array $row,string $action,int $actor=1)=>cms_document_prepare_admin_action($db,$actor,['csrf'=>'fixture','action'=>$action,'job'=>$row['job_id'],'revision'=>(string)$row['revision']],time()-2);
$claim=static fn()=>cms_transaction($db,static fn(PDO $db)=>cms_scheduler_claim($db,time(),60));
$count=static fn()=> (int)$db->query('SELECT count(*) FROM core_scheduled_operations')->fetchColumn();
$j=$enqueue(str_repeat('b',32));$id=$j['job_id'];
dc_reject(fn()=>$post($j,'pause',2));
dc_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_scheduler_control($db,1,$id,$j['revision'],time(),'pause')));
dc_check($get($id)['state']==='queued','ordinary scheduler path cannot control internal job');
$c=$claim();dc_check($c!==null&&$c['job_id']===$id,'active lease');
$paused=$post($c,'pause');dc_check($paused['state']==='paused'&&$get($id)['lease_token']===null,'owner pause revokes active lease');
dc_check($post($c,'pause')===$paused,'pause replay idempotent');
dc_reject(fn()=>$post($c,'cancel'));
$resumed=$post($paused,'resume');dc_check($resumed['state']==='queued'&&$get($id)['lease_token']===null,'resume preserves queue');
$c=$claim();$cancelled=$post($c,'cancel');dc_check($cancelled['state']==='cancelled'&&$get($id)['lease_token']===null,'cancel active lease');
dc_check($post($c,'cancel')===$cancelled,'cancel replay idempotent');
dc_reject(fn()=>$post($cancelled,'resume'));dc_reject(fn()=>$post($cancelled,'retry'));
// Stop a local job with a known failure. Use the existing completion writer.
$j=$enqueue(str_repeat('c',32));$c=$claim();$id=$j['job_id'];
cms_transaction($db,static function(PDO $db)use($c,$plan){cms_scheduler_finish($db,$c,'denied',time(),cms_document_prepare_progress($plan,0,'failed'));});
$failed=$get($id);$before=$count();$retry=$post($failed,'retry');
dc_check($retry['created']&&$retry['job_id']!==$id&&$retry['plan']['ranges']===$plan['ranges']&&$count()===$before+1,'explicit retry reserves new local job');
$same=$post($failed,'retry');dc_check(!$same['created']&&$same['job_id']===$retry['job_id']&&$count()===$before+1,'repeat POST never duplicates retry');
dc_check($get($id)===$failed,'old failed job remains unchanged');
dc_reject(fn()=>$post($failed,'retry',2));
dc_reject(fn()=>$post(array_replace($failed,['revision'=>(int)$failed['revision']-1]),'retry'));
$retryRow=$get($retry['job_id']);$paused=$post($retryRow,'pause');
fixture_media_replace($db,$address,$bytes);
dc_reject(fn()=>$post($paused,'resume'));dc_reject(fn()=>$post($failed,'retry'));
dc_check($post($paused,'cancel')['state']==='cancelled','stale source can still cancel');
// An unrelated operation must never become controllable through the adapter.
$other=cms_transaction($db,static fn(PDO $db)=>cms_scheduler_reserve_inside($db,1,str_repeat('d',32),'fixture.unrelated','{}',time()+60,time(),0,static fn()=>null));
dc_reject(fn()=>$post($other['row'],'cancel'));
dc_check($get($other['row']['job_id'])['state']==='queued','unrelated operation untouched');
$plan2=cms_document_prepare_plan($db,1,DR,$address,'all');$j2=cms_document_prepare_enqueue($db,1,str_repeat('e',32),$plan2,time()-2);
cms_query($db,'UPDATE core_accounts SET banned_until=? WHERE id=1',[time()+3600]);
dc_reject(fn()=>$post($j2,'pause'));cms_query($db,'UPDATE core_accounts SET banned_until=0 WHERE id=1');
dc_check(fixture_media_read($db,$address)===$bytes&&!is_dir(sps_derived_cache_dir(DR,'pdf-raster')),'controls never render or alter PDF');
dc_check((int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn()===0,'no publication created');
dc_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n document preparation owner control, revision, retry and permission checks.\n";
