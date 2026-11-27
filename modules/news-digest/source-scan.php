<?php
require_once __DIR__.'/event-candidates.php';
require_once __DIR__.'/source-read.php';
// Each call is limited to one configured source. Network failures remain visible;
// no failed request can be interpreted as an empty successful check.
function sps_digest_probe_source($source,$fetch='sps_digest_fetch_document'): array {
    $state=sps_digest_read();
    if (!is_string($source) || !in_array($source,$state['sources'],true))
        throw new InvalidArgumentException('Источник отсутствует в настройках.');
    $type=$state['source_types'][$source] ?? 'auto';
    $read=sps_digest_read_source($source,$type,10,$fetch,$state);
    $selected=sps_digest_scan_select(sps_digest_merge_listings($read['lists']),10);
    return ['source'=>$source,'found'=>$selected['found'],'type'=>$type,
        'fallback'=>$read['fallback'],'errors'=>$read['errors'],'warnings'=>$read['warnings'],'disabled'=>$read['disabled'] ?? false];
}
function sps_digest_scan_source($source,?int $limit,$fetch='sps_digest_fetch_document'): array {
    $state=sps_digest_read();
    if (!is_string($source) || !in_array($source,$state['sources'],true))
        throw new RuntimeException('Источник отсутствует в настройках.');
    $type=$state['source_types'][$source] ?? 'auto';
    $read=sps_digest_read_source($source,$type,$limit,$fetch,$state);
    $lists=$read['lists'];$errors=$read['errors'];
    $all=sps_digest_merge_listings($lists);
    $allowed=[];$filtered=0;$duplicates=0;$seen=[];
    foreach ($all as $entry) {
        if (sps_digest_filter_reason($entry,$state)!=='') {++$filtered;continue;}
        $keys=sps_digest_import_keys($entry);$keys[]='raw:'.$entry['url'];
        if (array_intersect_key($seen,array_fill_keys($keys,true))) {++$duplicates;continue;}
        foreach ($keys as $key) $seen[$key]=true;
        $allowed[]=$entry;
    }
    $selected=sps_digest_scan_select($allowed,$limit);
    $entries=$selected['entries'];$events=sps_digest_event_published();
    $rows=sps_digest_news_rows();$published=sps_digest_published_news($rows);
    $oldLinks=sps_digest_legacy_document_links($rows);
    $add=[];$seenPublished=0;
    foreach ($entries as $entry) {
        $id=hash('sha256',$entry['url']);
        if (isset($published[$id]) || isset($oldLinks[sps_digest_document_identity($entry['url'])]) || (($entry['kind'] ?? '')==='event' && isset($events[sps_digest_event_key($entry['url'])]))) {++$seenPublished;continue;}
        $add[]=$entry;
    }
    $import=$add?sps_digest_import_result($add,[$source,$type]):['added'=>0,'updated'=>0,'inactive'=>0,'ids'=>[],'known'=>0,'published'=>0];
    return ['found'=>count($all),'selected'=>count($entries),'added'=>$import['added'],
        'known'=>$import['known'],'updated'=>$import['updated'],
        'published'=>$seenPublished+$import['published'],'past'=>$import['inactive'],'ids'=>$import['ids'],
        'filtered'=>$filtered+($import['filtered'] ?? 0),'duplicates'=>$duplicates+($import['duplicates'] ?? 0),'disabled'=>$read['disabled'] ?? false,
        'order'=>$selected['order'],'errors'=>$errors,'warnings'=>$read['warnings'],'fallback'=>$read['fallback'],'type'=>$type];
}
function sps_digest_scan_telegram(?int $limit): array {
    $s=sps_digest_read();$groups=[];$ids=[];$found=0;
    $blocked=sps_digest_blocked($s,sps_digest_published_news());
    foreach ($s['items'] as $id=>$item) {
        if (!str_starts_with($item['kind'] ?? '','telegram-') || isset($blocked[$id]) || sps_digest_filter_reason($item,$s)!=='') continue;
        $groups[$item['telegram_channel_id'] ?? $item['source']][]=$item+['scan_id'=>$id];
    }
    foreach ($groups as $items) {
        usort($items,static fn($a,$b)=>(($b['telegram_message_id'] ?? 0)<=>($a['telegram_message_id'] ?? 0)) ?: strcmp($b['date'],$a['date']));
        $found+=count($items);
        foreach ($limit===null?$items:array_slice($items,0,$limit) as $item) $ids[]=$item['scan_id'];
    }
    return ['found'=>$found,'selected'=>count($ids),'added'=>0,'known'=>count($ids),
        'published'=>0,'past'=>0,'ids'=>$ids,'order'=>'stored','errors'=>[],'type'=>'telegram'];
}
function sps_digest_scan_item_status(string $id): array {
    $s=sps_digest_read();$item=$s['items'][$id] ?? null;
    if (!$item) return ['status'=>'missing'];
    if (($item['kind'] ?? '')==='event') {
        if (sps_digest_filter_reason($item,$s)!=='') return ['status'=>'filtered'];
        $today=(new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        return ['status'=>sps_digest_event_inactive($item,$today)?'inactive-event':'event'];
    }
    if (isset(sps_digest_published_news()[$id]) || !empty($item['published'])) return ['status'=>'published'];
    if (!empty($item['dismissed'])) return ['status'=>'dismissed'];
    if (sps_digest_filter_reason($item,$s)!=='') return ['status'=>'filtered'];
    if (isset(sps_digest_blocked($s,sps_digest_published_news())[$id])) return ['status'=>'duplicate'];
    if (!sps_digest_ai_allowed($item,$s)) return ['status'=>'restricted'];
    $profile=sps_digest_profile($s['topics'],sps_ai_prompt('digest'),$s);
    if (!sps_digest_manual($item) && ($item['review']['profile'] ?? '')!==$profile) return ['status'=>'score'];
    if (!sps_digest_manual($item) && !sps_digest_review_supported($item)) return ['status'=>'rejected'];
    return ['status'=>sps_digest_draft_current($item,$s,$profile)?'ready':'draft'];
}
