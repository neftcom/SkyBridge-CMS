<?php
// Digest owns source policy and operator-facing diagnostics, not the
// generic HTTPS reader, redirect handling or address retry implementation.
require_once __DIR__.'/fetch-diagnostics.php';
require_once dirname(__DIR__,2).'/system/network/transport.php';
function sps_digest_network_fetch($url,bool $manual,callable $resolve,?callable $attempt=null,?callable $clock=null,int $budgetMs=18000): array {
    if($budgetMs<1||$budgetMs>18000) throw new InvalidArgumentException('Invalid source request budget.');
    $authorize=static function(string $url)use($manual): string {
        $url=sps_digest_source_url($url);
        if($manual&&sps_digest_telegram_url($url)) throw new RuntimeException('Для Telegram используйте разрешенный канал импорта.');
        return $url;
    };
    try {
        return cms_net_public_read($url,$authorize,$budgetMs,2097152,'SkyBridge CMS feed reader','IPv4',$resolve,$attempt,$clock);
    } catch(CmsPublicReadFailure $e) {
        $message=match($e->reason) {
            'dns'=>'DNS: источник не имеет подтвержденных публичных IPv4-адресов.',
            'timeout'=>'Истекло суммарное время сетевого запроса.',
            'redirect-loop','redirect-budget'=>'Слишком много перенаправлений источника.',
            default=>sps_digest_fetch_failure($e->http,$e->errno,$e->oversize)
        };
        throw new RuntimeException($message,0,$e);
    }
}
