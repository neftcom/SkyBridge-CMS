<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/news-digest/queue-order.php';
$n=0;
function queue_check($ok,$message) {global $n;if (!$ok) throw new LogicException($message);++$n;}
$items=[
    'a'=>['added'=>100,'review'=>['matches'=>[['score'=>90]]]],
    'b'=>['added'=>300,'review'=>['matches'=>[['score'=>70],['score'=>95]]]],
    'c'=>['added'=>400,'review'=>null],
    'd'=>['added'=>200,'review'=>['matches'=>[['score'=>95]]]],
    'e'=>['added'=>200,'review'=>['matches'=>[['score'=>95]]]],
];
$expected=['relevance'=>['b','d','e','a','c'],'newest'=>['c','b','d','e','a'],'oldest'=>['a','d','e','b','c']];
foreach ($expected as $mode=>$ids) {
    queue_check(sps_digest_sort_input($mode)===$mode,'accepted order');
    $sorted=sps_digest_sort_queue($items,$mode);
    queue_check(array_keys($sorted)===$ids,'correct order and stable ties: '.$mode);
    foreach ($sorted as $id=>$item) queue_check($items[$id]===$item,'candidate unchanged');
}
foreach ([null,[],1,'','unknown'] as $invalid) {
    queue_check(sps_digest_sort_order($invalid)==='relevance','legacy/default order');
    try {sps_digest_sort_input($invalid);throw new LogicException('invalid order accepted');}
    catch (InvalidArgumentException $expectedError) {queue_check(true,'invalid order refused');}
}
queue_check(sps_digest_sort_queue([],'relevance')===[],'empty queue');
queue_check(array_keys(sps_digest_sort_queue($items,'legacy'))===$expected['relevance'],'invalid stored preference fallback');
echo "PASS: $n queue ordering, candidate identity and validation checks.\n";
