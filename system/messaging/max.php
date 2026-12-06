<?php
require_once dirname(__DIR__).'/bot-credentials.php';
function sps_max_api($method,$path,$body=null,?string $token=null) {
    $token ??=sps_bot_token('max');
    if (!sps_bot_valid_token('max',$token)) throw new InvalidArgumentException('Подключите MAX-бота в настройках сайта.');
    if (!in_array($method,['GET','POST','DELETE'],true) || !is_string($path) || !str_starts_with($path,'/') || str_contains($path,"\r") || str_contains($path,"\n"))
        throw new InvalidArgumentException('Некорректная операция MAX.');
    if($method==='DELETE'&&(!str_starts_with($path,'/subscriptions?url=')||!preg_match('/^[A-Za-z0-9%._~-]+$/D',substr($path,19)))) throw new InvalidArgumentException('Invalid MAX unsubscribe operation.');
    [$code,$value]=sps_bot_http('https://platform-api2.max.ru'.$path,$method,
        ['Authorization: '.$token,'Content-Type: application/json'],$body===null?null:json_encode($body,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),$method==='GET');
    if ($code>=400 && $code<500 && !in_array($code,[408,429],true)) return ['ok'=>false];
    if ($code<200 || $code>=300 || !is_array($value)) throw new RuntimeException('MAX не подтвердил результат запроса.');
    if(($value['success']??null)===false) return ['ok'=>false];
    return ['ok'=>true,'result'=>$value];
}
function sps_max_connected($id,$api='sps_max_api') {
    if(!is_string($id)||!preg_match('/^-?[1-9]\d{0,18}$/D',$id))throw new InvalidArgumentException('Укажите числовой ID канала MAX.');
    $chat=$api('GET','/chats/'.$id);$member=$api('GET','/chats/'.$id.'/members/me');$m=$member['result'] ?? [];
    if(($chat['result']['type'] ?? '')!=='channel'||($chat['result']['status'] ?? '')!=='active' ||
        (empty($m['is_owner']) && (empty($m['is_admin']) || !array_intersect(['write','post_edit_delete_message'],$m['permissions'] ?? []))))
        throw new RuntimeException('Проверьте канал MAX и право бота писать посты.');
    return (string)$chat['result']['chat_id'];
}
function sps_max_send($target,$text,$preview=false,$api='sps_max_api') {
    $user=str_starts_with($target,'user:');$id=$user?substr($target,5):$target;
    if(!preg_match('/^-?[1-9]\d{0,18}$/D',$id))throw new InvalidArgumentException('Некорректный ID MAX.');
    $result=$api('POST','/messages?'.($user?'user_id':'chat_id').'='.$id.($preview?'':'&disable_link_preview=true'),['text'=>$text]);
    if(empty($result['ok']))return ['ok'=>false];
    $mid=$result['result']['message']['body']['mid'] ?? null;
    if (!$mid)throw new RuntimeException('MAX не подтвердил номер сообщения.');
    return ['ok'=>true,'result'=>['message_id'=>$mid]];
}
