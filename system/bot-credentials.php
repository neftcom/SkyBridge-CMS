<?php
require_once __DIR__.'/private-storage.php';
require_once __DIR__.'/storage-atomic.php';

function sps_bot_env(string $service): string {
    return match($service) {
        'telegram'=>'SPS_TELEGRAM_BOT_TOKEN','max'=>'SPS_MAX_BOT_TOKEN',
        'digest'=>'SPS_DIGEST_TELEGRAM_BOT_TOKEN',
        default=>throw new InvalidArgumentException('Неизвестный бот.')
    };
}
function sps_bot_valid_token(string $service,string $token): bool {
    sps_bot_env($service);
    return $service==='max'
        ?preg_match('/^[!-~]{1,512}$/D',$token)===1
        :preg_match('/^[0-9]+:[A-Za-z0-9_-]+$/D',$token)===1 && strlen($token)<=512;
}
function sps_bot_saved(?string $site=null): array {
    $file=sps_data_path('private/messengers/connection.json',$site);
    if (!file_exists($file)) return [];
    $dir=dirname($file);
    if (!is_file($file) || realpath($dir)!==$dir || (fileperms($dir)&0077)!==0 || (fileperms($file)&0077)!==0
        || (fileperms(dirname($dir))&0077)!==0)
        throw new RuntimeException('Недоступно защищенное хранилище ботов.');
    $data=sps_storage_json_read($file);
    foreach ($data as $service=>$entry) {
        if (!in_array($service,['telegram','max','digest'],true) || !is_array($entry)
            || !is_string($entry['token'] ?? null)
            || ($entry['token']!=='' && !sps_bot_valid_token($service,$entry['token'])))
            throw new RuntimeException('Повреждены настройки ботов.');
        if ($service==='telegram' && isset($entry['assistant'])) sps_bot_assistant_validate($entry['assistant']);
        if ($service==='digest' && (!is_string($entry['origin'] ?? null)
            || !is_string($entry['secret'] ?? null)
            || ($entry['secret']!=='' && !preg_match('/^[A-Za-z0-9_-]{32,256}$/D',$entry['secret']))
            || !is_bool($entry['accept'] ?? null))) throw new RuntimeException('Повреждены настройки приема Telegram.');
    }
    return $data;
}
// The local admin choice takes precedence, including an explicit removal.
// Environment variables remain an optional deployment mechanism for existing installations.
function sps_bot_token(string $service,?array $saved=null): string {
    $env=sps_bot_env($service);$saved ??= sps_bot_saved();
    $token=$saved[$service]['token'] ?? (getenv($env) ?: '');
    if ($token!=='' && !sps_bot_valid_token($service,$token)) throw new RuntimeException('Проверьте формат токена бота.');
    return $token;
}
function sps_bot_distinct(string $service,string $token,array $state): void {
    if ($service==='max' || $token==='') return;
    $other=sps_bot_token($service==='digest'?'telegram':'digest',$state);
    // Telegram identifies a bot by the numeric prefix, even after key rotation.
    if ($other!=='' && explode(':',$other,2)[0]===explode(':',$token,2)[0])
        throw new InvalidArgumentException('Для публикаций и сбора новостей нужны разные Telegram-боты.');
}
function sps_bot_lock(callable $change) {
    $dir=sps_private_area('messengers');
    $lock=sps_storage_lock($dir.'/write.lock',true);
    try {
        $state=sps_bot_saved();
        return $change($state,static function(array $value) use($dir): void {
            $tmp=tempnam($dir,'.connection-');
            try {
                $bytes=json_encode($value,JSON_THROW_ON_ERROR);
                if (!$tmp || dirname($tmp)!==$dir || !chmod($tmp,0600) || file_put_contents($tmp,$bytes)!==strlen($bytes)
                    || !rename($tmp,$dir.'/connection.json')) throw new RuntimeException('Не удалось сохранить подключение бота.');
                $tmp=null;
            } finally {if ($tmp && is_file($tmp)) unlink($tmp);}
        });
    } finally {fclose($lock);}
}
function sps_bot_save_token(string $service,$input,callable $verify): void {
    if (!in_array($service,['telegram','max'],true) || !is_string($input))
        throw new InvalidArgumentException('Некорректный токен.');
    $token=trim($input);
    sps_bot_lock(static function(array $state,callable $save) use($service,$token,$verify) {
        if ($token==='' || !sps_bot_valid_token($service,$token)) throw new InvalidArgumentException('Введите токен бота.');
        sps_bot_distinct($service,$token,$state);
        $previous=sps_bot_token($service,$state);
        $assistant=$service==='telegram'?sps_bot_assistant_config($state):null;
        if ($assistant!==null && $assistant['accept'] && $previous!=='' &&
            explode(':',$previous,2)[0]!==explode(':',$token,2)[0])
            throw new RuntimeException('Сначала отключите прием сообщений помощника прежнего бота.');
        $verify($token); // Failed verification does not replace the previous token.
        $state[$service]=array_replace($state[$service] ?? [],['token'=>$token]);$save($state);
    });
}
function sps_bot_remove_token(string $service,callable $check): void {
    if (!in_array($service,['telegram','max'],true)) throw new InvalidArgumentException('Неизвестный бот.');
    sps_bot_lock(static function(array $state,callable $save) use($service,$check) {
        if ($service==='telegram' && sps_bot_assistant_config($state)['accept'])
            throw new RuntimeException('Сначала отключите Telegram-помощника.');
        $check();
        $state[$service]=['token'=>''];$save($state);
    });
}
// Fixed callers construct official provider URLs. Do not follow redirects or
// emit raw response, URL, token or cURL error text (the Telegram URL is secret).
function sps_bot_http(string $url,string $method,array $headers,?string $body=null): array {
    if (!function_exists('curl_init')) throw new RuntimeException('Для подключения требуется PHP cURL.');
    $ch=curl_init($url);$reply='';
    if (!$ch) throw new RuntimeException('Не удалось начать запрос к сервису.');
    try {
        $options=[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,
            CURLOPT_WRITEFUNCTION=>static function($ch,$part) use (&$reply) {
                if (strlen($reply)+strlen($part)>1048576) return 0;
                $reply.=$part;return strlen($part);
            }];
        if ($body!==null) $options[CURLOPT_POSTFIELDS]=$body;
        if (!curl_setopt_array($ch,$options) || !curl_exec($ch))
            throw new RuntimeException('Сервис не подтвердил сетевой запрос.');
        return [(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE),json_decode($reply,true,64,JSON_BIGINT_AS_STRING)];
    } finally {curl_close($ch);}
}

function sps_bot_origin(string $value): string {
    $value=rtrim(trim($value),'/');
    $p=parse_url($value);
    if (!is_array($p) || strtolower($p['scheme'] ?? '')!=='https'
        || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/iD',$p['host'] ?? '')
        || !in_array($p['port'] ?? 443,[443,8443],true)
        || isset($p['user']) || isset($p['pass']) || isset($p['path']) || isset($p['query']) || isset($p['fragment']))
        throw new InvalidArgumentException('Укажите публичный HTTPS-адрес сайта без пути.');
    return 'https://'.strtolower($p['host']).(($p['port'] ?? 443)===443?'':':'.$p['port']);
}
function sps_bot_digest_config(?array $saved=null,?string $site=null): array {
    $saved ??=sps_bot_saved($site);
    $local=$saved['digest'] ?? null;
    $token=sps_bot_token('digest',$saved);
    $secret=$local['secret'] ?? (getenv('SPS_DIGEST_TELEGRAM_SECRET') ?: '');
    $origin=sps_bot_origin(($local['origin'] ?? '') ?: (getenv('SPS_SITE_URL') ?: 'https://sps-expert.com'));
    return ['token'=>$token,'secret'=>$secret,'origin'=>$origin,
        'accept'=>$local['accept'] ?? ($token!=='' && preg_match('/^[A-Za-z0-9_-]{32,256}$/D',$secret)===1)];
}
// Read only the protected credentials before CMS bootstrap, never a request body.
function sps_bot_digest_authorized(string $provided,?string $site=null): bool {
    $c=sps_bot_digest_config(null,$site);
    return $c['accept'] && $c['token']!=='' && preg_match('/^[A-Za-z0-9_-]{32,256}$/D',$c['secret'])===1
        && hash_equals($c['secret'],$provided);
}

function sps_bot_assistant_validate($value): void {
    if (!is_array($value) || !is_string($value['origin'] ?? null)
        || !is_string($value['secret'] ?? null) || !is_bool($value['accept'] ?? null)
        || !is_bool($value['ai'] ?? null) || !is_int($value['daily'] ?? null) || !is_int($value['per_chat'] ?? null)
        || $value['daily']<1 || $value['daily']>10000 || $value['per_chat']<1 || $value['per_chat']>$value['daily']
        || ($value['accept'] && !preg_match('/^[A-Za-z0-9_-]{32,256}$/D',$value['secret'])))
        throw new RuntimeException('Повреждены настройки Telegram-помощника.');
    sps_bot_origin($value['origin']);
}
function sps_bot_assistant_config(?array $saved=null,?string $site=null): array {
    $saved ??=sps_bot_saved($site);
    $token=sps_bot_token('telegram',$saved);
    $cfg=$saved['telegram']['assistant'] ?? ['origin'=>sps_bot_origin(getenv('SPS_SITE_URL') ?: 'https://sps-expert.com'),
        'secret'=>'','accept'=>false,'ai'=>false,'daily'=>100,'per_chat'=>10];
    sps_bot_assistant_validate($cfg);
    return array_replace($cfg,['token'=>$token]);
}
function sps_bot_assistant_authorized(string $provided,?string $site=null): bool {
    $c=sps_bot_assistant_config(null,$site);
    return $c['accept'] && $c['token']!=='' && hash_equals($c['secret'],$provided);
}
