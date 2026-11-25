<?php
require_once __DIR__.'/model.php';

// No personal account session, chat history scraping, text collection or AI transfer.
// Only a reference selected by an authorized editor or from an opted-in public channel is accepted.
function sps_digest_telegram_authorized($secret,$provided): bool {
    return is_string($secret) && preg_match('/^[A-Za-z0-9_-]{32,256}$/D',$secret)
        && is_string($provided) && hash_equals($secret,$provided);
}
function sps_digest_telegram_id($value): string {
    return is_int($value) || is_string($value)?(string)$value:'';
}
function sps_digest_telegram_update(array $update): int {
    $post=$update['channel_post'] ?? $update['edited_channel_post'] ?? $update['message'] ?? null;
    if (!is_array($post)) return 0;
    $chat=$post['chat'] ?? [];
    $chatId=sps_digest_telegram_id($chat['id'] ?? null);
    $forward=isset($update['message']);
    if ($forward) {
        // Reject all normal messages, private conversations and anonymous senders.
        if (!in_array($chat['type'] ?? '',['group','supergroup'],true) ||
            !empty($post['from']['is_bot']) || isset($post['sender_chat'])) return 0;
        $origin=$post['forward_origin'] ?? [];
        if (($origin['type'] ?? '')!=='channel') return 0;
        $channel=$origin['chat'] ?? [];
        $message=$origin['message_id'] ?? 0;
        $when=$origin['date'] ?? 0;
        $sender=sps_digest_telegram_id($post['from']['id'] ?? null);
        if (!preg_match('/^[1-9][0-9]{0,18}$/D',$sender)) return 0;
    } else {
        $channel=$chat;$message=$post['message_id'] ?? 0;$when=$post['date'] ?? 0;$sender='';
    }
    $username=$channel['username'] ?? '';
    $channelId=sps_digest_telegram_id($channel['id'] ?? null);
    if (($channel['type'] ?? '')!=='channel' || !is_string($username) ||
        !preg_match('/^[a-z][a-z0-9_]{3,31}$/iD',$username) ||
        !preg_match('/^-100[0-9]{4,16}$/D',$channelId) || !is_int($message) || $message<=0) return 0;
    $url='https://t.me/'.strtolower($username).'/'.$message;
    $id=hash('sha256',$url);
    $date=is_int($when) && $when>0?gmdate('Y-m-d',$when):'';
    return sps_digest_change(static function(&$state) use($forward,$chatId,$sender,$username,$channelId,$id,$url,$date) {
        $channels=$state['telegram_channels'] ?? [];
        if ($forward) {
            if (!in_array($chatId,$state['telegram_groups'] ?? [],true) ||
                !in_array($sender,$state['telegram_editors'] ?? [],true)) return 0;
        } elseif (!in_array('@'.strtolower($username),$channels,true) && !in_array($channelId,$channels,true)) return 0;
        if (isset($state['items'][$id])) return 0;
        if (count($state['items'])>=5000) throw new RuntimeException('Очередь заполнена.');
        $state['items'][$id]=['url'=>$url,'source'=>'https://t.me/'.strtolower($username),
            'kind'=>'telegram-reference','date'=>$date,'title'=>'Публикация @'.strtolower($username),
            'excerpt'=>'Ссылка для ручного ознакомления редактора.','added'=>time(),
            'published'=>[],'dismissed'=>false,'review'=>null,'edited'=>0];
        return 1;
    });
}
