<?php
require_once dirname(__DIR__).'/publication/catalog.php';
function sps_tg_api($method, $params) {
    $token=getenv('SPS_TELEGRAM_BOT_TOKEN') ?: '';
    if (!preg_match('/^\d+:[\w-]+$/D',$token)) throw new InvalidArgumentException('Токен бота не настроен.');
    $opts=['method'=>'POST','header'=>"Content-Type: application/json\r\nConnection: close\r\n",
        'content'=>json_encode($params,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),'timeout'=>8,
        'ignore_errors'=>true,'follow_location'=>0,'max_redirects'=>0];
    $body=@file_get_contents('https://api.telegram.org/bot'.$token.'/'.$method,false,stream_context_create(['http'=>$opts]));
    $result=json_decode($body===false?'':$body,true);
    if (!is_array($result) || !isset($result['ok'])) throw new RuntimeException('Нет подтвержденного ответа Telegram.');
    return $result;
}
function sps_tg_dir() {
    $dir=DR.'/data/storage/module.telegram';
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Нет доступа к хранилищу Telegram.');
    return $dir;
}
function sps_tg_settings() {
    $file=sps_tg_dir().'/settings.dat';
    return is_file($file) ? json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR) : ['channel'=>'','auto'=>false];
}
function sps_tg_write($file,$value) {
    $tmp=tempnam(dirname($file),'.pending-');
    if (!$tmp) throw new RuntimeException('Ошибка хранилища.');
    try {
        if (file_put_contents($tmp,json_encode($value,JSON_THROW_ON_ERROR))===false || !rename($tmp,$file))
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
function sps_tg_publish($id,$api='sps_tg_api') {
    $cfg=sps_tg_settings();
    if (!$cfg['channel'] || !getenv('SPS_TELEGRAM_BOT_TOKEN')) throw new RuntimeException('Подключите бота и канал.');
    $page=sps_feed_section('newstape'); $news=null;
    if ($page) foreach (sps_records($page,true) as $row) if ($row['id']===$id) { $news=$row; break; }
    if (!$news) throw new InvalidArgumentException('Новость не опубликована на сайте.');
    $file=sps_tg_dir().'/post-'.hash('sha256',$cfg['channel']."\n".$id).'.dat';
    $lock=fopen($file.'.lock','c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Не удалось заблокировать запись.');
    try {
        $receipt=is_file($file)?json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR):[];
        if (($receipt['status'] ?? '')==='sent') return 'Уже опубликовано.';
        if (($receipt['status'] ?? '')==='pending') throw new RuntimeException('Отправка не подтверждена. Сверьте с каналом перед повтором.');
        $receipt=['news'=>$id,'channel'=>$cfg['channel'],'status'=>'pending','time'=>time()];
        sps_tg_write($file,$receipt);
        $excerpt=preg_replace('/\s+/u',' ', $news['text']);
        preg_match('/^.{0,600}/us',$excerpt,$match);
        preg_match('/^.{0,240}/us',$news['title'],$title);
        $result=$api('sendMessage',['chat_id'=>$cfg['channel'],'text'=>$title[0]."\n\n".$match[0]."\n\n".$news['url']]);
        if (empty($result['ok'])) {
            $receipt['status']='rejected'; sps_tg_write($file,$receipt);
            throw new RuntimeException('Telegram отклонил публикацию. Проверьте права бота и повторите.');
        }
        if (empty($result['result']['message_id'])) throw new RuntimeException('Telegram не подтвердил номер сообщения.');
        $receipt['status']='sent'; $receipt['message_id']=$result['result']['message_id']; sps_tg_write($file,$receipt);
        return 'Опубликовано в Telegram.';
    } finally { flock($lock,LOCK_UN); fclose($lock); }
}

function sps_tg_resolve($id,$alreadyPosted) {
    $cfg=sps_tg_settings();
    if (!$cfg['channel'] || !System::validPath($id)) throw new InvalidArgumentException('Неизвестная новость.');
    $file=sps_tg_dir().'/post-'.hash('sha256',$cfg['channel']."\n".$id).'.dat';
    if (!is_file($file)) throw new RuntimeException('Нет отправки для сверки.');
    $lock=fopen($file.'.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Не удалось заблокировать запись.');
    try {
        $receipt=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
        if ($receipt['status']!=='pending') throw new RuntimeException('Отправка уже обработана.');
        $receipt['status']=$alreadyPosted?'sent':'rejected';
        $receipt['reconciled_at']=time();
        sps_tg_write($file,$receipt);
    } finally { flock($lock,LOCK_UN); fclose($lock); }
}
