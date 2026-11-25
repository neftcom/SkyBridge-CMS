<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/news-digest/queue-state.php';
$n=0;
function check($ok,$message) {global $n;if (!$ok) throw new LogicException($message);++$n;}
$items=[
    'incoming'=>['kind'=>'rss','published'=>[],'dismissed'=>false,'draft'=>false],
    'draft'=>['kind'=>'rss','published'=>[],'dismissed'=>false,'draft'=>true],
    'stale'=>['kind'=>'rss','published'=>[],'dismissed'=>false,'draft'=>false],
    'manual'=>['kind'=>'manual','published'=>[],'dismissed'=>false,'draft'=>true],
    'done'=>['kind'=>'rss','published'=>[],'dismissed'=>false,'draft'=>true],
    'catalog'=>['kind'=>'rss','published'=>['topic'],'dismissed'=>false,'draft'=>false],
    'deferred'=>['kind'=>'rss','published'=>[],'dismissed'=>true,'draft'=>true],
    'old-flags'=>['kind'=>'rss','published'=>[],'dismissed'=>true,'draft'=>true],
    'event'=>['kind'=>'event','published'=>[],'dismissed'=>false,'draft'=>true]
];
$receipts=['done'=>'news-one','old-flags'=>'news-two'];
$called=0;
$ready=static function($item) use(&$called) {++$called;return $item['draft'];};
$queues=sps_digest_queue_partition($items,$receipts,$ready);
check(array_keys($queues['pending'])===['incoming','stale'],'incoming excludes ready');
check(array_keys($queues['ready'])===['draft','manual'],'ready candidates only');
check(array_keys($queues['published'])===['done','catalog','old-flags'],'published takes precedence');
check(array_keys($queues['dismissed'])===['deferred'],'deferred not ready');
check($called===4,'readiness called only for active news');
$seen=[];foreach ($queues as $queue) foreach ($queue as $id=>$item) {
    check(!isset($seen[$id]),'exclusive state');
    check($item===$items[$id],'no mutation');
    $seen[$id]=true;
}
check(count($seen)===count($items)-1 && !isset($seen['event']),'events separated');
$items['draft']['draft']=false;
$items['deferred']['dismissed']=false;
$queues=sps_digest_queue_partition($items,$receipts,$ready);
check(isset($queues['pending']['draft']),'stale draft returns to incoming');
check(isset($queues['ready']['deferred']),'return to current stage');
echo "PASS: $n exclusive news queue checks.\n";
