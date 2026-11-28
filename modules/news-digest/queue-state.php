<?php
// One exclusive editorial state per imported item. The durable publication
// receipt takes precedence over old flags. Announcements have their own queue.
function sps_digest_queue_partition(array $items,array $published,callable $isReady,?callable $exclusion=null): array {
    $queues=['pending'=>[],'ready'=>[],'published'=>[],'dismissed'=>[]];
    if ($exclusion!==null) $queues['excluded']=[];
    foreach ($items as $id=>$item) {
        if (($item['kind'] ?? '')==='event') continue;
        if (isset($published[$id]) || !empty($item['published'])) $stage='published';
        elseif (!empty($item['dismissed'])) $stage='dismissed';
        elseif ($exclusion!==null && ($reason=$exclusion($item,$id))!=='') {$stage='excluded';$item['exclusion_reason']=$reason;}
        else $stage=$isReady($item)?'ready':'pending';
        $queues[$stage][$id]=$item;
    }
    return $queues;
}
