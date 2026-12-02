<?php
require_once dirname(__DIR__,2).'/system/runtime-check.php';
// One fixed HTTPS endpoint; the submitted URL is query data, not a destination.
function sps_indexnow_request(string $endpoint): array {
    $parts=parse_url($endpoint);
    if (!is_array($parts)||($parts['scheme']??null)!=='https'||($parts['host']??null)!=='api.indexnow.org'||($parts['path']??null)!=='/indexnow'
        ||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])||isset($parts['fragment']))
        throw new InvalidArgumentException('Invalid IndexNow endpoint.');
    sps_runtime_require_feature('transport');
    $ch=curl_init($endpoint);
    if (!$ch) return [false,0];
    try {
        if (!curl_setopt_array($ch,[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>5,
            CURLOPT_WRITEFUNCTION=>static fn($ch,string $bytes): int=>strlen($bytes)])) return [false,0];
        $ok=curl_exec($ch)===true;
        return [$ok,(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE)];
    } finally {curl_close($ch);}
}
function sps_indexnow_submit(string $url,string $key,?callable $request=null): bool {
    $endpoint='https://api.indexnow.org/indexnow?'.http_build_query(['url'=>$url,'key'=>$key],'','&',PHP_QUERY_RFC3986);
    [$ok,$status]=($request??'sps_indexnow_request')($endpoint);
    return $ok===true&&in_array($status,[200,202],true);
}
