<?php
// Conservative cross-source identities. Do not equate different editions by approximate title.
function sps_digest_canonical_url(string $raw): string {
    $p=parse_url(trim(html_entity_decode($raw,ENT_QUOTES|ENT_HTML5,'UTF-8')));
    if (!is_array($p) || !in_array(strtolower($p['scheme'] ?? ''),['http','https'],true)
        || empty($p['host']) || isset($p['user']) || isset($p['pass'])) return '';
    $path=$p['path'] ?? '/';$query=[];
    foreach (explode('&',$p['query'] ?? '') as $part) {
        if ($part==='') continue;
        $name=strtolower(rawurldecode(explode('=',$part,2)[0]));
        if (str_starts_with($name,'utm_') || in_array($name,['fbclid','gclid','yclid','mc_cid','mc_eid'],true)) continue;
        $query[]=$part;
    }
    sort($query,SORT_STRING);
    if (rtrim($path,'/')==='' && !$query) return '';
    return 'url:'.strtolower($p['host']).(isset($p['port']) && !in_array($p['port'],[80,443],true)?':'.$p['port']:'')
        .rtrim($path,'/').($query?'?'.implode('&',$query):'');
}
function sps_digest_normalized(string $text): string {
    return trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',sps_search_fold(html_entity_decode(strip_tags($text),ENT_QUOTES|ENT_HTML5,'UTF-8'))) ?? '');
}
function sps_digest_fingerprints(array $item): array {
    if (($item['kind'] ?? '')==='event') return [];
    $keys=[];$url=sps_digest_canonical_url((string)($item['url'] ?? ''));
    if ($url!=='') $keys[]=$url;
    $stable=function_exists('sps_digest_document_identity')?sps_digest_document_identity((string)($item['url'] ?? '')):'';
    // Different official document IDs can be separate acts or amendments even with identical headings.
    if ($stable!=='' && preg_match('/^(?:pravo|regulation|standard|minstroy):/',$stable)) return $keys;
    $title=sps_digest_normalized((string)($item['title'] ?? ''));$date=(string)($item['date'] ?? '');
    if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/D',$date,$m)) $date=$m[3].'-'.$m[2].'-'.$m[1];
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date) && preg_match_all('/[\p{L}\p{N}]+/u',$title)>=6 && strlen($title)>=40)
        $keys[]='title-date:'.hash('sha256',$title."\0".$date);
    $body=sps_digest_normalized((string)($item['source_text'] ?? ''));
    if (strlen($body)>=300 && preg_match_all('/[\p{L}\p{N}]+/u',$title)>=4)
        $keys[]='text:'.hash('sha256',$title."\0".$body."\0".$date);
    return $keys;
}
function sps_digest_duplicate_ids(array $items,array $published,array $archive=[],?array $state=null): array {
    $ids=array_keys($items);$ranks=[];
    foreach ($items as $id=>$item) $ranks[$id]=isset($published[$id])?0:
        (!empty($item['dismissed'])?1:($state!==null && sps_digest_filter_reason($item,$state)!==''?3:2));
    usort($ids,static function($a,$b) use($items,$ranks) {
        return ($ranks[$a]<=>$ranks[$b]) ?: (($items[$a]['added'] ?? 0)<=>($items[$b]['added'] ?? 0)) ?: strcmp($a,$b);
    });
    $seen=[];$out=[];
    foreach ($ids as $id) {
        $item=$items[$id];
        $keys=sps_digest_import_keys($item);
        if (!isset($published[$id])) {
            foreach ($keys as $key) if (isset($archive[$key]) || isset($seen[$key])) {$out[$id]=true;break;}
        }
        foreach ($keys as $key) $seen[$key]=true;
    }
    return $out;
}
function sps_digest_blocked(array $state,array $receipts): array {
    $blocked=sps_digest_duplicate_ids($state['items'],$receipts,[],$state);
    $aliases=sps_digest_receipt_aliases();
    foreach($state['items'] as $id=>$item)
        if (!isset($receipts[$id])&&sps_digest_alias_receipt($item,$aliases)) $blocked[$id]=true;
    return $blocked;
}
