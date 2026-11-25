<?php
require_once __DIR__.'/event-metadata.php';
// Read visible cards and published event metadata. Never execute source scripts.
function sps_digest_page_url(string $href,string $page): string {
    $href=trim($href);
    if ($href==='' || str_starts_with($href,'#') || str_starts_with($href,'//') ||
        preg_match('~[\x00-\x20\x7f\\\\<>"\x27]~',$href)) return '';
    $base=parse_url($page);
    if (!isset($base['host'])) return '';
    if (str_starts_with($href,'/')) $href='https://'.$base['host'].$href;
    elseif (!preg_match('~^[a-z][a-z0-9+.-]*:~i',$href)) {
        $dir=preg_replace('~/[^/]*$~','/',$base['path'] ?? '/');
        $href='https://'.$base['host'].$dir.$href;
    }
    $href=explode('#',$href,2)[0];$p=parse_url($href);
    if (!$p || strtolower($p['scheme'] ?? '')!=='https' || strtolower($p['host'] ?? '')!==strtolower($base['host']) ||
        ($p['port'] ?? 443)!==443 || isset($p['user']) || isset($p['pass']) ||
        preg_match('~(?:^|/)\.{1,2}(?:/|$)~',rawurldecode($p['path'] ?? ''))) return '';
    return sps_news_web_url($href);
}
function sps_digest_page_date(string $raw): string {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:$|T)/D',trim($raw),$m))
        return checkdate((int)$m[2],(int)$m[3],(int)$m[1])?$m[1].'-'.$m[2].'-'.$m[3]:'';
    if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/D',trim($raw),$m) && checkdate((int)$m[2],(int)$m[1],(int)$m[3]))
        return $m[3].'-'.$m[2].'-'.$m[1];
    if (preg_match('/^(\d{1,2})\s+(января|февраля|марта|апреля|мая|июня|июля|августа|сентября|октября|ноября|декабря)\s+(\d{4})(?:\s*г\.?)?$/iuD',trim($raw),$m)) {
        $month=array_search($m[2],['января','февраля','марта','апреля','мая','июня','июля','августа','сентября','октября','ноября','декабря'],true);
        if ($month!==false && checkdate($month+1,(int)$m[1],(int)$m[3])) return sprintf('%04d-%02d-%02d',(int)$m[3],$month+1,(int)$m[1]);
    }
    return '';
}
function sps_digest_page_parse(string $body,string $page,string $source,bool $events=false): array {
    if (strlen($body)>2097152 || str_contains($body,"\0") || !preg_match('//u',$body))
        throw new RuntimeException('Недопустимая кодировка или размер страницы источника.');
    if (!class_exists('DOMDocument')) throw new RuntimeException('Для чтения страниц нужен PHP DOM.');
    $doc=new DOMDocument();$previous=libxml_use_internal_errors(true);
    try {$ok=$doc->loadHTML('<?xml encoding="UTF-8">'.$body,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}
    finally {libxml_clear_errors();libxml_use_internal_errors($previous);}
    if (!$ok) throw new RuntimeException('Не удалось разобрать список публикаций.');
    $xp=new DOMXPath($doc);$found=[];
    if ($events) foreach ($xp->query('//script[@type="application/ld+json"]') as $script)
        $found+=sps_digest_event_metadata($script->textContent,$page,$source);
    foreach (iterator_to_array($xp->query('//nav|//header|//footer|//aside|//script|//style|//form|//template|//iframe|//*[@hidden]|//*[@aria-hidden="true"]')) as $node)
        if ($node->parentNode) $node->parentNode->removeChild($node);
    $host=strtolower(parse_url($page,PHP_URL_HOST) ?? '');
    $eventKeys=[];
    if ($events) foreach ($found as $entry) $eventKeys[sps_digest_event_key($entry['url'])]=true;
    foreach ($xp->query('//a[@href]') as $link) {
        $url=sps_digest_page_url($link->getAttribute('href'),$page);
        if ($url==='' || isset($found[$url]) || $url===$page || ($events && isset($eventKeys[sps_digest_event_key($url)]))) continue;
        $path=parse_url($url,PHP_URL_PATH) ?? '';
        $title=sps_digest_text($link->textContent,500);
        $container=null;
        if ($events) {
            if (!sps_digest_event_url_allowed($url,$page)) continue;
            $container=$xp->query('ancestor::*[self::article or self::li or @itemtype][1]',$link)->item(0);
            if (!$container) $container=$xp->query('ancestor::div[.//h2 or .//h3 or .//h4][1]',$link)->item(0);
            if (!$container && in_array($host,['nelin.ru','www.nelin.ru'],true)) $container=$link;
            if (!$container) continue;
            $heading=$xp->query('(.//h2|.//h3|.//h4)[1]',$link)->item(0);
            // Do not borrow the title of an unrelated webinar from a large list.
            if (!$heading && $xp->query('.//a[contains(@href,"/webinars/")]',$container)->length<=1)
                $heading=$xp->query('(.//h2|.//h3|.//h4)[1]',$container)->item(0);
            if ($heading) $title=sps_digest_text($heading->textContent,500);
        } elseif ($host==='protect.gost.ru') {
            if (!preg_match('~^/(?:gost|sp|rules|ok|tr)/(?:details|changesdetails)/[a-f0-9-]{36}/?$~iD',$path)) continue;
            $container=$xp->query('ancestor::tr[1]',$link)->item(0);
            if ($container) {
                $cells=$xp->query('./td',$container);
                if ($cells->length>=2 && !str_contains($path,'changesdetails'))
                    $title=sps_digest_text($title.'. '.$cells->item(1)->textContent,500);
            }
        } elseif ($host==='publication.pravo.gov.ru') {
            if (!preg_match('~^/document/(?:view/)?\d{16}/?$~iD',$path)) continue;
            $container=$xp->query('ancestor::*[self::tr or self::article or self::li][1]',$link)->item(0);
        } elseif (in_array($host,['minstroyrf.gov.ru','www.minstroyrf.gov.ru'],true)) {
            if (!preg_match('~^/docs/\d+/?$~D',$path)) continue;
            $container=$xp->query('ancestor::*[self::article or self::li or self::tr][1]',$link)->item(0);
        } else {
            $container=$xp->query('ancestor::article[1]',$link)->item(0);
            if (!$container && !$xp->query('ancestor::h2 | ancestor::h3 | ./h2 | ./h3',$link)->length) continue;
        }
        if ($title==='' || preg_match('/^(?:подробнее|читать|открыть|скачать|pdf|далее|\d+)$/iuD',$title)) continue;
        $text=sps_digest_text($container?$container->textContent:$title,2400);$date='';
        if ($container) {
            $time=$xp->query('.//time[@datetime]',$container)->item(0);
            if ($time) $date=sps_digest_page_date($time->getAttribute('datetime'));
            if ($events && $date==='' && ($explicit=$xp->query('.//time[not(@datetime)]',$container)->item(0)))
                $date=sps_digest_page_date(trim($explicit->textContent));
            if ($events && $date==='') {
                $start=$xp->query('.//*[@itemprop="startDate"]/@content | .//*[@itemprop="startDate"]/@datetime',$container)->item(0);
                if ($start) $date=sps_digest_page_date($start->nodeValue);
            }
        }
        if (!$events && $date==='' && preg_match('/Дата опубликования:\s*(\d{2}\.\d{2}\.\d{4})/iu',$text,$m)) $date=sps_digest_page_date($m[1]);
        $excerpt=sps_digest_text($text,2400);
        $found[$url]=['url'=>$url,'title'=>$title,'source'=>$source,'date'=>$events?'':$date,
            'kind'=>$events?'event':'page','excerpt'=>$excerpt,'source_text'=>$events?$text:$excerpt];
        if ($events) {$found[$url]['event_date']=$date;$eventKeys[sps_digest_event_key($url)]=true;}
    }
    if (!$found) {
        $visible=sps_digest_text($doc->textContent,100000);
        if (preg_match('/(?:Найдено|Всего)\s*:\s*0(?:\D|$)|(?:Документы|Изменения|Публикации|Мероприятия)\s+не\s+найдены/iu',$visible)) return [];
        throw new RuntimeException('Не распознаны карточки публикаций. Возможно, список формируется скриптами; требуется проверка источника.');
    }
    return array_values($found);
}
