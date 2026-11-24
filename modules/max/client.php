<?php
require_once dirname(__DIR__).'/telegram/client.php';
function sps_max_api($method,$path,$body=null) {
    $token=getenv('SPS_MAX_BOT_TOKEN') ?: '';
    if (!$token || preg_match('/[\r\n]/',$token))throw new InvalidArgumentException('Задайте SPS_MAX_BOT_TOKEN в окружении сервера.');
    $headers="Authorization: ".$token."\r\nContent-Type: application/json\r\nConnection: close\r\n";
    $opts=['method'=>$method,'header'=>$headers,'timeout'=>8,'ignore_errors'=>true,'follow_location'=>0];
    if($body!==null)$opts['content']=json_encode($body,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
    $reply=@file_get_contents('https://platform-api2.max.ru'.$path,false,stream_context_create(['http'=>$opts]));
    $responseHeaders=function_exists('http_get_last_response_headers')?http_get_last_response_headers():($http_response_header ?? []);
    preg_match('~^HTTP/\S+ (\d{3})~',$responseHeaders[0] ?? '',$m);$code=(int)($m[1] ?? 0);
    if($code>=400 && $code<500 && $code!==408)return ['ok'=>false];
    $value=$reply===false?null:json_decode($reply,true,512,JSON_BIGINT_AS_STRING);
    if ($code<200 || $code>=300 || !is_array($value))throw new RuntimeException('MAX не подтвердил результат запроса.');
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
function sps_max_news_send($method,$params) {return sps_max_send($params['chat_id'],$params['text'],true);}
