<?php
declare(strict_types=1);
// Native integration: real logical contact records, SQLite and private events;
// all transports are fixtures. No network or mail leaves the test.
if (PHP_SAPI!=='cli') exit;
$root=sys_get_temp_dir().'/cms-contact-receipts-'.bin2hex(random_bytes(12));
if (!mkdir($root.'/data/pages',0700,true)||!mkdir($root.'/data/config',0700,true))
    throw new RuntimeException('Cannot initialize fixture.');
define('DR',$root);
copy(dirname(__DIR__).'/data/layout.json',DR.'/data/layout.json');
register_shutdown_function(static function() {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)
        $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return $id==='contact-inbox';}
}
require_once dirname(__DIR__).'/system/core/db.php';
require_once dirname(__DIR__).'/modules/contact-inbox/delivery.php';
require_once dirname(__DIR__).'/system/core/contact-intake.php';
sps_storage_assert_layout();
$db=cms_db();$dir=sps_contact_dir();$email='recipient@example.test';$n=0;
$settings=['mail'=>['enabled'=>true,'to'=>$email],'telegram'=>['enabled'=>false,'to'=>''],'max'=>['enabled'=>false,'to'=>'']];
$set=static function(array $changes): void {
    [, $revision]=sps_contact_settings_snapshot();sps_contact_merge_settings($changes,$revision);
};
$set($settings);
function ck(bool $ok): void {global $n;if (!$ok) throw new LogicException('Contact receipt check '.($n+1));++$n;}
$enqueue=static function() use($db,$dir,$email): string {
    $id=bin2hex(random_bytes(16));
    cms_transaction($db,static fn(PDO $db)=>cms_intake_enqueue_inside($db,$id,'PRIVATE-BODY','reply@example.test','mail','contact-inbox'));
    return $id;
};
$phases=static fn(string $id,string $attempt)=>cms_query($db,'SELECT kind FROM core_operation_events WHERE subject=? ORDER BY event_id',
    [cms_external_receipt_subject('contact-inbox.delivery',$id,$attempt)])->fetchAll(PDO::FETCH_COLUMN);
$generation=cms_core_event_generation($db,'public.catalog.changed');
$id=$enqueue();$file=$dir.'/'.$id.'.dat';$calls=0;$attempt='';
$uncertain=static function($key,$to,$body,$reply) use($db,$file,$email,$id,$phases,&$calls,&$attempt): bool {
    ck(!$db->inTransaction()&&$key==='mail'&&$to===$email&&$body==='PRIVATE-BODY'&&$reply==='reply@example.test');
    $target=sps_contact_read($file,$email)['targets']['mail'];
    $attempt=$target['attempt'];
    ck($target['state']==='sending'&&$phases($id,$attempt)===['external.started','external.claimed']);
    ++$calls;throw new RuntimeException('Uncertain fixture result');
};
ck(!sps_contact_process($id,$email,'retry','',$uncertain)&&$calls===1);
ck(!sps_contact_process($id,$email,'retry','',$uncertain)&&$calls===1);
sps_contact_read($file,$email,$revision);
ck(sps_contact_process($id,$email,'found','mail',$uncertain,$revision)&&$calls===1);
ck(!cms_record_exists($file)&&$phases($id,$attempt)===['external.started','external.claimed','external.completed']);
ck(cms_intake_phase($db,$id)==='closed');
try {cms_transaction($db,static fn(PDO $db)=>cms_intake_enqueue_inside($db,$id,'Replay','','mail','contact-inbox'));throw new LogicException('Closed inquiry accepted');}
catch(DomainException $e) {ck(!cms_record_exists($file));}
$closed=$id;
$id=$enqueue();$file=$dir.'/'.$id.'.dat';
ck(!sps_contact_process($id,$email,'retry','',static fn()=>false));
$first=sps_contact_read($file,$email)['targets']['mail']['attempt'];
ck($phases($id,$first)===['external.started','external.claimed','external.failed']);
$second='';
ck(sps_contact_process($id,$email,'retry','',static function() use($db,$file,$email,$id,$phases,&$second): bool {
    $second=sps_contact_read($file,$email)['targets']['mail']['attempt'];
    ck(!$db->inTransaction()&&$phases($id,$second)===['external.started','external.claimed']);return true;
}));
ck($first!==$second&&$phases($id,$second)===['external.started','external.claimed','external.completed']);
$id=$enqueue();$file=$dir.'/'.$id.'.dat';
ck(!sps_contact_process($id,$email,'retry','',static function(){throw new RuntimeException('Uncertain');}));
$r=sps_contact_read($file,$email,$revision);$attempt=$r['targets']['mail']['attempt'];
ck(sps_contact_process($id,$email,'handled','mail',static fn()=>false,$revision));
ck(!cms_record_exists($file)&&$phases($id,$attempt)===['external.started','external.claimed','external.abandoned']);
// An old pending record is never sent to a changed or disabled target.
$id=$enqueue();$file=$dir.'/'.$id.'.dat';$sent=0;
$sender=static function($key,$to)use(&$sent,$email): bool {ck($to===$email);++$sent;return true;};
$set(['mail'=>['to'=>'other@example.test']]);
ck(!sps_contact_process($id,$email,'retry','',$sender)&&$sent===0);
ck(sps_contact_read($file,$email)['targets']['mail']['state']==='ready');
$set(['mail'=>['enabled'=>false,'to'=>$email]]);
ck(!sps_contact_process($id,$email,'retry','',$sender)&&$sent===0);
$set(['mail'=>['enabled'=>true]]);
ck(sps_contact_process($id,$email,'retry','',$sender)&&$sent===1);
// Concurrent settings pages use the common configuration revision.
[, $oldRevision]=sps_contact_settings_snapshot();
$set(['mail'=>['to'=>'other@example.test']]);
try {sps_contact_merge_settings(['mail'=>['to'=>$email]],$oldRevision);throw new LogicException('Stale settings accepted');}
catch(DomainException $e) {ck(sps_contact_settings()['mail']['to']==='other@example.test');}
$set($settings);
// Reconciliation of a removed entry may not claim success from a stale UI.
try {sps_contact_process($id,$email,'handled','',$sender,str_repeat('a',64));throw new LogicException('Missing entry confirmed');}
catch(DomainException $e) {ck(true);}
// The common scheduler processes only one never-dispatched part per
// invocation. A lost or rejected delivery must not become an automatic retry.
$set(['telegram'=>['enabled'=>true,'to'=>'7']]);
$multipart=str_repeat('1',32);
cms_transaction($db,static fn(PDO $db)=>cms_intake_enqueue_inside($db,$multipart,str_repeat('x',3601),'','telegram','contact-inbox'));
$sentParts=[];
$partSender=static function($key,$to,$body)use(&$sentParts,$db): bool {
    ck(!$db->inTransaction()&&$key==='telegram'&&$to==='7');
    $sentParts[]=strlen($body);return true;
};
ck(sps_contact_ready_ids($db)===[$multipart]);
ck(sps_contact_next($partSender)==='sent'&&$sentParts===[1800]);
ck(sps_contact_read($dir.'/'.$multipart.'.dat','')['targets']['telegram']['next']===1);
ck(sps_contact_next($partSender)==='sent'&&$sentParts===[1800,1800]);
ck(sps_contact_next($partSender)==='sent'&&$sentParts===[1800,1800,1]&&!cms_record_exists($dir.'/'.$multipart.'.dat'));
ck(sps_contact_next($partSender)===null);
$failed=$enqueue();$uncertainId=$enqueue();$waiting=$enqueue();
ck(!sps_contact_process($failed,'','retry','',static fn()=>false));
ck(!sps_contact_process($uncertainId,'','retry','',static fn()=>throw new RuntimeException('Unconfirmed fixture')));
ck(sps_contact_ready_ids($db)===[$waiting]);
$busy=sps_storage_lock($dir.'/dispatch-'.substr($waiting,0,1).'.lock',true);
ck(sps_contact_next(static fn()=>throw new LogicException('Busy part dispatched'))===null);
fclose($busy);
$autoCalls=0;
ck(sps_contact_next(static function()use(&$autoCalls): bool {++$autoCalls;return true;})==='sent'&&$autoCalls===1);
ck(sps_contact_next(static function()use(&$autoCalls): bool {++$autoCalls;return true;})===null&&$autoCalls===1);
ck(sps_contact_read($dir.'/'.$failed.'.dat','')['targets']['mail']['state']==='failed');
ck(sps_contact_read($dir.'/'.$uncertainId.'.dat','')['targets']['mail']['state']==='sending');
// The bounded owner projection uses the same queue identity and exact
// CAS bytes, including unreadable records without exposing their payload.
$badId=str_repeat('0',32);$badPath=$dir.'/'.$badId.'.dat';
cms_transaction($db,static fn(PDO $db)=>cms_store_write_inside($db,cms_store_address($badPath),'damaged fixture'));
$firstPage=sps_contact_queue_page($db,1,1);$lastPage=sps_contact_queue_page($db,99,1);
ck($firstPage['total']===3&&$firstPage['pages']===3&&count($firstPage['items'])===1&&$lastPage['number']===3);
$all=sps_contact_queue_page($db,1,25);$records=array_column($all['items'],null,'id');
ck($records[$badId]['record']===null&&$records[$badId]['revision']===null);
sps_contact_read($dir.'/'.$failed.'.dat','',$expected);
ck($records[$failed]['revision']===$expected&&$records[$failed]['record']['body']==='PRIVATE-BODY');
ck(sps_contact_ready_ids($db)===[]);
ck(cms_record_unlink($badPath));
foreach([$failed,$uncertainId] as $pending) {
    sps_contact_read($dir.'/'.$pending.'.dat','',$rev);
    ck(sps_contact_process($pending,'','handled','',static fn()=>false,$rev));
}
$empty=sps_contact_queue_page($db,99,25);ck($empty['items']===[]&&$empty['total']===0&&$empty['number']===1&&$empty['pages']===1);
// Scoped recovery or an older queue snapshot may lack a live receipt.
// Retain the body for owner review but never send it automatically.
$orphan=str_repeat('e',32);
$restoreRecord=sps_contact_record('RESTORED-PRIVATE','',['mail'=>['enabled'=>true,'to'=>$email]], '');
foreach([$closed,$orphan] as $restored) {
    $restoredPath=$dir.'/'.$restored.'.dat';
    cms_transaction($db,static fn(PDO $db)=>cms_store_write_inside($db,cms_store_address($restoredPath),json_encode($restoreRecord,JSON_THROW_ON_ERROR)));
}
ck(cms_intake_phase($db,$orphan)===null&&cms_intake_phase($db,$closed)==='closed');
ck(sps_contact_ready_ids($db)===[]&&sps_contact_next(static fn()=>throw new LogicException('Unverified record dispatched'))===null);
$page=sps_contact_queue_page($db,1);$items=array_column($page['items'],null,'id');
ck($items[$closed]['intake_phase']==='closed'&&$items[$orphan]['intake_phase']===null);
try {cms_transaction($db,static fn(PDO $db)=>cms_intake_enqueue_inside($db,$orphan,'Different','','mail','contact-inbox'));throw new LogicException('Orphan overwritten');}
catch(DomainException $e) {ck(cms_intake_phase($db,$orphan)===null);}
foreach([$closed,$orphan] as $restored) {
    sps_contact_read($dir.'/'.$restored.'.dat','',$rev);
    try {sps_contact_process($restored,'','retry','',static fn()=>throw new LogicException('Unverified record sent'),$rev);throw new LogicException('Missing intake accepted');}
    catch(DomainException $e) {ck(true);}
    ck(sps_contact_process($restored,'','handled','',static fn()=>false,$rev));
    ck(cms_intake_phase($db,$restored)==='closed'&&!cms_record_exists($dir.'/'.$restored.'.dat'));
}
ck(cms_core_event_generation($db,'public.catalog.changed')===$generation);
foreach(cms_query($db,"SELECT subject,detail_json FROM core_operation_events WHERE kind GLOB 'external.*'") as $event)
    ck(strlen($event['subject'])===64&&$event['detail_json']==='{}');
echo "PASS: $n contact delivery reservation, uncertainty, explicit resolution, retry and private journal checks.\n";
