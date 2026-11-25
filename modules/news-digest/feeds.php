<?php
require_once __DIR__.'/model.php';
function sps_digest_source_url($url) {
    $url=sps_news_web_url($url); $p=parse_url($url);
    if (!$url || strtolower($p['scheme'])!=='https' || ($p['port'] ?? 443)!==443 ||
        !preg_match('/^(?:[a-z0-9-]+\.)+[a-z]{2,63}$/iD',$p['host'])) throw new RuntimeException('Укажите HTTPS-адрес RSS с доменным именем.');
    return $url;
}
function sps_digest_public_ip($ip) {
    if ((int)explode('.',$ip)[0]>=224) return false;
    if (defined('FILTER_FLAG_GLOBAL_RANGE')) return (bool)filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE);
    return filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)
        && !preg_match('/^(?:0\.|100\.(?:6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.|19[28]\.0\.|192\.88\.99\.|198\.(?:18|19|51)\.|203\.0\.113\.|2(?:2[4-9]|3\d)\.)/',$ip);
}
function sps_digest_fetch($url) {
    if (!function_exists('curl_init')) throw new RuntimeException('Для чтения RSS требуется расширение PHP cURL.');
    for ($hop=0;$hop<4;++$hop) {
        $url=sps_digest_source_url($url);$host=parse_url($url,PHP_URL_HOST);
        $ips=gethostbynamel($host) ?: [];
        if (!$ips || count(array_filter($ips,'sps_digest_public_ip'))!==count($ips)) throw new RuntimeException('Источник недоступен по публичному IPv4.');
        $ch=curl_init($url); $body='';
        curl_setopt_array($ch,[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',
            CURLOPT_RESOLVE=>[$host.':443:'.$ips[0]],CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>10,
            CURLOPT_USERAGENT=>'SPS-Expertise RSS reader',CURLOPT_ENCODING=>'',
            CURLOPT_WRITEFUNCTION=>static function ($ch,$chunk) use (&$body) {
                if (strlen($body)+strlen($chunk)>2*1024*1024) return 0;
                $body.=$chunk;return strlen($chunk);
            }]);
        $ok=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$next=curl_getinfo($ch,CURLINFO_REDIRECT_URL);
        if ($ok && $code===200) return $body;
        if ($ok && $next && in_array($code,[301,302,303,307,308],true)) {$url=$next;continue;}
        throw new RuntimeException('Не удалось получить ленту (HTTP '.$code.').');
    }
    throw new RuntimeException('Слишком много перенаправлений источника.');
}
function sps_digest_parse($xml,$source) {
    if (!is_string($xml) || strlen($xml)>2097152 || str_contains($xml,"\0") || stripos($xml,'<!DOCTYPE')!==false || stripos($xml,'<!ENTITY')!==false) throw new RuntimeException('Неподдерживаемый XML.');
    $doc=new DOMDocument();
    if (!@$doc->loadXML($xml,LIBXML_NONET|LIBXML_NOCDATA) || $doc->doctype!==null) throw new RuntimeException('Ошибка XML ленты.');
    $xp=new DOMXPath($doc);$root=$doc->documentElement->localName;
    if (!in_array($root,['rss','RDF','feed'],true)) throw new RuntimeException('Формат ленты должен быть RSS или Atom.');
    $entries=[];
    $nodes=$xp->query('/*[local-name()="rss"]/*[local-name()="channel"]/*[local-name()="item"] | /*[local-name()="RDF"]/*[local-name()="item"] | /*[local-name()="feed"]/*[local-name()="entry"]');
    foreach ($nodes as $node) {
        $field=static fn($name)=>$xp->evaluate('string(./*[local-name()="'.$name.'"][1])',$node);
        $link=$root==='feed'?$xp->evaluate('string(./*[local-name()="link" and (not(@rel) or @rel="alternate")][1]/@href)',$node):$field('link');
        $url=sps_news_web_url(trim($link)); $title=sps_digest_text($field('title'),500);
        if (!$url || $title==='') continue;
        $url=explode('#',$url,2)[0];
        $date=strtotime($field('pubDate') ?: $field('published') ?: $field('date') ?: $field('updated'));
        $entries[]=['url'=>$url,'title'=>$title,'source'=>$source,'date'=>$date?gmdate('Y-m-d',$date):'',
            'excerpt'=>sps_digest_text($field('description') ?: $field('summary') ?: $field('content') ?: $field('encoded'),2400)];
    }
    return $entries;
}
