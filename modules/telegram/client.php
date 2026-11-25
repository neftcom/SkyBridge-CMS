<?php
require_once dirname(__DIR__).'/publication/catalog.php';
require_once dirname(__DIR__).'/newstape/related.php';
function sps_tg_api($method, $params) {
    $token=getenv('SPS_TELEGRAM_BOT_TOKEN') ?: '';
    if (!preg_match('/^\d+:[\w-]+$/D',$token)) throw new InvalidArgumentException('Токен бота не настроен.');
    $opts=['method'=>'POST','header'=>"Content-Type: application/json\r\nConnection: close\r\n",
        'content'=>json_encode($params,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),'timeout'=>8,
        'ignore_errors'=>true,'follow_location'=>0,'max_redirects'=>0];
    $body=@file_get_contents('https://api.telegram.org/bot'.$token.'/'.$method,false,stream_context_create(['http'=>$opts]));
    $responseHeaders=function_exists('http_get_last_response_headers')?http_get_last_response_headers():($http_response_header ?? []);
    preg_match('~^HTTP/\S+ (\d{3})~',$responseHeaders[0] ?? '',$status);
    $code=(int)($status[1] ?? 0);
    if ($code<200 || $code===408 || $code>=500) throw new RuntimeException('Нет подтвержденного ответа Telegram.');
    $result=json_decode($body===false?'':$body,true,512,JSON_BIGINT_AS_STRING);
    if (!is_array($result) || !isset($result['ok'])) throw new RuntimeException('Нет подтвержденного ответа Telegram.');
    return $result;
}
function sps_tg_dir($service='telegram') {
    if(!in_array($service,['telegram','max'],true)) throw new InvalidArgumentException('Неизвестный сервис.');
    $dir=sps_data_root().'/modules/'.$service;
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Нет доступа к хранилищу публикаций.');
    return $dir;
}
function sps_tg_settings($service='telegram') {
    $file=sps_tg_dir($service).'/settings.dat';
    return is_file($file) ? json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR) : ['channel'=>'','auto'=>false];
}
function sps_tg_write($file,$value) {
    $tmp=tempnam(dirname($file),'.pending-');
    if (!$tmp) throw new RuntimeException('Ошибка хранилища.');
    try {
        $json=json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        if (file_put_contents($tmp,$json)!==strlen($json) || !rename($tmp,$file))
            throw new RuntimeException('Ошибка сохранения.');
    } finally { if (file_exists($tmp)) unlink($tmp); }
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
function sps_messenger_receipt_path($service,$channel,$id) {
    $rows=file(sps_data_root().'/modules/newstape/list.dat',FILE_IGNORE_NEW_LINES) ?: [];
    $ref=hash('sha256','legacy:'.$id);
    foreach ($rows as $line) {
        $fields=explode('^',$line);
        if ($fields[0]===$id) { $ref=sps_news_ref($fields); break; }
    }
    $dir=sps_tg_dir($service);
    $path=$dir.'/post-'.hash('sha256',$channel."\nref:".$ref).'.dat';
    if (is_file($path) || strlen($ref)!==64) return $path;
    // Older receipts used the public slug. Match their original article even after a rename.
    foreach (glob($dir.'/post-*.dat') ?: [] as $old) {
        $record=json_decode(file_get_contents($old),true);
        if (($record['channel'] ?? '')===$channel && isset($record['news']) && hash('sha256','legacy:'.$record['news'])===$ref) return $old;
    }
    return $path;
}
function sps_tg_publish($id,$api='sps_tg_api',$service='telegram') {
    $label=$service==='max'?'MAX':'Telegram';
    $cfg=sps_tg_settings($service);
    if (!$cfg['channel'] || !getenv($service==='max'?'SPS_MAX_BOT_TOKEN':'SPS_TELEGRAM_BOT_TOKEN')) throw new RuntimeException('Подключите бота и канал.');
    $page=sps_feed_section('newstape'); $news=null;
    if ($page) foreach (sps_records($page,true) as $row) if ($row['id']===$id) { $news=$row; break; }
    if (!$news) throw new InvalidArgumentException('Новость не опубликована на сайте.');
    $file=sps_messenger_receipt_path($service,$cfg['channel'],$id);
    $lock=fopen($file.'.lock','c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Не удалось заблокировать запись.');
    try {
        $receipt=is_file($file)?json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR):[];
        if (($receipt['status'] ?? '')==='sent') return 'Уже опубликовано.';
        if (($receipt['status'] ?? '')==='pending') throw new RuntimeException('Отправка не подтверждена. Сверьте с каналом перед повтором.');
        $receipt=['news'=>$id,'channel'=>$cfg['channel'],'status'=>'pending','time'=>time()];
        sps_tg_write($file,$receipt);
        $excerpt=preg_replace('/\s+/u',' ', ($news['summary'] ?: $news['text']));
        preg_match('/^.{0,600}/us',$excerpt,$match);
        preg_match('/^.{0,240}/us',$news['title'],$title);
        $result=$api('sendMessage',['chat_id'=>$cfg['channel'],'text'=>$title[0]."\n\n".$match[0]."\n\n".$news['url']]);
        if (empty($result['ok'])) {
            $receipt['status']='rejected'; sps_tg_write($file,$receipt);
            throw new RuntimeException($label.' отклонил публикацию. Проверьте права бота и повторите.');
        }
        if (empty($result['result']['message_id'])) throw new RuntimeException($label.' не подтвердил номер сообщения.');
        $receipt['status']='sent'; $receipt['message_id']=$result['result']['message_id']; sps_tg_write($file,$receipt);
        return 'Опубликовано в '.$label.'.';
    } finally { flock($lock,LOCK_UN); fclose($lock); }
}

function sps_tg_resolve($id,$alreadyPosted,$service='telegram',$key=null) {
    $cfg=sps_tg_settings($service);
    if (!$cfg['channel'] || !System::validPath($id)) throw new InvalidArgumentException('Неизвестная новость.');
    if ($key!==null && (!is_string($key) || !preg_match('/^post-[a-f0-9]{64}$/D',$key))) throw new InvalidArgumentException('Неизвестная отправка.');
    $file=$key===null ? sps_messenger_receipt_path($service,$cfg['channel'],$id) : sps_tg_dir($service).'/'.$key.'.dat';
    if (!is_file($file)) throw new RuntimeException('Нет отправки для сверки.');
    $lock=fopen($file.'.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Не удалось заблокировать запись.');
    try {
        $receipt=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
        if ($receipt['channel']!==$cfg['channel'] || ($key!==null && $receipt['news']!==$id) || $receipt['status']!=='pending') throw new RuntimeException('Отправка уже обработана.');
        $receipt['status']=$alreadyPosted?'sent':'rejected';
        $receipt['reconciled_at']=time();
        sps_tg_write($file,$receipt);
    } finally { flock($lock,LOCK_UN); fclose($lock); }
}
