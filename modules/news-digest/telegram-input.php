<?php
require_once __DIR__.'/model.php';

// Accept only deliberately submitted channel posts. Content is stored only for the
// exact source and delivery context with a current recorded permission; otherwise keep a reference.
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
    $context=$forward?$chatId:'channel';
    $raw=$post['text'] ?? $post['caption'] ?? '';
    $plain='';
    if (is_string($raw) && preg_match('//u',$raw)) {
        $plain=trim(preg_replace('/[\x00-\x1f\x7f\s]+/u',' ',$raw) ?? '');
        preg_match('/^.{0,12000}/us',$plain,$m);$plain=$m[0] ?? '';
    }
    $editTime=is_int($post['edit_date'] ?? null)?$post['edit_date']:(is_int($when)?$when:0);
    return sps_digest_change(static function(&$state) use($forward,$chatId,$sender,$username,$channelId,$id,$url,$date,$context,$message,$plain,$editTime,$update) {
        $channels=$state['telegram_channels'] ?? [];
        $selected=in_array('@'.strtolower($username),$channels,true) || in_array($channelId,$channels,true);
        if ($forward) {
            if (!$selected || !in_array($chatId,$state['telegram_groups'] ?? [],true) ||
                !in_array($sender,$state['telegram_editors'] ?? [],true)) return 0;
        } elseif (!$selected) return 0;
        if (!sps_digest_telegram_source_active($state,$channelId,$username) || ($forward && (sps_digest_source_disabled($state,$chatId) || sps_digest_source_disabled($state,$sender)))) return 0;
        $permission=sps_digest_telegram_permission($state,$channelId,$context);
        $entry=['url'=>$url,'source'=>'https://t.me/'.strtolower($username),
            'kind'=>'telegram-reference','date'=>$date,'title'=>'Публикация @'.strtolower($username),
            'excerpt'=>'Ссылка для ручного ознакомления редактора.','telegram_channel_id'=>$channelId,
            'telegram_message_id'=>$message,'telegram_context'=>$context,'telegram_editor_id'=>$sender,'telegram_revision'=>$editTime];
        // An explicit grant identifies a specific source even if it is forwarded to the group.
        if ($permission!==null && $plain!=='' && ($forward || in_array($channelId,$channels,true))) {
            $entry['kind']='telegram-news';$entry['source_text']=$plain;
            $entry['title']=sps_digest_text($plain,160) ?: $entry['title'];
            $entry['excerpt']=sps_digest_text($plain,2400);
            $entry['permission_revision']=$permission['revision'];
        }
        if (sps_digest_filter_issue($entry,$state)!==null) return 0;
        // Reuse the old URL-based key, including after a channel username change.
        $key=$id;
        if (!isset($state['items'][$key])) foreach ($state['items'] as $candidate=>$existing) {
            if (($existing['telegram_channel_id'] ?? '')===$channelId && ($existing['telegram_message_id'] ?? 0)===$message) {
                $key=$candidate;break;
            }
        }
        if (isset($state['items'][$key]) && isset($state['items'][$key]['telegram_channel_id']) && $state['items'][$key]['telegram_channel_id']!==$channelId)
            $key=hash('sha256','telegram:'.$channelId.':'.$message);
        if (isset(sps_digest_receipts(null,[$key])[$key])||sps_digest_alias_receipt($entry,sps_digest_receipt_aliases(null,sps_digest_alias_hashes([$entry])))) return 0;
        if (isset($state['items'][$key])) {
            $old=$state['items'][$key];
            if ($old['dismissed'] || isset(sps_digest_receipts(null,[$key])[$key])) return 0;
            // Don't replace an authorized article with a reference from another context.
            if ($entry['kind']!=='telegram-news') return 0;
            $upgrade=!sps_digest_ai_allowed($old,$state);
            $changed=($old['source_text'] ?? '')!==$plain || ($old['permission_revision'] ?? '')!==$entry['permission_revision'];
            $newer=$editTime>($old['telegram_revision'] ?? 0) && isset($update['edited_channel_post']);
            if ($upgrade || ($changed && $newer)) {
                $state['items'][$key]=array_replace($old,$entry,['review'=>null,'draft'=>null,'edited'=>time(),'ai_generation'=>bin2hex(random_bytes(16))]);
                return 1;
            }
            return 0;
        }
        $state['items'][$key]=$entry+['added'=>time(),'dismissed'=>false,'review'=>null,'edited'=>0];
        return 1;
    },null,static function(PDO $db,array $head)use($id,$channelId,$message): array {
        $ids=[$id,hash('sha256','telegram:'.$channelId.':'.$message)];
        foreach(sps_digest_items($db,$head) as $key=>$item) if(($item['telegram_channel_id']??'')===$channelId&&($item['telegram_message_id']??0)===$message) $ids[]=$key;
        return array_values(array_unique($ids));
    });
}
