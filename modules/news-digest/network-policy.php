<?php
// Re-resolve and pin every HTTPS hop. Fail closed on mixed public/private DNS.
require_once __DIR__.'/fetch-diagnostics.php';
function sps_digest_public_ip($ip): bool {
    if (!is_string($ip) || !filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)) return false;
    if ((int)explode('.',$ip)[0]>=224) return false;
    if (defined('FILTER_FLAG_GLOBAL_RANGE')) return (bool)filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE);
    return (bool)filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)
        && !preg_match('/^(?:0\.|100\.(?:6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.|192\.0\.(?:0|2)\.|192\.88\.99\.|198\.(?:18|19)\.|198\.51\.100\.|203\.0\.113\.|2(?:2[4-9]|3\d|4\d|5[0-5])\.)/',$ip);
}
function sps_digest_network_ips($answers): array {
    if (!is_array($answers) || !$answers) throw new RuntimeException('DNS: не получены публичные IPv4-адреса источника.');
    foreach ($answers as $ip) if (!sps_digest_public_ip($ip)) throw new RuntimeException('DNS: источник содержит непубличный IPv4-адрес.');
    return array_values(array_unique($answers));
}
function sps_digest_network_retry(int $http,int $errno,bool $oversize): bool {
    // Never retry HTTP refusals, rate limits, certificate failures or oversized bodies.
    return !$oversize && $http===0 && in_array($errno,[7,28,52,55,56],true);
}
function sps_digest_network_fetch($url,bool $manual,callable $resolve,callable $attempt,?callable $clock=null): array {
    $clock ??= static fn()=>hrtime(true)/1000000;
    $deadline=$clock()+18000;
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
