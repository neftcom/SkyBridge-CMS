<?php
// The receipt is not a publication flag. Events are external metadata like other sources.
function sps_digest_queue_classify(string $id,array $item,array $receipts,callable $isReady,?callable $exclusion=null): array {
    if (isset($receipts[$id])) return ['transferred',''];
    if (!empty($item['dismissed'])) return ['dismissed',''];
    if ($exclusion!==null&&($reason=$exclusion($item,$id))!=='') return ['excluded',$reason];
    return [$isReady($item)?'ready':'pending',''];
}
function sps_digest_queue_partition(array $items,array $receipts,callable $isReady,?callable $exclusion=null): array {
    $queues=['pending'=>[],'ready'=>[],'transferred'=>[],'dismissed'=>[],'excluded'=>[]];
    foreach($items as $id=>$item) {
        [$stage,$reason]=sps_digest_queue_classify($id,$item,$receipts,$isReady,$exclusion);
        if($reason!=='') $item['exclusion_reason']=$reason;
        $queues[$stage][$id]=$item;
    }
    return $queues;
}
