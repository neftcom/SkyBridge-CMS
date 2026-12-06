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
    sps_contact_enqueue($dir,$id,sps_contact_record('PRIVATE-BODY','reply@example.test',['mail'=>['enabled'=>true,'to'=>$email]],$email));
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
ck(cms_core_event_generation($db,'public.catalog.changed')===$generation);
foreach(cms_query($db,"SELECT subject,detail_json FROM core_operation_events WHERE kind GLOB 'external.*'") as $event)
    ck(strlen($event['subject'])===64&&$event['detail_json']==='{}');
echo "PASS: $n contact delivery reservation, uncertainty, explicit resolution, retry and private journal checks.\n";
