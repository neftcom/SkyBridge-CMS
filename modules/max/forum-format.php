<?php
require_once dirname(__DIR__,2).'/system/core/discussion-bridge-format.php';

function sps_max_forum_id($value,bool $chat=false): string {
    if((!is_int($value)&&!is_string($value))||!preg_match($chat?'/^-?[1-9][0-9]{0,18}$/D':'/^[1-9][0-9]{0,18}$/D',(string)$value)||(string)(int)$value!==(string)$value)
        throw new InvalidArgumentException('Invalid MAX identity.');
    return (string)$value;
}
function sps_max_forum_mid($value): string {
    if(!is_string($value)) throw new InvalidArgumentException('Invalid MAX message identity.');
    return cms_discussion_bridge_external($value);
}
function sps_max_forum_event(array $update,string $bot): ?array {
    if(($update['update_type']??null)!=='message_created') return null;
    $m=$update['message']??null;
    if(!is_array($m)||!is_array($m['sender']??null)||!is_array($m['recipient']??null)||!is_array($m['body']??null)||
        ($m['sender']['is_bot']??null)!==false||!empty($m['body']['attachments'])||!is_string($m['body']['text']??null)) return null;
    $text=$m['body']['text'];
    if(strlen($text)>16384||!preg_match('//u',$text)||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$text)) return null;
    $text=trim($text);if($text==='') return null;
    try {
        $actor=sps_max_forum_id($m['sender']['user_id']??null);$message=sps_max_forum_mid($m['body']['mid']??null);
        $stamp=$m['timestamp']??null;
        if(!is_int($stamp)||$stamp<1000||$actor===$bot) return null;
        $date=intdiv($stamp,1000);$recipient=$m['recipient'];$type=$recipient['chat_type']??null;$link=$m['link']??null;
        if($type==='dialog') {
            if(sps_max_forum_id($recipient['user_id']??null)!==$bot||$link!==null) return null;
            if(preg_match('/^\/forumlink ([a-f0-9]{48})$/D',$text,$match)) return ['kind'=>'pair','actor'=>$actor,'message'=>$message,'date'=>$date,'code'=>$match[1]];
            if($text==='/forumunlink') return ['kind'=>'unlink','actor'=>$actor,'message'=>$message,'date'=>$date];
            return null;
        }
        // A MAX group is one explicit route, not a fictional nested topic.
        if($type!=='chat'||!empty($recipient['post_id'])||str_starts_with($text,'/')) return null;
        $chat=sps_max_forum_id($recipient['chat_id']??null,true);$parent=null;
        if($link!==null) {
            if(!is_array($link)||($link['type']??null)!=='reply'||!is_array($link['message']??null)||
                (isset($link['chat_id'])&&sps_max_forum_id($link['chat_id'],true)!==$chat)) return null;
            $parent=sps_max_forum_mid($link['message']['mid']??null);
            if($parent===$message) return null;
        }
        return ['kind'=>'reply','actor'=>$actor,'chat'=>$chat,'thread'=>'group','message'=>$message,'parent'=>$parent,'text'=>$text,'date'=>$date];
    }catch(InvalidArgumentException $e){return null;}
}
function sps_max_forum_send_request(array $job): array {
    $chat=sps_max_forum_id($job['chat'],true);
    if($job['thread']!=='group'||!is_string($job['text'])||!preg_match('/^.{1,4000}$/usD',$job['text'])) throw new InvalidArgumentException('Invalid MAX group delivery.');
    $body=['text'=>$job['text']];
    if($job['parent']!==null) $body['link']=['type'=>'reply','mid'=>sps_max_forum_mid($job['parent'])];
    return ['path'=>'/messages?chat_id='.$chat.'&disable_link_preview=true','body'=>$body];
}
function sps_max_forum_confirmation(array $job,array $response): ?string {
    if(($response['ok']??null)===false) return null;
    $m=$response['result']['message']??null;
    if(($response['ok']??null)!==true||!is_array($m)||($m['recipient']['chat_type']??null)!=='chat'||
        sps_max_forum_id($m['recipient']['chat_id']??null,true)!==$job['chat']) throw new RuntimeException('MAX group delivery not confirmed.');
    return sps_max_forum_mid($m['body']['mid']??null);
}
function sps_max_forum_group_confirm(array $chat,array $member,string $id,string $bot): bool {
    if(($chat['type']??null)!=='chat'||($chat['status']??null)!=='active'||($member['is_bot']??null)!==true) return false;
    try {if(sps_max_forum_id($chat['chat_id']??null,true)!==$id||sps_max_forum_id($member['user_id']??null)!==$bot) return false;}
    catch(InvalidArgumentException $e){return false;}
    return ($member['is_owner']??null)===true||(($member['is_admin']??null)===true&&is_array($member['permissions']??null)&&in_array('read_all_messages',$member['permissions'],true));
}

function sps_max_forum_subscription_model(array $raw,string $endpoint): array {
    $list=$raw['subscriptions']??null;
    if(!is_array($list)||!array_is_list($list)) throw new RuntimeException('Invalid MAX subscription list.');
    $own=false;$other=false;$different=false;
    foreach($list as $sub) {
        if(!is_array($sub)||!is_string($sub['url']??null)) throw new RuntimeException('Invalid MAX subscription.');
        if($sub['url']!==$endpoint) {$other=true;continue;}
        if($own) throw new RuntimeException('Duplicate MAX subscription.');
        $own=true;$different=($sub['update_types']??null)!==['message_created'];
    }
    return ['registered'=>$own,'other'=>$other,'different'=>$different];
}
