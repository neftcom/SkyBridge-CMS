<?php
// This fixture must never contact an actual endpoint. The acceptance runner
// disables these six PHP functions in a dedicated CLI subprocess.
if (PHP_SAPI!=='cli') exit;
foreach(['curl_init','curl_setopt_array','curl_exec','curl_getinfo','curl_errno','curl_close'] as $f)
    if (function_exists($f)) throw new LogicException('Disable native cURL calls before loading this fixture.');
foreach(explode(' ','CURLOPT_CUSTOMREQUEST CURLOPT_NOBODY CURLOPT_HTTPHEADER CURLOPT_FOLLOWLOCATION CURLOPT_SSL_VERIFYPEER CURLOPT_SSL_VERIFYHOST CURLOPT_CONNECTTIMEOUT_MS CURLOPT_TIMEOUT_MS CURLOPT_IPRESOLVE CURLOPT_WRITEFUNCTION CURLOPT_HEADERFUNCTION CURLOPT_PROTOCOLS_STR CURLOPT_PROTOCOLS CURLOPT_PROXY CURLOPT_RESOLVE CURLOPT_USERAGENT CURLOPT_ENCODING CURLOPT_POSTFIELDS CURLOPT_PROXYTYPE CURLOPT_NOPROXY CURLOPT_HTTPPROXYTUNNEL CURLOPT_PROXY_SSL_VERIFYPEER CURLOPT_PROXY_SSL_VERIFYHOST CURLOPT_PROXYUSERNAME CURLOPT_PROXYPASSWORD CURLPROXY_HTTP CURLPROXY_HTTPS CURLPROXY_SOCKS5 CURLPROXY_SOCKS5_HOSTNAME CURLPROTO_HTTPS CURLPROTO_HTTP CURL_IPRESOLVE_WHATEVER CURL_IPRESOLVE_V4 CURL_IPRESOLVE_V6 CURLINFO_RESPONSE_CODE CURLINFO_REDIRECT_URL CURLINFO_CONTENT_TYPE') as $i=>$name)
    if (!defined($name)) define($name,10000+$i);
$GLOBALS['net_fixture']=[];$GLOBALS['net_calls']=[];
class CmsFixtureCurl {public array $options=[];public int $errno=0;public bool $closed=false;public function __construct(public string $url,public array $reply) {}}
// Conditional definitions avoid PHP declaring a duplicate built-in at parse time.
if (!function_exists('curl_init')) {
    function curl_init($url) {
        if (!$GLOBALS['net_fixture']) throw new LogicException('Unexpected fixture request.');
        $ch=new CmsFixtureCurl($url,array_shift($GLOBALS['net_fixture']));$GLOBALS['net_calls'][]=$ch;return $ch;
    }
    function curl_setopt_array($ch,$options) {$ch->options=$options;return $ch->reply['setup']??true;}
    function curl_exec($ch) {
        foreach($ch->reply['headers']??[] as $line) ($ch->options[CURLOPT_HEADERFUNCTION])($ch,$line);
        foreach($ch->reply['parts']??[] as $part) if (($ch->options[CURLOPT_WRITEFUNCTION])($ch,$part)!==strlen($part)) {$ch->errno=23;return false;}
        $ch->errno=$ch->reply['errno']??0;return $ch->errno===0;
    }
    function curl_getinfo($ch,$key) {return match($key) {CURLINFO_RESPONSE_CODE=>$ch->reply['http']??200,CURLINFO_REDIRECT_URL=>$ch->reply['redirect']??'',CURLINFO_CONTENT_TYPE=>$ch->reply['type']??'application/json',default=>throw new LogicException('Unexpected curl info')};}
    function curl_errno($ch) {return $ch->errno;}
    function curl_close($ch) {$ch->closed=true;}
}
