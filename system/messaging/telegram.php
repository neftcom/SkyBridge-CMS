<?php
require_once dirname(__DIR__).'/bot-credentials.php';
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
