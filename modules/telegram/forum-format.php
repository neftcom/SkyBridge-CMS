<?php
// Telegram's identifiers are exact decimal strings; never use float or
// usernames to authorize a message. The webhook secret is checked earlier.
function sps_tg_forum_id($value,bool $chat=false): string {
    if((!is_int($value)&&!is_string($value))||!preg_match($chat?'/^-100[0-9]{1,15}$/D':'/^[1-9][0-9]{0,18}$/D',(string)$value)) throw new InvalidArgumentException('Invalid Telegram identity.');
    $id=(string)$value;
    if((string)(int)$id!==$id) throw new InvalidArgumentException('Telegram identity exceeds integer range.');
    return $id;
}
function sps_tg_forum_event(array $update): ?array {
    $m=$update['message']??null;
    if(!is_array($m)||!is_array($m['chat']??null)||!is_array($m['from']??null)||($m['from']['is_bot']??null)!==false||
        !empty($m['sender_chat'])||!empty($m['is_automatic_forward'])||isset($m['via_bot'])||isset($m['forward_origin'])||isset($m['forward_from'])||isset($m['forward_from_chat'])||
        !is_string($m['text']??null)||!preg_match('//u',$m['text'])||strlen($m['text'])>16384) return null;
    $text=trim($m['text']);if($text==='') return null;
    try {
        $actor=sps_tg_forum_id($m['from']['id']??null);
        $message=sps_tg_forum_id($m['message_id']??null);
        $date=$m['date']??null;if(!is_int($date)||$date<1) return null;
        $type=$m['chat']['type']??null;
        if($type==='private'&&sps_tg_forum_id($m['chat']['id']??null)===$actor) {
            if(preg_match('/^\/forumlink ([a-f0-9]{48})$/D',$text,$match)) return ['kind'=>'pair','actor'=>$actor,'message'=>$message,'date'=>$date,'code'=>$match[1]];
            if($text==='/forumunlink') return ['kind'=>'unlink','actor'=>$actor,'message'=>$message,'date'=>$date];
            return null;
        }
        if($type!=='supergroup'||($m['is_topic_message']??null)!==true||str_starts_with($text,'/')) return null;
        $chat=sps_tg_forum_id($m['chat']['id']??null,true);$thread=sps_tg_forum_id($m['message_thread_id']??null);
        if($thread==='1') return null;
        $parent=null;
        if(array_key_exists('reply_to_message',$m)) {
            $p=$m['reply_to_message'];
            if(!is_array($p)||($p['chat']['type']??null)!=='supergroup'||sps_tg_forum_id($p['chat']['id']??null,true)!==$chat) return null;
            $parentId=sps_tg_forum_id($p['message_id']??null);
            // The thread's service/root message is the top of the discussion.
            if($parentId!==$thread) {
                if(sps_tg_forum_id($p['message_thread_id']??null)!==$thread||$parentId===$message) return null;
                $parent=$parentId;
            }
        }
        if(isset($m['external_reply'])||isset($m['quote'])&&$parent===null) return null;
        return ['kind'=>'reply','actor'=>$actor,'chat'=>$chat,'thread'=>$thread,'message'=>$message,'parent'=>$parent,'text'=>$text,'date'=>$date];
    }catch(InvalidArgumentException $e){return null;}
}
function sps_tg_forum_reserved_command(array $update): bool {
    $text=$update['message']['text']??null;
    return is_string($text)&&preg_match('/^\s*\/forum(?:link|unlink)(?:@[\w]+)?(?:\s|$)/i',$text)===1;
}
function sps_tg_forum_send_params(array $job): array {
    $p=['chat_id'=>sps_tg_forum_id($job['chat'],true),'message_thread_id'=>(int)sps_tg_forum_id($job['thread']),
        'text'=>$job['text'],'link_preview_options'=>['is_disabled'=>true]];
    if($p['message_thread_id']===1) throw new InvalidArgumentException('Select a dedicated forum topic.');
    if($job['parent']!==null) $p['reply_parameters']=['message_id'=>(int)sps_tg_forum_id($job['parent']),'allow_sending_without_reply'=>false];
    return $p;
}

// Telegram owns response format only. The common bridge owns reservations,
// terminal receipts and recovery. No malformed confirmation is a rejection.
function sps_tg_forum_confirmation(array $job,$reply): ?string {
    if(is_array($reply)&&($reply['ok']??null)===false) return null;
    $r=is_array($reply)?($reply['result']??null):null;
    if(!is_array($reply)||($reply['ok']??null)!==true||!is_array($r)||
        sps_tg_forum_id($r['chat']['id']??null,true)!==$job['chat']||
        sps_tg_forum_id($r['message_thread_id']??null)!==$job['thread'])
        throw new RuntimeException('Forum delivery not confirmed.');
    return sps_tg_forum_id($r['message_id']??null);
}
