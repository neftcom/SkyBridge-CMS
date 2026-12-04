<?php
require_once dirname(__DIR__,2).'/system/runtime-check.php';
require_once dirname(__DIR__,2).'/system/network/transport.php';
// One fixed HTTPS endpoint; the submitted URL is query data, not a destination.
function sps_indexnow_request(string $endpoint): array {
    $parts=parse_url($endpoint);
    if (!is_array($parts)||($parts['scheme']??null)!=='https'||($parts['host']??null)!=='api.indexnow.org'||($parts['path']??null)!=='/indexnow'
        ||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])||isset($parts['fragment']))
        throw new InvalidArgumentException('Invalid IndexNow endpoint.');
    sps_runtime_require_feature('transport');
    try {$r=cms_net_attempt($endpoint,'GET',[],null,['connect_ms'=>5000,'timeout_ms'=>5000,'limit'=>null,'response'=>'discard']);}
    catch(RuntimeException $e) {return [false,0];}
    return [$r['ok'],$r['http']];
}
function sps_indexnow_submit(string $url,string $key,?callable $request=null): bool {
    $endpoint='https://api.indexnow.org/indexnow?'.http_build_query(['url'=>$url,'key'=>$key],'','&',PHP_QUERY_RFC3986);
    [$ok,$status]=($request??'sps_indexnow_request')($endpoint);
    return $ok===true&&in_array($status,[200,202],true);
}
