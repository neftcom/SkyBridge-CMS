<?php
require_once __DIR__.'/site-profile.php';
// Explicit deployment URL wins. Never use forwarded headers or paths as the canonical public origin.
function sps_site_origin_from_server(?array $server=null,?string $configured=null): string {
    $server ??= $_SERVER;
    $configured ??= (string)(getenv('SPS_SITE_URL') ?: sps_site_profile_record()['origin']);
    if ($configured!=='') {
        $url=rtrim($configured,'/');
        if (!preg_match('~^https?://[a-z0-9.-]+(?::[0-9]+)?$~iD',$url)
            || !filter_var($url,FILTER_VALIDATE_URL)) throw new RuntimeException('Проверьте SPS_SITE_URL.');
        $port=parse_url($url,PHP_URL_PORT);
        if ($port!==null && ($port<1 || $port>65535)) throw new RuntimeException('Некорректный порт сайта.');
        return $url;
    }
    $host=$server['SERVER_NAME'] ?? '';
    if (!is_string($host) || strlen($host)>253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/iD',$host))
        throw new RuntimeException('Не задан адрес сайта. Укажите SPS_SITE_URL.');
    $raw=$server['SERVER_PORT'] ?? '';
    if ((!is_string($raw)&&!is_int($raw)) || !preg_match('/^\d{1,5}$/D',(string)$raw) || (int)$raw<1 || (int)$raw>65535)
        throw new RuntimeException('Некорректный порт сайта.');
    $port=(int)$raw;
    $https=strcasecmp((string)($server['HTTPS'] ?? ''),'on')===0 || $port===443;
    return ($https?'https':'http').'://'.strtolower($host).($port===($https?443:80)?'':':'.$port);
}

function sps_site_origin_configured(?string $site=null): string {
    $value=(string)(getenv('SPS_SITE_URL') ?: sps_site_profile_record($site)['origin']);
    return $value===''?'':sps_site_origin_from_server([],$value);
}
