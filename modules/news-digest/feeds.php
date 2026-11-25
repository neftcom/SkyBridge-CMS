<?php
require_once __DIR__.'/model.php';
require_once __DIR__.'/page-feed.php';
require_once __DIR__.'/fetch-diagnostics.php';
function sps_digest_source_url($url) {
    if (is_string($url) && preg_match('~^http://publication\.pravo\.gov\.ru/documents/block/foiv(?:090|098|274|325)/?$~iD',$url))
        $url='https://'.substr($url,7);
    $url=sps_news_web_url($url); $p=parse_url($url);
    if (!$url || strtolower($p['scheme'])!=='https' || ($p['port'] ?? 443)!==443 ||
        !preg_match('/^(?:[a-z0-9-]+\.)+[a-z]{2,63}$/iD',$p['host'])) throw new RuntimeException('Укажите HTTPS-адрес ленты с доменным именем.');
    return $url;
}
function sps_digest_public_ip($ip) {
    if ((int)explode('.',$ip)[0]>=224) return false;
    if (defined('FILTER_FLAG_GLOBAL_RANGE')) return (bool)filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE);
    return filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)
        && !preg_match('/^(?:0\.|100\.(?:6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.|19[28]\.0\.|192\.88\.99\.|198\.(?:18|19|51)\.|203\.0\.113\.|2(?:2[4-9]|3\d)\.)/',$ip);
}
function sps_digest_fetch_document($url,bool $manual=false): array {
    if (!function_exists('curl_init')) throw new RuntimeException('Для чтения ленты требуется расширение PHP cURL.');
    for ($hop=0;$hop<4;++$hop) {
        $url=sps_digest_source_url($url);$host=parse_url($url,PHP_URL_HOST);
        if ($manual && sps_digest_telegram_url($url)) throw new RuntimeException('Для Telegram используйте разрешенный канал импорта.');
        $ips=gethostbynamel($host) ?: [];
        if (!$ips || count(array_filter($ips,'sps_digest_public_ip'))!==count($ips)) throw new RuntimeException('Источник недоступен по публичному IPv4.');
        $ch=curl_init($url); $body='';$oversize=false;
        curl_setopt_array($ch,[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',
            CURLOPT_RESOLVE=>[$host.':443:'.$ips[0]],CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>10,
            CURLOPT_USERAGENT=>'SPS-Expertise feed reader',CURLOPT_ENCODING=>'',
            CURLOPT_WRITEFUNCTION=>static function ($ch,$chunk) use (&$body,&$oversize) {
                if (strlen($body)+strlen($chunk)>2*1024*1024) {$oversize=true;return 0;}
                $body.=$chunk;return strlen($chunk);
            }]);
        $ok=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$next=curl_getinfo($ch,CURLINFO_REDIRECT_URL);
        $type=curl_getinfo($ch,CURLINFO_CONTENT_TYPE);
        if ($ok && $code===200) return ['body'=>$body,'url'=>$url,'type'=>(string)$type];
        if ($ok && $next && in_array($code,[301,302,303,307,308],true)) {$url=$next;continue;}
        throw new RuntimeException(sps_digest_fetch_failure((int)$code,curl_errno($ch),$oversize));
    }
    throw new RuntimeException('Слишком много перенаправлений источника.');
}
function sps_digest_fetch($url) {return sps_digest_fetch_document($url)['body'];}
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
        $body=$field('content') ?: $field('encoded') ?: $field('description') ?: $field('summary');
        $description=$field('description') ?: $field('summary') ?: $body;
        if (strtolower(parse_url($source,PHP_URL_HOST) ?? '')==='regulation.gov.ru') {
            $context='Проект нормативного правового акта; не считать принятым или вступившим в силу. ';
            if (!$date && preg_match('/Дата создания:\s*(\d{1,2}\s+[A-Za-z]+\s+\d{4})/u',$description,$created)) $date=strtotime($created[1]);
            $body=$context.$body;$description=$context.$description;
        }
        $entry=['url'=>$url,'title'=>$title,'source'=>$source,'date'=>$date?gmdate('Y-m-d',$date):'',
            'kind'=>'rss','excerpt'=>sps_digest_text($description,2400),'source_text'=>sps_digest_text($body,12000)];
        if (sps_digest_journal_issn($source)!==null) {
            foreach ([$field('doi'),$field('identifier'),$field('guid'),$url] as $candidate) {
                $key=sps_digest_doi_key($candidate);
                if ($key!=='') {$entry['doi']=substr($key,4);break;}
            }
        }
        $entries[]=$entry;
    }
    return $entries;
}

function sps_digest_json($raw,$source) {
    if (!is_string($raw) || strlen($raw)>2097152) throw new RuntimeException('Недопустимый размер JSON.');
    $feed=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
    if (!is_array($feed)) throw new RuntimeException('Неверный формат JSON.');
    $items=$feed['items'] ?? (array_is_list($feed)?$feed:null);
    if (!is_array($items) || !array_is_list($items)) throw new RuntimeException('JSON: ожидается массив items.');
    $out=[];
    foreach ($items as $item) {
        if (!is_array($item)) continue;
        $url=sps_news_web_url($item['external_url'] ?? $item['url'] ?? $item['link'] ?? '');
        if (!$url) continue;
        $plain=$item['content_text'] ?? $item['summary'] ?? $item['description'] ?? $item['content_html'] ?? $item['content'] ?? '';
        $plain=is_string($plain)?sps_digest_text($plain,12000):'';
        $title=is_string($item['title'] ?? null)?sps_digest_text($item['title'],500):'';
        if ($title==='') $title=sps_digest_text($plain,160);
        if ($title==='') continue;
        $date=$item['date_published'] ?? $item['published_at'] ?? $item['date'] ?? '';
        $date=is_string($date)?strtotime($date):false;
        $out[]=['url'=>explode('#',$url,2)[0],'source'=>$source,'title'=>$title,'date'=>$date?gmdate('Y-m-d',$date):'',
            'kind'=>'json','excerpt'=>sps_digest_text($plain,2400),'source_text'=>$plain];
    }
    return $out;
}
function sps_digest_read_feed($body,$source,$type='auto',?string $page=null) {
    if (str_starts_with($body,"\xef\xbb\xbf")) $body=substr($body,3);
    if ($type==='auto') $type=preg_match('/^\s*[\[{]/',$body)?'json':
        (preg_match('~^\s*(?:<!doctype\s+html|<html\b|<head\b|<body\b|<article\b|<main\b)~i',$body)?'page':'rss');
    if ($type==='page' || $type==='event') return sps_digest_page_parse($body,$page ?? $source,$source,$type==='event');
    if ($type==='json') return sps_digest_json($body,$source);
    if ($type==='rss') return sps_digest_parse($body,$source);
    throw new InvalidArgumentException('Неизвестный тип источника.');
}
