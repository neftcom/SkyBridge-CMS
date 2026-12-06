<?php
// Re-resolve and pin every HTTPS hop. Fail closed on mixed public/private DNS.
require_once __DIR__.'/fetch-diagnostics.php';
require_once dirname(__DIR__,2).'/system/network/transport.php';
function sps_digest_network_ips($answers): array {
    if (!is_array($answers) || !$answers) throw new RuntimeException('DNS: не получены публичные IPv4-адреса источника.');
    try {return cms_net_public_ips($answers,'IPv4');}
    catch(DomainException $e) {throw new RuntimeException('DNS: источник содержит непубличный IPv4-адрес.',0,$e);}
}
function sps_digest_network_retry(int $http,int $errno,bool $oversize): bool {
    // Never retry HTTP refusals, rate limits, certificate failures or oversized bodies.
    return cms_net_retryable($http,$errno,true,$oversize,[7,28,52,55,56]);
}
function sps_digest_network_fetch($url,bool $manual,callable $resolve,callable $attempt,?callable $clock=null,int $budgetMs=18000): array {
    $clock ??= static fn()=>hrtime(true)/1000000;
    if ($budgetMs<1||$budgetMs>18000) throw new InvalidArgumentException('Invalid source request budget.');
    $deadline=$clock()+$budgetMs;
    for ($hop=0;$hop<4;++$hop) {
        $url=sps_digest_source_url($url);
        if ($manual && sps_digest_telegram_url($url)) throw new RuntimeException('Для Telegram используйте разрешенный канал импорта.');
        $host=parse_url($url,PHP_URL_HOST);
        $ips=sps_digest_network_ips($resolve($host));$redirect=false;
        foreach ($ips as $index=>$ip) {
            $remaining=(int)($deadline-$clock());
            if ($remaining<=0) throw new RuntimeException('Истекло суммарное время сетевого запроса.');
            // Reserve a share of the time for another validated address.
            $timeout=min(10000,max(1,intdiv($remaining,min(3,count($ips)-$index))));
            $result=$attempt($url,$host,$ip,$timeout);
            $http=(int)$result['http'];$errno=(int)$result['errno'];$large=(bool)$result['oversize'];
            if ($result['ok'] && !$large && $http===200)
                return ['body'=>$result['body'],'url'=>$url,'type'=>$result['type']];
            if ($result['ok'] && !$large && is_string($result['redirect']) && $result['redirect']!=='' && in_array($http,[301,302,303,307,308],true)) {
                $url=$result['redirect'];$redirect=true;break;
            }
            if (sps_digest_network_retry($http,$errno,$large) && $index+1<count($ips)) continue;
            throw new RuntimeException(sps_digest_fetch_failure($http,$errno,$large));
        }
        if (!$redirect) throw new RuntimeException('Не удалось получить ответ источника.');
    }
    throw new RuntimeException('Слишком много перенаправлений источника.');
}
