<?php
// Exercise the real Vision page service and common external receipt journal
// using managed files and mock inference. No provider is contacted.
if (PHP_SAPI!=='cli') exit(2);
$root=dirname(__DIR__);define('DR',sys_get_temp_dir().'/cms-vision-attempt-'.bin2hex(random_bytes(12)));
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
require $root.'/system/core/site-editor/document-vision.php';
require __DIR__.'/media-record-fixture.php';
require __DIR__.'/pdf-fixture.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {
    if (!cms_sqlite_supported(cms_sqlite_version())) {fwrite(STDERR,"BLOCKED: target PDO_SQLITE required.\n");exit(1);}
    $db=fixture_media_database(DR);
}
$n=0;function va_check(bool $ok,string $why): void {global $n;if (!$ok) throw new LogicException($why);++$n;}
function va_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){va_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
function va_uncertain(callable $fn): void {try {$fn();}catch(CmsDocumentVisionAttemptUncertain $e){va_check(true,'uncertain or replay');return;}throw new LogicException('Expected uncertain result');}
foreach([1,2] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'u'.$i,'u'.$i.'@example.test','fixture']);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)');
$bytes=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC',true);
$file=fixture_media($db,'documents/source.png',$bytes);$address=$file['address'];
$access=['provider'=>'openai','model'=>'gpt-4.1','stamp'=>str_repeat('a',64)];$origin='https://example.test';$now=time();
$prepare=static fn()=>cms_document_vision_prepare($db,1,$origin,$address,$access,$now);
$scope=static fn(array $t)=>cms_document_vision_attempt_scope('ticket',$t['token']);
$phase=static fn(array $t)=>cms_external_attempt_phase($db,CMS_DOCUMENT_VISION_ATTEMPT,$scope($t),$t['source']['page']);
$journal=static fn(array $t)=>cms_query($db,'SELECT kind FROM core_operation_events WHERE subject=? ORDER BY event_id',[cms_external_receipt_subject(CMS_DOCUMENT_VISION_ATTEMPT,$scope($t),$t['source']['page'])])->fetchAll(PDO::FETCH_COLUMN);
$run=static fn(array $t,callable $send,string $consent='1',?callable $resolve=null,?callable $guard=null,int $actor=1)=>cms_document_vision_run($db,$actor,$origin,$t,$t['token'],$consent,$resolve??static fn()=>$access,$guard??static fn()=>true,$send,static fn()=>$now);
$calls=0;$reply=['blocks'=>[['type'=>'paragraph','text'=>'PRIVATE_FIXTURE_TRANSCRIPT','uncertain'=>false]]];
$send=static function($prompt,$image,$stamp,$guard)use($db,$bytes,$access,$reply,&$calls){
    va_check(!$db->inTransaction(),'provider outside transaction');
    va_check($image===$bytes&&$stamp===$access['stamp']&&$prompt===cms_document_structure_vision_prompt(),'exact common request');
    ++$calls;$guard();return $reply;
};
$t=$prepare();va_check($phase($t)===null,'preview reserves nothing');
va_reject(fn()=>$run($t,$send,'0'));va_reject(fn()=>$run($t,$send,'1',static fn()=>null));va_reject(fn()=>$run($t,$send,'1',null,null,2));
va_check($phase($t)===null&&$calls===0,'no consent, permission or owner: no reservation and no send');
$guarded=static function(...$args)use($db,$phase,$t,$send){va_check($phase($t)==='claimed'&&!$db->inTransaction(),'durable exclusive claim before transport');return $send(...$args);};
$r=$run($t,$guarded);va_check($r['document']===cms_document_structure_vision_page(1,$reply)&&$phase($t)==='completed','validated result completes receipt');
va_check($journal($t)===['external.started','external.claimed','external.completed'],'common journal phases');
va_uncertain(fn()=>$run($t,$send));va_check($calls===1,'same consumed ticket never sends again');
// Timeout, malformed response and revoked grant all consume the attempt.
$t=$prepare();$timed=static function()use(&$calls): never {++$calls;throw new RuntimeException('fixture uncertain transport');};
va_uncertain(fn()=>$run($t,$timed));va_check($journal($t)===['external.started','external.claimed'],'ambiguous transport stays open');
va_uncertain(fn()=>$run($t,$send));va_check($calls===2,'timeout replay refused');
$t=$prepare();$bad=static function()use(&$calls){++$calls;return ['blocks'=>[['type'=>'html','text'=>'not a typed block','uncertain'=>false]]];};
va_uncertain(fn()=>$run($t,$bad));va_check($phase($t)==='claimed','invalid output not completed');va_uncertain(fn()=>$run($t,$send));
$t=$prepare();$live=$access;$resolve=static function()use(&$live){return $live;};
$revoke=static function()use(&$live,&$calls,$reply){++$calls;$live=null;return $reply;};
va_uncertain(fn()=>$run($t,$revoke,'1',$resolve));va_check($phase($t)==='claimed','revoked permission discards paid response');
$live=$access;va_uncertain(fn()=>$run($t,$send,'1',$resolve));va_check($calls===4,'restoring permission never reuses attempt');
$t=$prepare();$changed=static function()use($db,$address,$bytes,&$calls,$reply){++$calls;fixture_media_replace($db,$address,$bytes);return $reply;};
va_uncertain(fn()=>$run($t,$changed));va_check($phase($t)==='claimed','source changed during inference');va_reject(fn()=>$run($t,$send));
// The result cannot be reported completed if the terminal write rolls back.
$t=$prepare();$db->exec("CREATE TEMP TRIGGER fixture_fail_vision BEFORE INSERT ON core_operation_events WHEN NEW.kind='external.completed' BEGIN SELECT RAISE(ABORT,'fixture rollback'); END");
va_uncertain(fn()=>$run($t,$send));$db->exec('DROP TRIGGER fixture_fail_vision');
va_check($phase($t)==='claimed','failed receipt commit cannot report completion');va_uncertain(fn()=>$run($t,$send));va_check($calls===6,'failed commit never triggers resend');
// A reservation abandoned before claim is also not reused. The existing
// operator recovery primitive may expire it, not reset its identity.
$t=$prepare();cms_transaction($db,static function(PDO $db)use($scope,$t){va_check(cms_external_reserve_once_inside($db,CMS_DOCUMENT_VISION_ATTEMPT,$scope($t),1,1,time()-60),'reserve first use');});
va_uncertain(fn()=>$run($t,$send));va_check($phase($t)==='started','unclaimed reservation not automatically dispatched');
va_check(cms_transaction($db,static fn(PDO $db)=>cms_external_expire_unclaimed_inside($db,CMS_DOCUMENT_VISION_ATTEMPT,$scope($t),1,1,time(),time()-30)),'common unclaimed recovery');
va_uncertain(fn()=>$run($t,$send));va_check($phase($t)==='expired'&&$calls===6,'expired identity cannot be recycled');
// Future scheduled jobs have a separate identity namespace and one claim
// per page. This exercises the reusable boundary, not a batch worker.
$batch=cms_document_vision_attempt_scope('job',str_repeat('b',32));$guard=static fn()=>null;
foreach([1,2] as $page) {
    $result=cms_document_vision_attempt_run($db,1,$batch,$page,$guard,static fn()=>['page'=>$page]);
    va_check($result===['page'=>$page]&&cms_external_attempt_phase($db,CMS_DOCUMENT_VISION_ATTEMPT,$batch,$page)==='completed','independent page attempt');
}
va_uncertain(fn()=>cms_document_vision_attempt_run($db,1,$batch,1,$guard,static fn()=>throw new LogicException('replayed batch page')));
va_reject(fn()=>cms_document_vision_attempt_run($db,2,$batch,3,$guard,static fn()=>[]));
foreach([0,-1,2147483648] as $bad) va_reject(fn()=>cms_document_vision_attempt_run($db,1,$batch,$bad,$guard,static fn()=>[]));
foreach(['ticket','job','unknown'] as $kind) va_reject(fn()=>cms_document_vision_attempt_scope($kind,'bad'));
va_check(cms_external_attempt_phase($db,CMS_DOCUMENT_VISION_ATTEMPT,$batch,3)===null,'denied future page leaves no receipt');
// PDF raster path is also protected by the same durable receipt.
if (!cms_pdf_raster_binary()||!function_exists('proc_open')) {fwrite(STDERR,"BLOCKED: pdftoppm and CLI proc_open required.\n");exit(1);}
$pdfBytes=cms_test_pdf_fixture();$pdf=fixture_media($db,'documents/source.pdf',$pdfBytes);$pa=$pdf['address'];
$project=static function(bool $materialize)use($db,$pa) {
    return cms_transaction($db,static function(PDO $db)use($pa,$materialize) {
        $row=cms_media_record_by_address($db,$pa);if (!$row) return null;
        $d=sps_derived_cache_descriptor($row,$pa,'pdf-raster');
        if ($d&&$materialize) $d['path']=cms_media_materialize($db,$row,DR);
        return $d;
    });
};
va_check(cms_pdf_raster_prepare(DR,$pa,1,$project,static fn(array $d)=>$project(false)===$d)==='created','actual PDF raster');
$t=cms_document_vision_prepare($db,1,$origin,$pa,$access,$now,1);$raster=cms_pdf_raster_cached(DR,$project(false),1)['image'];
$sendRaster=static function($prompt,$image,$stamp,$guard)use($db,$phase,$t,$raster,$reply,&$calls){
    va_check(!$db->inTransaction()&&$phase($t)==='claimed'&&$image===$raster,'exact raster sent once under durable claim');++$calls;$guard();return $reply;
};
$r=$run($t,$sendRaster);va_check($r['source']['raster']['sha256']===hash('sha256',$raster)&&$phase($t)==='completed','PDF provenance and completed attempt');
va_uncertain(fn()=>$run($t,$sendRaster));va_check($calls===7,'PDF replay refused');
$events=cms_query($db,"SELECT subject,kind,detail_json FROM core_operation_events WHERE kind GLOB 'external.*'")->fetchAll();
foreach($events as $event) va_check(preg_match('/^[a-f0-9]{64}$/D',$event['subject'])===1&&$event['detail_json']==='{}','only opaque receipt metadata');
va_check(!str_contains(json_encode($events),'PRIVATE_FIXTURE_TRANSCRIPT')&&!str_contains(json_encode($events),$t['token'])&&!str_contains(json_encode($events),$access['stamp']),'no private content, token or grant in journal');
va_check(fixture_media_read($db,$pa)===$pdfBytes&&fixture_media_read($db,$address)===$bytes,'originals unchanged');
va_check((int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn()===0&&$db->query('PRAGMA foreign_key_check')->fetch()===false,'no publication, foreign keys intact');
// Explicit retention shares the terminal receipt transaction, not a second
// post-provider write. Test the real archive and external journal together.
require_once $root.'/system/core/site-editor/document-vision-archive.php';
$countArchives=static fn()=>(int)$db->query("SELECT count(*) FROM core_records WHERE space='private' AND record_key LIKE 'document-vision/%'")->fetchColumn();
$retain=static fn(array $t,callable $transport,string $consent='1')=>cms_document_vision_run_retained($db,1,$origin,$t,$t['token'],$consent,
    static fn()=>$access,static fn()=>true,$transport,static fn()=>$now);
va_check($countArchives()===0,'ordinary recognition does not retain pages');
$t=$prepare();va_reject(fn()=>$retain($t,$send,'0'));
va_check($phase($t)===null&&$countArchives()===0&&$calls===7,'retention without consent cannot dispatch');
$saved=$retain($t,$send);
va_check($phase($t)==='completed'&&$countArchives()===1,'retained page and completed receipt committed');
va_check(cms_document_vision_archive_open($db,1,$saved['archive_id'])===['retained_at'=>$now,'result'=>$saved['result']],'returned archive reference is durable');
va_uncertain(fn()=>$retain($t,$send));va_check($calls===8&&$countArchives()===1,'retained ticket cannot replay');
$distinct=static function($prompt,$image,$stamp,$guard)use(&$calls) {
    ++$calls;$guard();return ['blocks'=>[['type'=>'paragraph','text'=>'new retained page','uncertain'=>false]]];
};
$t=$prepare();
$db->exec("CREATE TEMP TRIGGER fixture_fail_vision_archive BEFORE INSERT ON core_records WHEN NEW.space='private' AND NEW.record_key LIKE 'document-vision/%' BEGIN SELECT RAISE(ABORT,'fixture archive rollback'); END");
va_uncertain(fn()=>$retain($t,$distinct));
$db->exec('DROP TRIGGER fixture_fail_vision_archive');
va_check($phase($t)==='claimed'&&$countArchives()===1,'failed archive write cannot complete attempt');
va_uncertain(fn()=>$retain($t,$distinct));va_check($calls===9,'failed archive never triggers replay');
$t=$prepare();
$db->exec("CREATE TEMP TRIGGER fixture_fail_retained_completion BEFORE INSERT ON core_operation_events WHEN NEW.kind='external.completed' BEGIN SELECT RAISE(ABORT,'fixture receipt rollback'); END");
va_uncertain(fn()=>$retain($t,$distinct));
$db->exec('DROP TRIGGER fixture_fail_retained_completion');
va_check($phase($t)==='claimed'&&$countArchives()===1,'terminal receipt failure rolls back the new archive');
va_uncertain(fn()=>$retain($t,$distinct));va_check($calls===10,'terminal receipt rollback cannot replay');
$t=$prepare();$r=$run($t,$send);
va_check($phase($t)==='completed'&&$countArchives()===1&&$calls===11,'non-retained path preserves prior behavior');
va_check(fixture_media_read($db,$address)===$bytes&&fixture_media_read($db,$pa)===$pdfBytes,'retention leaves originals unchanged');
require __DIR__.'/ai-usage-receipt-fixture.php';
echo "PASS: $n durable Vision attempt, managed source, consent, replay, retention, usage and uncertain outcome checks (mock inference).\n";
