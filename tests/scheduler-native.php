<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-scheduler-'.bin2hex(random_bytes(12)));
define('HTTPS',true);
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);mkdir(DR.'/data/media',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return $id==='file_manager';}
}
require $source.'/system/core/content-management.php';
require_once $source.'/system/core/scheduler.php';
require_once $source.'/system/user-session.php';
$n=0;function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$db=cms_db();
$alice=cms_account_create('alice','alice@example.test','fixture-password-one',true);
$bob=cms_account_create('bob','bob@example.test','fixture-password-two',true);
$type=cms_content_type_save($db,['type_key'=>'fixture','title'=>'Fixture','revision'=>0,'enabled'=>1,'comments'=>1]);
cms_query($db,"INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type',?,'account',?,'administrator')",[$type,$alice]);
$id=cms_content_save($db,['type_key'=>$type,'type_revision'=>cms_content_type($db,$type)['revision'],
    'entry_id'=>'','revision'=>0,'title'=>'Fixture','summary'=>'','body'=>'<p>Text</p>','locale'=>'en','state'=>'published','values'=>[],'sets'=>[],'discussion_closed'=>1]);
// The root material has no public location yet, so it must not emit a signal.
$kind='public.catalog.changed';
ck(cms_core_event_generation($db,$kind)===0,'unplaced material is not a public event');
$uid=cms_transaction($db,static fn(PDO $db)=>cms_content_page_save_inside($db,$id,['slug'=>'event-fixture','presentation'=>'standard','access'=>1,'published'=>1,'sitemap'=>1,'menu'=>0,'revision'=>0]));
ck(cms_content_has_public_placement($db,$id),'public direct material location');
ck(cms_core_event_generation($db,$kind)===1,'new canonical address signals public discovery');
$token=str_repeat('a',64);$other=str_repeat('b',64);$origin='https://example.test';
$GLOBALS['cms_host']=['origin'=>$origin,'primary'=>true];$_SERVER=['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>$origin,'HTTP_SEC_FETCH_SITE'=>'same-origin'];
foreach([[$alice,$token],[$bob,$other]] as [$actor,$secret])
    cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',[hash('sha256',$secret),$actor,$origin,time()+300]);
$session=static function(string $secret) use($origin): void {$_COOKIE['__Host-cms_user']=$secret;$_POST=['csrf'=>cms_security_user_csrf($secret,$origin)];};
$ctx=CmsCoreApiContext::session($db,$origin);
$session($token);$entry=['type_key'=>$type,'entry_id'=>$id,'revision'=>(int)cms_content_entry($db,$id)['revision']];
$args=['operation'=>'content.archive','input'=>$entry,'execute_at'=>time()+120,'request_key'=>str_repeat('c',32)];
$job=cms_core_api_call('scheduler.enqueue',$args,$ctx);
ck($job['state']==='queued'&&cms_core_api_call('scheduler.enqueue',$args,$ctx)===$job,'enqueue and idempotent retry');
$session($other);
ck(cms_core_api_call('scheduler.list',[],$ctx)===['jobs'=>[]],'foreign schedule hidden');
ck(cms_core_api_call('scheduler.metadata',[],$ctx)===['jobs'=>[]],'foreign metadata hidden');
try {cms_core_api_call('scheduler.enqueue',$args,$ctx);throw new LogicException('Foreign moderation accepted.');}
catch(DomainException $e) {ck(true,'foreign moderation denied');}
$session($token);
ck(cms_core_api_call('scheduler.list',[],$ctx)['jobs']===[$job],'owner receives only job metadata');
ck(cms_core_api_call('scheduler.metadata',[],$ctx)['jobs']===[array_diff_key($job,['last_result'=>true])],'AI-safe metadata contains no job result');
// Simulate elapsed wall clock without a long sleep; actual executor uses time().
cms_query($db,'UPDATE core_scheduled_operations SET execute_at=?,available_at=? WHERE job_id=?',[time()-1,time()-1,$job['job_id']]);
$claim=cms_transaction($db,static fn(PDO $db)=>cms_scheduler_claim($db,time(),60));
unset($_COOKIE['__Host-cms_user']);$_POST=[];
ck(cms_scheduler_run_claim($db,$claim['job_id'],$claim['lease_token'])==='completed','background worker without browser credentials');
$saved=cms_content_entry($db,$id);
ck($saved['state']==='archived'&&(int)$saved['revision']===$entry['revision']+1&&(int)$saved['discussion_closed']===1,'actual domain moderation and revision');
ck(cms_scheduler_run_claim($db,$claim['job_id'],$claim['lease_token'])==='stale','duplicate worker denied');
ck((int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE kind='content.archived' AND subject=?",[$id])->fetchColumn()===1,'committed domain event');
ck((int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE kind='scheduler.completed' AND subject=?",[$job['job_id']])->fetchColumn()===1,'committed job receipt');
// The same archived object can be published again, through the same writer.
$session($token);$entry['revision']=(int)$saved['revision'];
$publish=['operation'=>'content.publish','input'=>$entry,'execute_at'=>time()+120,'request_key'=>str_repeat('d',32)];
$pubJob=cms_core_api_call('scheduler.enqueue',$publish,$ctx);
ck($pubJob['state']==='queued'&&cms_core_api_call('scheduler.enqueue',$publish,$ctx)===$pubJob,'publication registration and idempotence');
$session($other);
try {cms_core_api_call('scheduler.enqueue',$publish,$ctx);throw new LogicException('Foreign publication accepted.');}
catch(DomainException $e) {ck(true,'foreign publication denied');}
cms_query($db,'UPDATE core_scheduled_operations SET execute_at=?,available_at=? WHERE job_id=?',[time()-1,time()-1,$pubJob['job_id']]);
$claim=cms_transaction($db,static fn(PDO $db)=>cms_scheduler_claim($db,time(),60));
unset($_COOKIE['__Host-cms_user']);$_POST=[];
ck(cms_scheduler_run_claim($db,$claim['job_id'],$claim['lease_token'])==='completed','background publication');
$published=cms_content_entry($db,$id);
ck($published['state']==='published'&&(int)$published['revision']===$entry['revision']+1&&(int)$published['discussion_closed']===1,'publication uses shared moderation writer');
ck((int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE kind='content.published' AND subject=?",[$id])->fetchColumn()===1,'one publication event');
ck(cms_scheduler_run_claim($db,$claim['job_id'],$claim['lease_token'])==='stale','duplicate publication worker denied');
ck(cms_core_event_generation($db,$kind)===3,'address, archive and publish emit independent generations');
cms_transaction($db,static function(PDO $db): void {
    require_once dirname(__DIR__).'/system/core/module-store.php';
    $address=cms_store_address(DR.'/data/config/module-state.dat');
    cms_store_write_inside($db,$address,'{"indexnow":true}');
});
$seen=cms_module_event_inbox($db,'indexnow')[$kind];
ck($seen===['generation'=>3,'acknowledged'=>0,'pending'=>3],'native subscribed module inbox');
cms_transaction($db,static fn(PDO $db)=>cms_core_public_catalog_changed($db));
ck(cms_module_event_ack($db,'indexnow',$kind,0,3)===['generation'=>4,'acknowledged'=>3,'pending'=>1],'native durable cursor keeps new arrivals');
cms_query($db,'UPDATE core_pages SET access=2 WHERE uid=?',[$uid]);
cms_content_moderate($db,'entry',['entry_id'=>$id,'revision'=>(int)$published['revision'],'state'=>'hidden','discussion_closed'=>1]);
ck(cms_core_event_generation($db,$kind)===4,'private moderation does not expose a signal');
// The new controls use the real browser API and same scheduler transaction.
$session($token);
$recurrence=['operation'=>'events.observe','input'=>['kind'=>$kind],'execute_at'=>time()+120,
    'request_key'=>str_repeat('e',32),'repeat_seconds'=>300];
$watch=cms_core_api_call('scheduler.enqueue',$recurrence,$ctx);
ck($watch['state']==='queued'&&$watch['repeat_seconds']===300&&$watch['last_result']===null,'native recurring registration');
try {cms_core_api_call('scheduler.enqueue',$publish+['repeat_seconds'=>300],$ctx);throw new LogicException('Repeated publication accepted.');}
catch(InvalidArgumentException $e) {ck(true,'one-shot writer cannot recur');}
$session($other);
try {cms_core_api_call('scheduler.pause',['job_id'=>$watch['job_id'],'revision'=>$watch['revision']],$ctx);throw new LogicException('Foreign pause accepted.');}
catch(DomainException $e) {ck(true,'foreign pause denied');}
$session($token);
$when=time()-600;
cms_query($db,'UPDATE core_scheduled_operations SET execute_at=?,available_at=?,occurrence_at=? WHERE job_id=?',[$when,$when,$when,$watch['job_id']]);
$claim=cms_transaction($db,static fn(PDO $db)=>cms_scheduler_claim($db,time(),60));
$args=['job_id'=>$watch['job_id'],'revision'=>(int)$claim['revision']];
$paused=cms_core_api_call('scheduler.pause',$args,$ctx);
ck($paused['state']==='paused'&&cms_core_api_call('scheduler.pause',$args,$ctx)===$paused,'native pause and replay');
ck(cms_scheduler_run_claim($db,$claim['job_id'],$claim['lease_token'])==='stale','native pause revokes worker');
$resume=['job_id'=>$watch['job_id'],'revision'=>$paused['revision']];
$resumed=cms_core_api_call('scheduler.resume',$resume,$ctx);
ck($resumed['state']==='queued'&&cms_core_api_call('scheduler.resume',$resume,$ctx)===$resumed,'native resume and replay');
$claim=cms_transaction($db,static fn(PDO $db)=>cms_scheduler_claim($db,time(),60));
unset($_COOKIE['__Host-cms_user']);$_POST=[];
ck(cms_scheduler_run_claim($db,$claim['job_id'],$claim['lease_token'])==='completed','native background observation');
$session($token);$jobs=array_column(cms_core_api_call('scheduler.list',[],$ctx)['jobs'],null,'job_id');
$after=$jobs[$watch['job_id']];
ck($after['state']==='queued'&&$after['occurrence_at']>$after['last_result']['observed_at']&&$after['attempts']===0&&$after['last_result']['generation']===4,'native recurrent receipt and next occurrence');
ck(cms_module_event_inbox($db,'indexnow')[$kind]['acknowledged']===3,'watch does not acknowledge module events');
$cancel=cms_core_api_call('scheduler.cancel',['job_id'=>$watch['job_id'],'revision'=>$after['revision']],$ctx);
ck($cancel['state']==='cancelled'&&$cancel['last_result']===$after['last_result'],'native recurrence cancellation retains last result');
// U3: combined content and address writes, including rollback, use one
// public generation. A private edit does not reveal a journal increment.
$gen=static fn()=>cms_core_event_generation($db,$kind);
$g=$gen();
$post=['type_key'=>$type,'type_revision'=>(int)cms_content_type($db,$type)['revision'],
    'entry_id'=>'','revision'=>0,'title'=>'Combined','summary'=>'Summary','body'=>'<p>Text</p>',
    'locale'=>'en','state'=>'published','values'=>[],'sets'=>[],'discussion_closed'=>1];
$route=['enabled'=>1,'slug'=>'combined-fixture','presentation'=>'standard','access'=>1,'published'=>1,'sitemap'=>1,'menu'=>1,'revision'=>0];
$combined=cms_content_save($db,$post,null,false,$route);
$binding=cms_content_page_binding($db,$combined);
ck($binding!==null&&$gen()===$g+1,'combined creation has one public event');
$post['entry_id']=$combined;$post['revision']=1;$post['title']='Renamed';
$route['revision']=1;$route['slug']='combined-renamed';
cms_content_save($db,$post,null,false,$route);
ck($gen()===$g+2&&cms_content_page_binding($db,$combined)['uid']===$binding['uid'],'combined update has one signal and stable UID');
$before=cms_content_entry($db,$combined);$bound=cms_content_page_binding($db,$combined);
$post['revision']=(int)$before['revision'];$route['revision']=(int)$bound['revision'];
$history=static fn()=>(int)cms_query($db,"SELECT count(*) FROM core_history_snapshots WHERE kind='material' AND subject=?",[$combined])->fetchColumn();
$count=$history();
try {cms_content_save($db,array_replace($post,['title'=>'Conflict']),null,false,array_replace($route,['slug'=>'event-fixture']));throw new LogicException('Conflicting address accepted.');}
catch(DomainException $e) {ck(cms_content_entry($db,$combined)===$before&&cms_content_page_binding($db,$combined)===$bound&&$history()===$count&&$gen()===$g+2,'address conflict rolls back object, history and event');}
cms_content_translation_save($db,['complete'=>'1','entry_id'=>$combined,'revision'=>$post['revision'],'type_revision'=>$post['type_revision'],
    'translation_locale'=>'de','title'=>'Titel','summary'=>'','body'=>'<p>Deutsch</p>','values'=>[]]);
ck($gen()===$g+3,'public translation notifies subscribers');
$direct=static function(array $changes) use($db,$combined,$route): void {
    $revision=(int)cms_content_page_binding($db,$combined)['revision'];
    cms_transaction($db,static fn(PDO $db)=>cms_content_page_save_inside($db,$combined,array_replace($route,['revision'=>$revision],$changes)));
};
$direct(['access'=>2]);ck($gen()===$g+4&&!cms_content_has_public_placement($db,$combined),'public address withdrawn');
$post['revision']=(int)cms_content_entry($db,$combined)['revision'];$post['title']='Private edit';
cms_content_save($db,$post);
ck($gen()===$g+4,'private content edit has no public signal');
$direct(['access'=>1]);ck($gen()===$g+5&&cms_content_has_public_placement($db,$combined),'public address restored');
$current=cms_content_entry($db,$combined);$bound=cms_content_page_binding($db,$combined);$count=$history();
cms_content_page_remove($db,['entry_id'=>$combined,'revision'=>(int)$current['revision'],'page_revision'=>(int)$bound['revision'],'confirm_remove'=>'1']);
$archived=cms_content_entry($db,$combined);
ck($gen()===$g+6&&$archived['state']==='archived'&&(int)$archived['discussion_closed']===1&&$history()===$count+1,'address removal uses common moderation and event');
ck(cms_content_page_binding($db,$combined)===null&&!cms_content_has_public_placement($db,$combined),'address removed without deleting material');
ck(cms_query($db,"SELECT title FROM core_content_translations WHERE entry_id=? AND locale='de'",[$combined])->fetchColumn()==='Titel','translation retained after removal');
ck(cms_query($db,'SELECT 1 FROM core_navigation_links WHERE page_uid=?',[$bound['uid']])->fetchColumn()===false,'navigation removed with address');
cms_db_integrity($db,true);
echo "PASS: $n native scheduler API, moderation and receipt checks.\n";
