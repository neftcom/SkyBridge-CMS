<?php
require_once __DIR__.'/event-candidates.php';
// Each call is limited to one configured source. Network failures remain visible;
// no failed request can be interpreted as an empty successful check.
function sps_digest_scan_source($source,?int $limit,$fetch='sps_digest_fetch'): array {
    $state=sps_digest_read();
    if (!is_string($source) || !in_array($source,$state['sources'],true))
        throw new RuntimeException('Источник отсутствует в настройках.');
    $type=$state['source_types'][$source] ?? 'auto';
    $lists=[];$errors=[];
    foreach (sps_digest_listing_pages($source) as $page) {
        try {
            $body=$fetch($page);
            if (!is_string($body)) throw new RuntimeException('Неверный ответ источника.');
            $lists[]=$type==='page'||$type==='event'
                ?sps_digest_page_parse($body,$page,$source,$type==='event')
                :sps_digest_read_feed($body,$source,$type);
        } catch (Throwable $e) {$errors[]=['source'=>$page,'error'=>$e->getMessage()];}
    }
    if (!$lists) throw new RuntimeException(implode(' · ',array_column($errors,'error')));
    $selected=sps_digest_scan_select(sps_digest_merge_listings($lists),$limit);
    $entries=$selected['entries'];$events=sps_digest_event_published();$published=sps_digest_published_news();
    $oldLinks=sps_digest_legacy_document_links();
    $ids=[];$add=[];$seenPublished=0;$past=0;
    $today=(new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
    foreach ($entries as $entry) {
        $id=hash('sha256',$entry['url']);
        if (isset($published[$id]) || isset($oldLinks[sps_digest_document_identity($entry['url'])]) || (($entry['kind'] ?? '')==='event' && isset($events[sps_digest_event_key($entry['url'])]))) {++$seenPublished;continue;}
        if (($entry['kind'] ?? '')==='event' && ($entry['event_date'] ?? '')!=='' && $entry['event_date']<$today) {++$past;continue;}
        $ids[]=$id;$add[]=$entry;
    }
    $added=$add?sps_digest_import($add):0;
    return ['found'=>$selected['found'],'selected'=>count($entries),'added'=>$added,
        'known'=>count($add)-$added,'published'=>$seenPublished,'past'=>$past,'ids'=>$ids,
        'order'=>$selected['order'],'errors'=>$errors,'type'=>$type];
}
function sps_digest_scan_telegram(?int $limit): array {
    $s=sps_digest_read();$groups=[];$ids=[];$found=0;
    foreach ($s['items'] as $id=>$item) {
        if (!str_starts_with($item['kind'] ?? '','telegram-')) continue;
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
    if (($item['kind'] ?? '')==='event') return ['status'=>'event'];
    if (isset(sps_digest_published_news()[$id]) || !empty($item['published'])) return ['status'=>'published'];
    if (!empty($item['dismissed'])) return ['status'=>'dismissed'];
    if (!sps_digest_ai_allowed($item,$s)) return ['status'=>'restricted'];
    $profile=sps_digest_profile($s['topics'],sps_ai_prompt('digest'));
    if (!sps_digest_manual($item) && ($item['review']['profile'] ?? '')!==$profile) return ['status'=>'score'];
    if (!sps_digest_manual($item) && !sps_digest_review_supported($item)) return ['status'=>'rejected'];
    return ['status'=>sps_digest_draft_current($item,$s)?'ready':'draft'];
}
