<?php
// Shared protocol libraries, not optional publication modules. Every consumer
// owns its own purpose, permissions and durable delivery state.
require_once __DIR__.'/telegram.php';
require_once __DIR__.'/max.php';
function cms_messaging_provider(string $service): array {
    return match($service) {
        'telegram'=>['label'=>'Telegram','public_host'=>'t.me','send'=>'cms_messaging_telegram_send',
            'channel'=>'cms_messaging_telegram_channel','token'=>'cms_messaging_telegram_token','private'=>'cms_messaging_telegram_private'],
        'max'=>['label'=>'MAX','public_host'=>'max.ru','send'=>'cms_messaging_max_send',
            'channel'=>'cms_messaging_max_channel','token'=>'cms_messaging_max_token','private'=>'cms_messaging_max_private'],
        default=>throw new InvalidArgumentException('Unknown messaging provider.')
    };
}
// No request-derived callable, raw provider response or token is returned.
function cms_messaging_result(array $response): array {
    if (($response['ok']??null)===false) return ['ok'=>false,'message_id'=>null];
    $id=$response['result']['message_id']??null;
    if (($response['ok']??null)!==true||(!is_int($id)&&!is_string($id))||(string)$id==='')
        throw new RuntimeException('Message delivery not confirmed. Reconciliation required.');
    return ['ok'=>true,'message_id'=>(string)$id];
}
function cms_messaging_telegram_send(string $target,string $text,bool $preview,?string $token): array {
    $params=['chat_id'=>$target,'text'=>$text];
    if (!$preview) $params['link_preview_options']=['is_disabled'=>true];
    return sps_tg_api('sendMessage',$params,$token);
}
function cms_messaging_max_send(string $target,string $text,bool $preview,?string $token): array {
    return sps_max_send($target,$text,$preview,static fn($method,$path,$body=null)=>sps_max_api($method,$path,$body,$token));
}
function cms_messaging_require_idle_db(): void {
    if (function_exists('cms_db_exists')&&cms_db_exists()&&cms_db()->inTransaction())
        throw new LogicException('Messaging transport requires no database transaction.');
}
function cms_messaging_send(string $service,string $target,string $text,bool $preview=false,?string $token=null): array {
    $provider=cms_messaging_provider($service);
    if ($target===''||$text===''||!preg_match('//u',$text)) throw new InvalidArgumentException('Invalid message.');
    // Callers reserve durable work first. Never perform network I/O in SQLite.
    cms_messaging_require_idle_db();
    return cms_messaging_result(($provider['send'])($target,$text,$preview,$token));
}
function cms_messaging_telegram_channel(string $channel,?string $token=null): string {
    return sps_tg_connected($channel,static fn($method,$params)=>sps_tg_api($method,$params,$token));
}
function cms_messaging_max_channel(string $channel,?string $token=null): string {
    return sps_max_connected($channel,static fn($method,$path,$body=null)=>sps_max_api($method,$path,$body,$token));
}
function cms_messaging_channel(string $service,string $channel,?string $token=null): string {
    cms_messaging_require_idle_db();
    return (cms_messaging_provider($service)['channel'])($channel,$token);
}
function cms_messaging_telegram_token(string $token): void {
    $me=sps_tg_api('getMe',[],$token);
    if (empty($me['ok'])||($me['result']['is_bot']??false)!==true) {
        $code=$me['error_code']??null;
        throw new RuntimeException(in_array($code,[401,404],true)?sprintf(cms_t('messaging_tg_token_rejected'),(int)$code)
            :(is_int($code)?sprintf(cms_t('messaging_tg_token_code'),$code):cms_t('messaging_tg_token_failed')));
    }
}
function cms_messaging_max_token(string $token): void {
    if (empty(sps_max_api('GET','/me',null,$token)['ok'])) throw new RuntimeException(cms_t('messaging_max_token_failed'));
}
function cms_messaging_verify_token(string $service,string $token): void {
    cms_messaging_require_idle_db();
    (cms_messaging_provider($service)['token'])($token);
}
// Private-contact verification is distinct from public-channel verification.
function cms_messaging_telegram_private(string $target,?callable $request=null): bool {
    if (!preg_match('/^-?[1-9]\d{0,18}$/D',$target)) throw new InvalidArgumentException('Invalid Telegram recipient.');
    $request??='sps_tg_api';$response=$request('getChat',['chat_id'=>$target]);$chat=$response['result']??[];
    $type=$chat['type']??'';
    return ($response['ok']??false)===true&&in_array($type,['private','group','supergroup'],true)&&
        ($type==='private'||(empty($chat['username'])&&empty($chat['active_usernames'])));
}
function cms_messaging_max_private(string $target,?callable $request=null): bool {
    $request??='sps_max_api';
    if (preg_match('/^user:[1-9]\d{0,18}$/D',$target)) return ($request('GET','/me')['ok']??false)===true;
    if (!preg_match('/^-?[1-9]\d{0,18}$/D',$target)) throw new InvalidArgumentException('Invalid MAX recipient.');
    $response=$request('GET','/chats/'.$target);$chat=$response['result']??[];
    return ($response['ok']??false)===true&&in_array($chat['type']??'',['chat','dialog'],true)&&
        ($chat['status']??'')==='active'&&empty($chat['is_public']);
}
function cms_messaging_private_recipient(string $service,string $target,?callable $request=null): bool {
    cms_messaging_require_idle_db();
    return (cms_messaging_provider($service)['private'])($target,$request);
}
// Configuration dependency, not an include or activation of contact-inbox.
// A saved enabled target must be disconnected explicitly before token removal.
function cms_messaging_contact_target(string $service): ?string {
    cms_messaging_provider($service);
    $settings=sps_storage_json_read(sps_data_path('modules/contact-inbox/settings.dat'),[]);
    if (!is_array($settings)||isset($settings[$service])&&(!is_array($settings[$service])||!is_bool($settings[$service]['enabled']??null)))
        throw new RuntimeException('Invalid contact delivery configuration.');
    if (($settings[$service]['enabled']??false)!==true) return null;
    $target=$settings[$service]['to']??null;
    if (!is_string($target)||$target==='') throw new RuntimeException('Invalid contact recipient.');
    return $target;
}
function cms_messaging_verify_contact_token(string $service,string $target,string $token): void {
    cms_messaging_require_idle_db();
    $request=match($service) {
        'telegram'=>static fn($method,$params)=>sps_tg_api($method,$params,$token),
        'max'=>static fn($method,$path,$body=null)=>sps_max_api($method,$path,$body,$token),
        default=>throw new InvalidArgumentException('Unknown messaging provider.')
    };
    if (!cms_messaging_private_recipient($service,$target,$request)) throw new RuntimeException(cms_t('messaging_contact_verify_failed'));
}
function cms_messaging_send_private(string $service,string $target,string $text,string $token): array {
    try {cms_messaging_verify_contact_token($service,$target,$token);}
    catch (RuntimeException|InvalidArgumentException $e) {
        // Verification failed before a message mutation was attempted.
        return ['ok'=>false,'message_id'=>null];
    }
    return cms_messaging_send($service,$target,$text,false,$token);
}
function cms_messaging_public_url($service,$url) {
    if (!is_string($url) || $url==='') return '';
    $host=cms_messaging_provider($service)['public_host'];
    if (!filter_var($url,FILTER_VALIDATE_URL) || preg_match('~[\s\\\\<>"\x27]~',$url)) return '';
    $p=parse_url($url);
    if (($p['scheme'] ?? '')!=='https' || strtolower($p['host'] ?? '')!==$host || empty(trim($p['path'] ?? '','/'))
        || isset($p['user']) || isset($p['pass']) || isset($p['port'])) return '';
    return $url;
}

