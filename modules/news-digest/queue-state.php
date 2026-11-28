<?php
// The receipt is not a publication flag. Events are external metadata like other sources.
function sps_digest_queue_partition(array $items,array $receipts,callable $isReady,?callable $exclusion=null): array {
    $queues=['pending'=>[],'ready'=>[],'transferred'=>[],'dismissed'=>[],'excluded'=>[]];
    foreach($items as $id=>$item) {
        if (isset($receipts[$id])) $stage='transferred';
        elseif (!empty($item['dismissed'])) $stage='dismissed';
        elseif ($exclusion!==null&&($reason=$exclusion($item,$id))!=='') {$stage='excluded';$item['exclusion_reason']=$reason;}
        else $stage=$isReady($item)?'ready':'pending';
        $queues[$stage][$id]=$item;
    }
    return $queues;
}
