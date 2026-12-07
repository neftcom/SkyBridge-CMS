<?php
require_once __DIR__.'/core/module-store.php';
require_once __DIR__.'/private-storage.php';
require_once __DIR__.'/storage-atomic.php';
require_once __DIR__.'/site-origin.php';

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
    if (!cms_record_exists($file)) return [];
    $data=sps_storage_json_read($file);
    foreach ($data as $service=>$entry) {
        if (!in_array($service,['telegram','max','digest'],true) || !is_array($entry)
            || !is_string($entry['token'] ?? null)
            || ($entry['token']!=='' && !sps_bot_valid_token($service,$entry['token'])))
            throw new RuntimeException('Повреждены настройки ботов.');
        if ($service==='telegram' && isset($entry['assistant'])) sps_bot_assistant_validate($entry['assistant']);
        if ($service==='max' && isset($entry['forum'])) sps_bot_max_forum_validate($entry['forum']);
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
            sps_storage_json_write($dir.'/connection.json',$value);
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
        if ($service==='max' && !empty($state['max']['forum']['bot_id']) &&
            !hash_equals($state['max']['forum']['token_sha256'],hash('sha256',$token)))
            throw new DomainException('Confirm removal of the MAX webhook before replacing its token.');
        $verify($token); // Failed verification does not replace the previous token.
        $state[$service]=array_replace($state[$service] ?? [],['token'=>$token]);$save($state);
    });
}
function sps_bot_remove_token(string $service,callable $check): void {
    if (!in_array($service,['telegram','max'],true)) throw new InvalidArgumentException('Неизвестный бот.');
    sps_bot_lock(static function(array $state,callable $save) use($service,$check) {
        if ($service==='telegram' && sps_bot_assistant_config($state)['accept'])
            throw new RuntimeException('Сначала отключите Telegram-помощника.');
        if ($service==='max' && !empty($state['max']['forum']['bot_id'])) throw new DomainException('Confirm removal of the MAX webhook first.');
        $check();
        $state[$service]=['token'=>''];$save($state);
    });
}
require_once __DIR__.'/bot-network.php';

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
function sps_bot_default_origin(?string $site=null): string {
    $configured=sps_site_origin_configured($site);
    if ($configured==='') {
        try {$configured=sps_site_origin_from_server(null,'');} catch (Throwable $e) {return '';}
    }
    try {return sps_bot_origin($configured);} catch (InvalidArgumentException $e) {return '';}
}
function sps_bot_digest_config(?array $saved=null,?string $site=null): array {
    $saved ??=sps_bot_saved($site);
    $local=$saved['digest'] ?? null;
    $token=sps_bot_token('digest',$saved);
    $secret=$local['secret'] ?? (getenv('SPS_DIGEST_TELEGRAM_SECRET') ?: '');
    $origin=$local['origin'] ?? sps_bot_default_origin($site);
    if ($origin!=='') $origin=sps_bot_origin($origin);
    $accept=$origin!=='' && ($local['accept'] ?? ($token!=='' && preg_match('/^[A-Za-z0-9_-]{32,256}$/D',$secret)===1));
    return ['token'=>$token,'secret'=>$secret,'origin'=>$origin,'accept'=>$accept];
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
    if ($value['origin']!=='' || $value['accept']) sps_bot_origin($value['origin']);
}
function sps_bot_assistant_config(?array $saved=null,?string $site=null): array {
    $saved ??=sps_bot_saved($site);
    $token=sps_bot_token('telegram',$saved);
    $cfg=$saved['telegram']['assistant'] ?? ['origin'=>sps_bot_default_origin($site),
        'secret'=>'','accept'=>false,'ai'=>false,'daily'=>100,'per_chat'=>10];
    sps_bot_assistant_validate($cfg);
    return array_replace($cfg,['token'=>$token]);
}
function sps_bot_assistant_authorized(string $provided,?string $site=null): bool {
    $c=sps_bot_assistant_config(null,$site);
    return $c['accept'] && $c['token']!=='' && hash_equals($c['secret'],$provided);
}


// The MAX receiver is configured in the same protected credential record.
// The hash binds it to the verified bot token even if deployment env changes.
function sps_bot_max_forum_validate($cfg): void {
    if(!is_array($cfg)||count($cfg)!==5||array_diff(array_keys($cfg),['accept','origin','secret','bot_id','token_sha256'])||
        !is_bool($cfg['accept']??null)||!is_string($cfg['origin']??null)||!is_string($cfg['secret']??null)||
        !is_string($cfg['bot_id']??null)||!is_string($cfg['token_sha256']??null)) throw new RuntimeException('Invalid MAX forum settings.');
    if($cfg['origin']!==''&&($cfg['origin']!==sps_bot_origin($cfg['origin'])||parse_url($cfg['origin'],PHP_URL_PORT)!==null)) throw new RuntimeException('MAX requires HTTPS port 443.');
    // A disabled receiver can still own a remote subscription. Keep the
    // exact origin, bot and credential binding until confirmed removal.
    $bound=$cfg['bot_id']!==''||$cfg['token_sha256']!=='';
    if($bound&&($cfg['origin']===''||!preg_match('/^[1-9][0-9]{0,18}$/D',$cfg['bot_id'])||
        (string)(int)$cfg['bot_id']!==$cfg['bot_id']||!preg_match('/^[a-f0-9]{64}$/D',$cfg['token_sha256'])))
        throw new RuntimeException('Invalid MAX receiver ownership.');
    if($cfg['accept']&&(!$bound||!preg_match('/^[a-f0-9]{64}$/D',$cfg['secret'])))
        throw new RuntimeException('Invalid active MAX receiver.');
    if(!$cfg['accept']&&$cfg['secret']!=='') throw new RuntimeException('Disabled MAX receiver has a secret.');
}
function sps_bot_max_forum_config(?array $saved=null,?string $site=null): array {
    $saved??=sps_bot_saved($site);
    $cfg=$saved['max']['forum']??['accept'=>false,'origin'=>'','secret'=>'','bot_id'=>'','token_sha256'=>''];
    sps_bot_max_forum_validate($cfg);$token=sps_bot_token('max',$saved);
    // Never inherit a new or removed token as an authenticated receiver.
    if($token===''||!hash_equals($cfg['token_sha256'],hash('sha256',$token))) {$cfg['accept']=false;$cfg['secret']='';}
    return $cfg+['token'=>$token];
}
function sps_bot_max_forum_authorized(string $provided,?string $site=null): bool {
    $cfg=sps_bot_max_forum_config(null,$site);
    return $cfg['accept']&&preg_match('/^[a-f0-9]{64}$/D',$provided)===1&&hash_equals($cfg['secret'],$provided);
}
