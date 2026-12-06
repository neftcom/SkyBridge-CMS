<?php
require_once __DIR__.'/search-policy.php';
// The administrator configures sources; the distribution adds none.
function sps_digest_source_identity(string $url): string {
    return rtrim($url,'/');
}
function sps_digest_listing_pages(string $url,?array $state=null): array {
    if (rtrim($url,'/')!=='https://protect.gost.ru') return [$url];
    $sections=$state===null?['gost'=>true,'sp'=>true]:sps_digest_policy($state)['sections'];
    $pages=[];
    if (!empty($sections['gost'])) $pages=array_merge($pages,['https://protect.gost.ru/gost/','https://protect.gost.ru/gost/changes']);
    if (!empty($sections['sp'])) $pages=array_merge($pages,['https://protect.gost.ru/sp/','https://protect.gost.ru/sp/changes']);
    return $pages;
}
function sps_digest_scan_limit($raw): ?int {
    if ($raw==='all') return null;
    if (is_int($raw)) $raw=(string)$raw;
    if (!is_string($raw) || !in_array($raw,['5','10','20','50','100'],true))
        throw new InvalidArgumentException('Выберите количество публикаций на источник.');
    return (int)$raw;
}
function sps_digest_scan_select(array $entries,?int $limit): array {
    $unique=[];
    foreach ($entries as $entry) {
        if (!is_array($entry) || !is_string($entry['url'] ?? null) || $entry['url']==='') continue;
        if (!isset($unique[$entry['url']])) $unique[$entry['url']]=$entry;
    }
    $entries=array_values($unique);$dated=$entries!==[];
    foreach ($entries as $entry) if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$entry['date'] ?? '')) {$dated=false;break;}
    if ($dated) usort($entries,static fn($a,$b)=>strcmp($b['date'],$a['date']));
    return ['found'=>count($entries),'order'=>$dated?'date':'source',
        'entries'=>$limit===null?$entries:array_slice($entries,0,$limit)];
}
function sps_digest_merge_listings(array $lists): array {
    $out=[];$max=0;
    foreach ($lists as $list) $max=max($max,count($list));
    for ($i=0;$i<$max;++$i) foreach ($lists as $list) if (isset($list[$i])) $out[]=$list[$i];
    return $out;
}

// The network request runs outside the catalog lock. Before importing its
// result, check that the configured source and its parser still match.
function sps_digest_settings_fingerprint(array $state): string {
    return hash('sha256',serialize([sps_digest_policy_revision($state),$state['topics']??[],
        $state['telegram_ai_permissions']??[]]));
}
function sps_digest_scan_stamp(array $state,string $source,string $type): string {
    return hash('sha256',serialize([$source,$type,sps_digest_policy_revision($state),$state['settings_epoch']??'']));
}
function sps_digest_require_source(array $state,string $source,string $type,?string $stamp=null): void {
    if (!in_array($source,$state['sources'],true) || ($state['source_types'][$source] ?? 'auto')!==$type || !sps_digest_source_active($state,$source,$type) ||
        ($stamp!==null&&!hash_equals(sps_digest_scan_stamp($state,$source,$type),$stamp)))
        throw new RuntimeException('Источник или его тип изменились. Повторите проверку.');
}
