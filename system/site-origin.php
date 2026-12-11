<?php
require_once __DIR__.'/site-profile.php';
require_once __DIR__.'/core/security.php';
// The deployment selects the primary origin before setup. Once stored, it cannot drift.
function sps_site_origin_from_server(?array $server=null,?string $configured=null): string {
    $server ??= $_SERVER;
    $configured ??= sps_site_origin_configured();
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

function sps_site_primary_choice(string $stored,string $deployment): string {
    $normalize=static function(string $value): string {
        if ($value==='') return '';
        $origin=cms_security_origin(sps_site_origin_from_server([],$value));
        if ($origin===null) throw new RuntimeException('Invalid primary origin.');
        return $origin;
    };
    $stored=$normalize($stored);$deployment=$normalize($deployment);
    if ($stored!==''&&$deployment!==''&&$stored!==$deployment)
        throw new RuntimeException('Deployment origin does not match the installed primary origin.');
    return $stored!==''?$stored:$deployment;
}
// A hosting file manager can place this proof outside every public route.
// Only a digest of the one-time setup key belongs in this file.
function sps_installer_file(?string $site=null): array {
    $path=sps_data_path('config/installer.json',$site);
    if (!file_exists($path)) return [];
    if (!is_file($path)||realpath($path)!==$path||filesize($path)>4096) throw new RuntimeException('Invalid installer configuration.');
    $record=json_decode(file_get_contents($path),true,8,JSON_THROW_ON_ERROR);
    if (!is_array($record)) throw new RuntimeException('Invalid installer configuration.');
    return $record;
}
function sps_setup_key_hash(): string {
    $configured=getenv('SKYBRIDGE_SETUP_TOKEN');
    if ($configured!==false&&$configured!=='') return strlen($configured)>=32?hash('sha256',$configured):'';
    $hash=sps_installer_file()['token_sha256']??null;
    return is_string($hash)&&preg_match('/^[a-f0-9]{64}$/D',$hash)?$hash:'';
}
function sps_site_origin_configured(?string $site=null,?PDO $db=null): string {
    $stored=sps_site_profile_record($site,$db)['origin'];
    $configured=(string)getenv('SPS_SITE_URL');
    if ($stored===''&&$configured==='') {
        $origin=sps_installer_file($site)['origin']??'';
        if (!is_string($origin)) throw new RuntimeException('Invalid installer origin.');
        $configured=$origin;
    }
    return sps_site_primary_choice($stored,$configured);
}
function sps_site_setup_primary($submitted,string $expected): string {
    if (!is_string($submitted)||$expected===''||!str_starts_with($expected,'https://')||$submitted!==$expected)
        throw new DomainException('Confirm the configured primary HTTPS origin.');
    return $expected;
}
