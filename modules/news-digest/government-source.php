<?php
// The portal documents /api/Rss with block and pageSize. Restrict the
// alternative to the four already configured FOIV collections.
function sps_digest_pravo_block(string $source): ?string {
    return preg_match('~^https://publication\.pravo\.gov\.ru/documents/block/(foiv(?:090|098|274|325))/?$~D',$source,$m)?$m[1]:null;
}
function sps_digest_pravo_fallback(string $source,string $type,?int $limit): ?string {
    $block=sps_digest_pravo_block($source);
    if ($block===null || !in_array($type,['page','auto'],true)) return null;
    $size=$limit===null||$limit>30?100:($limit>10?30:10);
    return 'https://publication.pravo.gov.ru/api/Rss?'.http_build_query(['block'=>$block,'pageSize'=>$size],'','&',PHP_QUERY_RFC3986);
}
function sps_digest_pravo_response_url(string $url,string $source): bool {
    $p=parse_url($url);$block=sps_digest_pravo_block($source);
    if (!$p || $block===null || strtolower($p['scheme'] ?? '')!=='https' || strtolower($p['host'] ?? '')!=='publication.pravo.gov.ru'
        || ($p['port'] ?? 443)!==443 || isset($p['user']) || isset($p['pass']) || strtolower(rtrim($p['path'] ?? '','/'))!=='/api/rss') return false;
    parse_str($p['query'] ?? '',$query);$query=array_change_key_case($query,CASE_LOWER);
    return ($query['block'] ?? null)===$block;
}
function sps_digest_pravo_records(array $entries,string $source): array {
    if (sps_digest_pravo_block($source)===null) throw new InvalidArgumentException('Неизвестный раздел правового портала.');
    $out=[];
    foreach ($entries as $entry) {
        $id=sps_digest_document_identity($entry['url'] ?? '');
        if (!str_starts_with($id,'pravo:')) continue;
        $entry['url']='https://publication.pravo.gov.ru/document/'.substr($id,6);
        $entry['source']=$source;$entry['retrieval']='pravo-rss';
        $out[$id]=$entry;
    }
    if ($entries && !$out) throw new RuntimeException('RSS правового портала не содержит проверяемых номеров опубликования.');
    return array_values($out);
}
