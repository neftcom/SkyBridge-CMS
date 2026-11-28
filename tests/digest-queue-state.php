<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/news-digest/queue-state.php';
$n=0;
function check($ok,$message) {global $n;if (!$ok) throw new LogicException($message);++$n;}
$items=[
    'incoming'=>['kind'=>'rss','dismissed'=>false,'draft'=>false],
    'draft'=>['kind'=>'rss','dismissed'=>false,'draft'=>true],
    'stale'=>['kind'=>'rss','dismissed'=>false,'draft'=>false],
    'manual'=>['kind'=>'manual','dismissed'=>false,'draft'=>true],
    'done'=>['kind'=>'rss','dismissed'=>false,'draft'=>true],
    'deferred'=>['kind'=>'rss','dismissed'=>true,'draft'=>true],
    'deleted'=>['kind'=>'rss','dismissed'=>true,'draft'=>false],
    'event'=>['kind'=>'event','dismissed'=>false,'draft'=>true],
    'inactive-event'=>['kind'=>'event','dismissed'=>false,'draft'=>false],
    'denied'=>['kind'=>'telegram-reference','dismissed'=>false,'draft'=>false]
];
$receipts=['done'=>['entry_id'=>'c-object','state'=>'draft'],'deleted'=>['entry_id'=>null,'state'=>null]];
$called=0;
$ready=static function($item) use(&$called) {++$called;return $item['draft'];};
$exclude=static fn($item,$id)=>in_array($id,['inactive-event','denied'],true)?'unavailable':'';
$queues=sps_digest_queue_partition($items,$receipts,$ready,$exclude);
check(array_keys($queues['pending'])===['incoming','stale'],'incoming excludes ready');
check(array_keys($queues['ready'])===['draft','manual','event'],'ready includes events');
check(array_keys($queues['transferred'])===['done','deleted'],'receipt precedence even for draft or deleted');
check(array_keys($queues['dismissed'])===['deferred'],'deferred separate');
check(array_keys($queues['excluded'])===['inactive-event','denied'],'excluded separate');
check($called===5,'readiness only active allowed candidates');
$seen=[];foreach ($queues as $queue) foreach ($queue as $id=>$item) {
    check(!isset($seen[$id]),'exclusive state');
    unset($item['exclusion_reason']);check($item===$items[$id],'no mutation');
    $seen[$id]=true;
}
check(count($seen)===count($items),'every item classified');
$items['draft']['draft']=false;$items['deferred']['dismissed']=false;
$queues=sps_digest_queue_partition($items,$receipts,$ready,$exclude);
check(isset($queues['pending']['draft']),'stale draft returns to incoming');
check(isset($queues['ready']['deferred']),'return to current stage');
echo "PASS: $n exclusive import queue checks.\n";
