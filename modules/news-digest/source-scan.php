<?php
require_once __DIR__.'/feeds.php';
require_once __DIR__.'/source-read.php';
require_once __DIR__.'/scan-checkpoint.php';
// Each call is limited to one configured source. Network failures remain visible;
// no failed request can be interpreted as an empty successful check.
function sps_digest_probe_source($source,$fetch='sps_digest_fetch_document'): array {
    $state=sps_digest_header();
    if (!is_string($source) || !in_array($source,$state['sources'],true))
        throw new InvalidArgumentException('Источник отсутствует в настройках.');
    $type=$state['source_types'][$source] ?? 'auto';
    $read=sps_digest_read_source($source,$type,10,$fetch,$state);
    $selected=sps_digest_scan_select(sps_digest_merge_listings($read['lists']),10);
    $live=sps_digest_header();
    if (sps_digest_scan_stamp($live,$source,$type)!==sps_digest_scan_stamp($state,$source,$type))
        throw new RuntimeException('Source settings changed during probe.');
    return ['source'=>$source,'found'=>$selected['found'],'type'=>$type,
        'fallback'=>$read['fallback'],'errors'=>$read['errors'],'warnings'=>$read['warnings'],'disabled'=>$read['disabled'] ?? false];
}
function sps_digest_scan_source($source,?int $limit,$fetch='sps_digest_fetch_document'): array {
    $state=sps_digest_header();
    if (!is_string($source) || !in_array($source,$state['sources'],true))
        throw new RuntimeException('Источник отсутствует в настройках.');
    $type=$state['source_types'][$source] ?? 'auto';
    if (!sps_digest_source_active($state,$source,$type)) return sps_digest_scan_disabled($type);
    $stamp=sps_digest_scan_stamp($state,$source,$type);$started=sps_digest_scan_clock();
    try {$collected=sps_digest_scan_collect($source,$type,$limit,$fetch,$state);}
    catch(Throwable $e) {
        sps_digest_change(static function(array &$live) use($source,$type,$stamp,$started): void {
            sps_digest_require_source($live,$source,$type,$stamp);
            sps_digest_record_scan($live,$source,$type,$stamp,$started,'unavailable',[]);
        },null,[]);
        throw $e;
    }
    return sps_digest_change(static fn(array &$live,PDO $db)=>sps_digest_scan_apply($live,$source,$type,$stamp,$started,$collected,$db),null,sps_digest_import_selection($collected['entries']));
}
function sps_digest_scan_disabled(string $type): array {
    return ['found'=>0,'selected'=>0,'added'=>0,'known'=>0,'updated'=>0,'transferred'=>0,'past'=>0,'ids'=>[],
        'filtered'=>0,'duplicates'=>0,'disabled'=>true,'order'=>'source','errors'=>[],'warnings'=>[],'fallback'=>null,'type'=>$type];
}
function sps_digest_scan_collect(string $source,string $type,?int $limit,callable $fetch,array $state): array {
    $read=sps_digest_read_source($source,$type,$limit,$fetch,$state);
    $lists=$read['lists'];$errors=$read['errors'];
    $all=sps_digest_merge_listings($lists);
    $allowed=[];$filtered=0;$duplicates=0;$seen=[];
    foreach ($all as $entry) {
        if (sps_digest_filter_issue($entry,$state)!==null) {++$filtered;continue;}
        $keys=sps_digest_import_keys($entry);$keys[]='raw:'.$entry['url'];
        if (array_intersect_key($seen,array_fill_keys($keys,true))) {++$duplicates;continue;}
        foreach ($keys as $key) $seen[$key]=true;
        $allowed[]=$entry;
    }
    $selected=sps_digest_scan_select($allowed,$limit);
    $entries=$selected['entries'];
    return ['entries'=>$entries,'found'=>count($all),'selected'=>count($entries),'filtered'=>$filtered,'duplicates'=>$duplicates,
        'disabled'=>$read['disabled']??false,'order'=>$selected['order'],'errors'=>$errors,'warnings'=>$read['warnings'],'fallback'=>$read['fallback'],'type'=>$type];
}
function sps_digest_scan_apply(array &$state,string $source,string $type,string $stamp,int $started,array $collected,?PDO $db=null): array {
    sps_digest_require_source($state,$source,$type,$stamp);
    if (class_exists('Module')&&!Module::enabled('news-digest')) throw new DomainException('Digest module disabled.');
    sps_digest_scan_order_guard($state,$source,$started);
    $import=sps_digest_import_inside($state,$collected['entries'],[$source,$type,$stamp],$db);
    $result=['found'=>$collected['found'],'selected'=>$collected['selected'],'added'=>$import['added'],
        'known'=>$import['known'],'updated'=>$import['updated'],
        'transferred'=>$import['transferred'],'past'=>$import['inactive'],'ids'=>$import['ids'],
        'filtered'=>$collected['filtered']+($import['filtered'] ?? 0),'duplicates'=>$collected['duplicates']+($import['duplicates'] ?? 0),'disabled'=>$collected['disabled'],
        'order'=>$collected['order'],'errors'=>$collected['errors'],'warnings'=>$collected['warnings'],'fallback'=>$collected['fallback'],'type'=>$type];
    sps_digest_record_scan($state,$source,$type,$stamp,$started,$result['errors']||$result['warnings']?'partial':'ok',$result);
    return $result;
}
function sps_digest_scan_telegram(?int $limit): array {
    $db=cms_db();
    return cms_transaction($db,static function(PDO $db)use($limit): array {
    $s=sps_digest_header($db);$groups=[];$ids=[];$found=0;
    $context=sps_digest_queue_context($db,$s);$receipts=$context['receipts'];$blocked=$context['blocked'];
    foreach (sps_digest_items($db,$s) as $id=>$item) {
        if (!str_starts_with($item['kind'] ?? '','telegram-') || isset($receipts[$id]) || isset($blocked[$id]) || sps_digest_filter_issue($item,$s)!==null) continue;
        $groups[$item['telegram_channel_id'] ?? $item['source']][]=['telegram_message_id'=>$item['telegram_message_id']??0,'date'=>$item['date'],'scan_id'=>$id];
    }
    foreach ($groups as $items) {
        usort($items,static fn($a,$b)=>(($b['telegram_message_id'] ?? 0)<=>($a['telegram_message_id'] ?? 0)) ?: strcmp($b['date'],$a['date']));
        $found+=count($items);
        foreach ($limit===null?$items:array_slice($items,0,$limit) as $item) $ids[]=$item['scan_id'];
    }
    return ['found'=>$found,'selected'=>count($ids),'added'=>0,'known'=>count($ids),
        'transferred'=>0,'past'=>0,'ids'=>$ids,'order'=>'stored','errors'=>[],'type'=>'telegram'];
    });
}
function sps_digest_scan_item_status(string $id): array {
    $snapshot=sps_digest_candidate_snapshot(cms_db(),$id);$s=$snapshot['state'];$item=$s['items'][$id]??null;
    if (!$item) return ['status'=>'missing'];
    $receipts=$snapshot['context']['receipts'];
    if (isset($receipts[$id])) return ['status'=>'transferred'];
    if (!empty($item['dismissed'])) return ['status'=>'dismissed'];
    if (isset($snapshot['context']['blocked'][$id])) return ['status'=>'duplicate'];
    if (($item['kind'] ?? '')==='event') {
        if (sps_digest_filter_issue($item,$s)!==null) return ['status'=>'filtered'];
        $today=date('Y-m-d');
        return ['status'=>sps_digest_event_inactive($item,$today)?'inactive-event':'event'];
    }
    if (sps_digest_filter_issue($item,$s)!==null) return ['status'=>'filtered'];
    if (!sps_digest_ai_allowed($item,$s)) return ['status'=>'restricted'];
    $profile=sps_digest_profile($s['topics'],sps_ai_prompt('digest'),$s);
    if (!sps_digest_manual($item) && ($item['review']['profile'] ?? '')!==$profile) return ['status'=>'score'];
    if (!sps_digest_manual($item) && !sps_digest_review_supported($item)) return ['status'=>'rejected'];
    return ['status'=>sps_digest_draft_current($item,$s,$profile)?'ready':'draft'];
}
