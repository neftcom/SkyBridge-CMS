<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
require_once dirname(__DIR__,2).'/system/core/content-delivery.php';
require_once dirname(__DIR__,2).'/system/bot-credentials.php';
function sps_tg_api($method,$params,?string $token=null) {
    $token ??=sps_bot_token('telegram');
    if (!sps_bot_valid_token('telegram',$token)) throw new InvalidArgumentException('Подключите Telegram-бота в настройках сайта.');
    if (!in_array($method,['getMe','getChat','getChatMember','sendMessage','getWebhookInfo','setWebhook','deleteWebhook'],true))
        throw new InvalidArgumentException('Неизвестная операция Telegram.');
    [$code,$result]=sps_bot_http('https://api.telegram.org/bot'.$token.'/'.$method,'POST',['Content-Type: application/json'],
        json_encode((object)$params,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),
        in_array($method,['getMe','getChat','getChatMember','getWebhookInfo'],true));
    if ($code<200 || $code===408 || $code>=500 || ($code>=300 && $code<400) || !is_array($result) || !is_bool($result['ok'] ?? null))
        throw new RuntimeException('Telegram не подтвердил ответ API (HTTP '.$code.').');
    return $result;
}
function sps_tg_bot_request(string $token,string $method,array $params=[]): array {
    return sps_tg_api($method,$params,$token);
}
function sps_tg_bot_public(array $bot,array $info,string $webhook): array {
    $url=$info['url'] ?? null;
    if (!is_string($url)) throw new RuntimeException('Telegram не подтвердил состояние webhook.');
    $username=$bot['username'] ?? '';
    return ['bot'=>is_string($username)&&preg_match('/^[a-z0-9_]{3,32}$/iD',$username)?'@'.$username:'',
        'connected'=>$url===$webhook,'other_webhook'=>$url!=='' && $url!==$webhook,
        'pending'=>max(0,(int)($info['pending_update_count'] ?? 0))];
}
function sps_tg_bot_checked(callable $api,string $token,string $method,array $params=[]) {
    $r=$api($token,$method,$params);
    if (!is_array($r) || ($r['ok'] ?? false)!==true || !array_key_exists('result',$r))
        throw new RuntimeException('Telegram не подтвердил операцию. Проверьте токен и подключение.');
    return $r['result'];
}
function sps_tg_dir($service='telegram') {
    if(!in_array($service,['telegram','max'],true)) throw new InvalidArgumentException('Неизвестный сервис.');
    $dir=sps_data_root().'/modules/'.$service;
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Нет доступа к хранилищу публикаций.');
    return $dir;
}
function sps_tg_settings($service='telegram') {
    $file=sps_tg_dir($service).'/settings.dat';
    if (!cms_record_is_file($file)) return ['channel'=>'','auto'=>false,'public_url'=>'','source'=>'pages','locale'=>cms_language_settings()['default'],'scope'=>'','after_seq'=>0,'after_time'=>0];
    $cfg=json_decode(cms_record_contents($file),true,32,JSON_THROW_ON_ERROR);
    if (!is_array($cfg)||!is_string($cfg['channel']??null)||!is_bool($cfg['auto']??null)||!is_string($cfg['scope']??null)||!is_string($cfg['public_url']??null)
        ||!is_int($cfg['after_seq']??null)||$cfg['after_seq']<0||!is_int($cfg['after_time']??null)||$cfg['after_time']<0)
        throw new RuntimeException('Invalid current distribution configuration.');
    cms_delivery_source_id($cfg['source']??null);cms_language($cfg['locale']??null);
    return $cfg;
}
function sps_tg_write($file,$value) {
    sps_storage_json_write($file,$value);
}
function sps_tg_connected($channel,$api='sps_tg_api') {
    if (!is_string($channel) || !preg_match('/^(@[a-z][a-z0-9_]{3,}|-100[0-9]+)$/iD',$channel))
        throw new InvalidArgumentException('Введите @имя или числовой идентификатор канала.');
    $me=$api('getMe',[]); $chat=$api('getChat',['chat_id'=>$channel]);
    if (empty($me['ok']) || empty($chat['ok']) || ($chat['result']['type'] ?? '')!=='channel')
        throw new RuntimeException('Проверьте токен и канал.');
    $id=(string)$chat['result']['id'];
    $membership=$api('getChatMember',['chat_id'=>$id,'user_id'=>$me['result']['id']]);
    $member=$membership['result'] ?? [];
    if (($member['status'] ?? '')!=='creator' && empty($member['can_post_messages']))
        throw new RuntimeException('У бота нет права публикации в канале.');
    return $id;
}
// Manual and scheduled delivery share the current content identity and receipt.
function sps_tg_publish(string $id,$api='sps_tg_api',string $service='telegram',?string $sourceId=null,?string $locale=null,?string $proof=null,bool $automatic=false,?string $expectedChannel=null): string {
    if (!in_array($service,['telegram','max'],true)) throw new InvalidArgumentException('Invalid service.');
    return sps_bot_lock(static function(array $state) use($id,$api,$service,$sourceId,$locale,$proof,$automatic,$expectedChannel) {
        $cfg=sps_tg_settings($service);$db=cms_db();
        if ($cfg['channel']===''||sps_bot_token($service,$state)==='') throw new DomainException('Подключите бота и канал.');
        if ($automatic&&!$cfg['auto']) return 'disabled';
        if (!$automatic&&$expectedChannel!==$cfg['channel']) throw new DomainException('Канал изменился. Обновите список.');
        $source=cms_delivery_source($db,$automatic?$cfg['source']:cms_delivery_source_id($sourceId));
        $locale=$automatic?$cfg['locale']:cms_language($locale);
        if (!$source||($automatic&&!hash_equals($cfg['scope'],$source['scope']))) throw new DomainException('Выбранный источник изменился или недоступен.');
        if (!$automatic&&(!is_string($proof)||!preg_match('/^[a-f0-9]{64}$/D',$proof))) throw new InvalidArgumentException('Refresh the publication list.');
        if ($automatic&&cms_delivery_next($db,$source,$locale,$service,$cfg['channel'],$cfg)!==$id) return 'changed';
        $item=cms_transaction($db,static fn(PDO $db)=>cms_delivery_claim($db,$service,$cfg['channel'],$source,$id,$locale,$proof,$automatic));
        if (!$item) return 'already';
        $result=$api('sendMessage',['chat_id'=>$cfg['channel'],'text'=>$item['message']]);
        if (($result['ok']??null)===false) {
            cms_delivery_finish($db,$service,$cfg['channel'],$id,$item['attempt'],'rejected');
            throw new RuntimeException('Канал отклонил публикацию. Проверьте права бота.');
        }
        $mid=$result['result']['message_id']??null;
        if (($result['ok']??null)!==true||(!is_int($mid)&&!is_string($mid))||(string)$mid==='') throw new RuntimeException('Отправка не подтверждена. Требуется сверка.');
        cms_delivery_finish($db,$service,$cfg['channel'],$id,$item['attempt'],'sent',(string)$mid);
        return 'sent';
    });
}
function sps_tg_auto_next(string $service,$api): ?string {
    $cfg=sps_tg_settings($service);
    if (!$cfg['auto']||$cfg['channel']==='') return null;
    $db=cms_db();$source=cms_delivery_source($db,$cfg['source']);
    if (!$source||!hash_equals($cfg['scope'],$source['scope'])) throw new DomainException('Источник рассылки изменился; подтвердите настройки.');
    $id=cms_delivery_next($db,$source,$cfg['locale'],$service,$cfg['channel'],$cfg);
    return $id===null?null:sps_tg_publish($id,$api,$service,null,null,null,true);
}

function sps_tg_resolve(string $id,bool $alreadyPosted,string $service,string $attempt,string $channel): void {
    if (!preg_match('/^[a-f0-9]{32}$/D',$attempt)) throw new InvalidArgumentException('Unknown delivery.');
    if (!in_array($service,['telegram','max'],true)||$channel==='') throw new InvalidArgumentException('Unknown channel.');
    sps_bot_lock(static function() use($id,$alreadyPosted,$service,$attempt,$channel) {
        cms_delivery_finish(cms_db(),$service,$channel,$id,$attempt,$alreadyPosted?'sent':'rejected');
    });
}
function sps_tg_configure(string $service,string $channel,string $public,bool $auto,string $sourceId,string $locale): void {
    $db=cms_db();$old=sps_tg_settings($service);$source=cms_delivery_source($db,cms_delivery_source_id($sourceId));
    if ($channel!==''&&!$source) throw new DomainException('Выберите открытое размещение или типизированные страницы.');
    cms_language($locale);
    $scope=$source['scope']??'';
    $baseline=$auto&&$old['auto']&&$old['channel']===$channel&&$old['source']===$sourceId&&$old['scope']===$scope&&$old['locale']===$locale
        ?['after_seq'=>$old['after_seq'],'after_time'=>$old['after_time']]:cms_delivery_baseline($db);
    sps_tg_write(sps_tg_dir($service).'/settings.dat',['channel'=>$channel,'public_url'=>$public,'auto'=>$auto&&$channel!=='','source'=>$sourceId,'scope'=>$scope,'locale'=>$locale]+$baseline);
}
