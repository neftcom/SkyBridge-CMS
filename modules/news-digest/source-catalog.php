<?php
require_once __DIR__.'/search-policy.php';
require_once dirname(__DIR__,2).'/system/site-profile.php';
// Deploy new sources once, preserving existing settings and later edits.
function sps_digest_added_sources(): array {
    return [
        'https://regulation.gov.ru/api/public/Rss/'=>'rss',
        'https://protect.gost.ru/'=>'page',
        'https://publication.pravo.gov.ru/documents/block/foiv090'=>'page',
        'https://publication.pravo.gov.ru/documents/block/foiv098'=>'page',
        'https://publication.pravo.gov.ru/documents/block/foiv274'=>'page',
        'https://publication.pravo.gov.ru/documents/block/foiv325'=>'page',
        'https://www.minstroyrf.gov.ru/docs/'=>'page',
        'https://nelin.ru/'=>'event',
    ];
}
function sps_digest_source_identity(string $url): string {
    return rtrim(preg_replace('~^http://(?=publication\.pravo\.gov\.ru/documents/block/foiv(?:090|098|274|325)/?$)~i','https://',$url) ?? $url,'/');
}
function sps_digest_upgrade_sources(array $state): array {
    if (($state['source_catalog_revision'] ?? 0)>=1) return $state;
    if (sps_site_is_generic()) {$state['source_catalog_revision']=1;return $state;}
    $known=[];
    foreach ($state['sources'] as $url) $known[sps_digest_source_identity($url)]=$url;
    foreach (sps_digest_added_sources() as $url=>$type) {
        $key=sps_digest_source_identity($url);
        if (isset($known[$key])) {
            $stored=$known[$key];
            if (str_starts_with($stored,'http://') && str_starts_with($key,'https://')) {
                $state['sources']=array_map(static fn($v)=>$v===$stored?$url:$v,$state['sources']);
                $state['source_types'][$url]=$state['source_types'][$stored] ?? $type;
                unset($state['source_types'][$stored]);$stored=$url;
            }
            if (($state['source_types'][$stored] ?? 'auto')==='auto') $state['source_types'][$stored]=$type;
            continue;
        }
        $state['sources'][]=$url;$state['source_types'][$url]=$type;
    }
    $state['sources']=array_values(array_unique($state['sources']));
    $state['topics']['normative-engineering'] ??= ['name'=>'Нормативные документы и стандарты',
        'criteria'=>'Проекты и опубликованные документы, стандарты и изменения, относящиеся к инженерным изысканиям, проектированию, строительству, экспертизе, геомеханике, промышленной безопасности, горным и подземным сооружениям, техническому контролю и мониторингу. Не включать документы без существенной связи с этими направлениями.'];
    $state['source_catalog_revision']=1;
    return $state;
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
function sps_digest_require_source(array $state,string $source,string $type): void {
    if (!in_array($source,$state['sources'],true) || ($state['source_types'][$source] ?? 'auto')!==$type || !sps_digest_source_active($state,$source,$type))
        throw new RuntimeException('Источник или его тип изменились. Повторите проверку.');
}
