<?php
declare(strict_types=1);
// Target integration fixture: no real network, temporary database only.
function ensure_delivery(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
}
function reject_delivery(callable $run): void {
    try {$run();} catch (InvalidArgumentException|DomainException $e) {return;}
    throw new RuntimeException('Expected rejection');
}
$root=sys_get_temp_dir().'/cms-delivery-'.bin2hex(random_bytes(6));
if (!mkdir($root,0700)) throw new RuntimeException('Temporary directory unavailable');
define('DR',$root);
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);mkdir(DR.'/data/media',0700,true);
copy(dirname(__DIR__).'/data/layout.json',DR.'/data/layout.json');
putenv('SPS_SITE_URL=https://example.test');
require_once dirname(__DIR__).'/system/core/content-delivery.php';
require_once dirname(__DIR__).'/system/core/module-store.php';
require_once dirname(__DIR__).'/system/core/blocks.php';
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static array $extra=['telegram','max'];
    public static function enabled($id): bool {return in_array($id,['file_manager','site-editor','content-blocks','sitemap','feeds',...self::$extra],true);}
}
try {
    sps_storage_assert_layout();
    $db=cms_db();
    $type=cms_content_type_save($db,['type_key'=>'release-note','title'=>'Release note','revision'=>0,'enabled'=>1]);
    $t=cms_content_type($db,$type);
    $make=static fn(string $title,string $state='published',int $publishAt=0)=>cms_content_save($db,[
        'type_key'=>$type,'type_revision'=>(int)$t['revision'],'entry_id'=>'','revision'=>0,
        'title'=>$title,'body'=>'<p>Text</p>','summary'=>'Public summary','locale'=>'en','state'=>$state,
        'publish_at'=>$publishAt,'values'=>[],'sets'=>[]
    ]);
    $old=$make('Old');
    $future=$make('Future','published',time()+3600);
    $draft=$make('Draft','draft');
    $base=cms_delivery_baseline($db);
    $new=$make('New');
    $uid=cms_page_seed()['uid'];
    $id=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>1,'enabled'=>1,
        'config'=>['type'=>$type,'set'=>'','view'=>'list']]);
    $source=cms_delivery_source($db,'block-'.$id);
    ensure_delivery($source!==null,'constructor block');
    ensure_delivery(cms_delivery_item($db,$source,$draft,'en')===null,'draft denied');
    ensure_delivery(cms_delivery_item($db,$source,$future,'en')===null,'scheduled entry not due');
    ensure_delivery(cms_delivery_next($db,$source,'en','telegram','-100123',$base)===$new,'only new publication after baseline');
    $item=cms_delivery_item($db,$source,$new,'en');
    ensure_delivery($item!==null&&str_contains($item['url'],'pi_'.$id.'='.$new),'authorized placement URL');
    reject_delivery(fn()=>cms_transaction($db,fn($db)=>cms_delivery_claim($db,'telegram','-100123',$source,$new,'en',str_repeat('f',64),false)));
    ensure_delivery(cms_delivery_receipt($db,'telegram','-100123',$new)===null,'stale proof rolls back reservation');
    reject_delivery(fn()=>cms_transaction($db,fn($db)=>cms_delivery_claim($db,'unregistered','-100123',$source,$new,$item['language']??'en',$item['proof'],false)));
    $claim=cms_transaction($db,fn($db)=>cms_delivery_claim($db,'telegram','-100123',$source,$new,'en',$item['proof'],false));
    ensure_delivery($claim!==null&&cms_delivery_receipt($db,'telegram','-100123',$new)['status']==='pending','reservation before transport');
    $eventSubject=cms_external_receipt_subject('content.delivery',$new,$claim['attempt']);
    $phases=static fn(string $subject)=>cms_query($db,'SELECT kind FROM core_operation_events WHERE subject=? ORDER BY event_id',[$subject])->fetchAll(PDO::FETCH_COLUMN);
    ensure_delivery($phases($eventSubject)===['external.started'],'shared journal reservation');
    $publicGeneration=cms_core_event_generation($db,'public.catalog.changed');
    ensure_delivery(cms_delivery_next($db,$source,'en','telegram','-100123',$base)===null,'pending never automatically retried');
    reject_delivery(fn()=>cms_transaction($db,fn($db)=>cms_delivery_claim($db,'telegram','-100123',$source,$new,'en',$item['proof'],false)));
    reject_delivery(fn()=>cms_delivery_finish($db,'telegram','-100123',$new,str_repeat('0',32),'sent'));
    cms_delivery_finish($db,'telegram','-100123',$new,$claim['attempt'],'rejected');
    ensure_delivery($phases($eventSubject)===['external.started','external.failed'],'shared journal terminal');
    reject_delivery(fn()=>cms_delivery_finish($db,'telegram','-100123',$new,$claim['attempt'],'sent'));
    ensure_delivery($phases($eventSubject)===['external.started','external.failed'],'no duplicate terminal receipt');
    ensure_delivery(cms_delivery_next($db,$source,'en','telegram','-100123',$base)===null,'rejected never automatically retried');
    $retry=cms_transaction($db,fn($db)=>cms_delivery_claim($db,'telegram','-100123',$source,$new,'en',$item['proof'],false));
    ensure_delivery($retry['attempt']!==$claim['attempt'],'manual retry new attempt');
    $retrySubject=cms_external_receipt_subject('content.delivery',$new,$retry['attempt']);
    $db->beginTransaction();
    cms_delivery_finish($db,'telegram','-100123',$new,$retry['attempt'],'sent','123');
    $db->rollBack();
    ensure_delivery($phases($retrySubject)===['external.started']&&cms_delivery_receipt($db,'telegram','-100123',$new)['status']==='pending','receipt and result roll back together');
    cms_delivery_finish($db,'telegram','-100123',$new,$retry['attempt'],'sent','123');
    ensure_delivery($phases($retrySubject)===['external.started','external.completed'],'retry gets its own receipt');
    ensure_delivery(cms_core_event_generation($db,'public.catalog.changed')===$publicGeneration,'private receipts leave public generation unchanged');
    ensure_delivery(cms_transaction($db,fn($db)=>cms_delivery_claim($db,'telegram','-100123',$source,$new,'en',$item['proof'],false))===null,'sent deduplicated');
    ensure_delivery(cms_delivery_next($db,$source,'en','max','-77',$base)===$new,'service-independent receipts');
    $second=cms_transaction($db,fn($db)=>cms_delivery_claim($db,'max','-77',$source,$new,'en',$item['proof'],false));
    ensure_delivery($second!==null&&count(cms_delivery_pending($db,'max'))===1,'old channel journal retained');
    // Common publisher, real SQLite receipts and a fixture transport.
    require_once dirname(__DIR__).'/system/messaging/publication.php';
    putenv('SPS_TELEGRAM_BOT_TOKEN=1:fixture');
    Module::$extra=['telegram'];
    sps_bot_lock(static fn()=>cms_messaging_configure('telegram','-100999','',false,'block-'.$id,'en'));
    $calls=0;
    $send=static function(string $service,string $channel,string $text,bool $preview,string $token) use($db,$new,&$calls): array {
        ensure_delivery(!$db->inTransaction()&&$service==='telegram'&&$channel==='-100999'&&$preview&&$token==='1:fixture','transport outside DB transaction');
        ensure_delivery(cms_delivery_receipt($db,$service,$channel,$new)['status']==='pending','actual reservation before transport');
        ++$calls;return ['ok'=>true,'message_id'=>'fixture-confirmed'];
    };
    $publish=static fn()=>cms_messaging_publish('telegram',$new,'block-'.$id,'en',$item['proof'],false,'-100999',$send);
    ensure_delivery($publish()==='sent'&&$calls===1,'common publisher confirms');
    ensure_delivery(cms_delivery_receipt($db,'telegram','-100999',$new)['message_id']==='fixture-confirmed','actual persisted receipt');
    ensure_delivery($publish()==='already'&&$calls===1,'common publisher prevents duplicate');
    $configuration=cms_messaging_settings('telegram');Module::$extra=[];
    ensure_delivery($publish()==='disabled'&&cms_messaging_auto_next('telegram')===null&&$calls===1,'disabled module stops new publication');
    ensure_delivery(cms_messaging_settings('telegram')===$configuration,'disabled module preserves settings');
    putenv('SPS_TELEGRAM_BOT_TOKEN');
    cms_query($db,"UPDATE core_content_access SET visibility='registered' WHERE type_key=?",[$type]);
    ensure_delivery(cms_delivery_source($db,'block-'.$id)===null,'private structure denied');
    ensure_delivery(cms_delivery_item($db,$source,$new,'en')===null,'stale source cannot read closed type');
    cms_delivery_finish($db,'max','-77',$new,$second['attempt'],'sent','mid-1');
    ensure_delivery(cms_delivery_pending($db,'max')===[],'reconciliation independent of publication visibility');
    ensure_delivery(cms_delivery_text("Title\nx","  Summary   text ",'https://example.test/')==="Title x\n\nSummary text\n\nhttps://example.test/",'plain message');
    reject_delivery(fn()=>cms_delivery_text('Title','','http://example.test/'));
    echo "PASS: delivery source, publication baseline, stale proof, claims, retry, ACL and receipts\n";
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir($root);
}
