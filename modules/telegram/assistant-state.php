<?php
require_once dirname(__DIR__,2).'/system/bot-credentials.php';
require_once dirname(__DIR__,2).'/system/core/locale.php';
require_once dirname(__DIR__,2).'/system/core/external-receipts.php';

function sps_assistant_message(array $update): ?array {
    $m=$update['message'] ?? null;$uid=$update['update_id'] ?? null;
    if (!is_array($m) || !is_int($uid) || $uid<0 || ($m['chat']['type'] ?? '')!=='private'
        || ($m['from']['is_bot'] ?? true)!==false || !empty($m['sender_chat'])) return null;
    $rawChat=$m['chat']['id'] ?? null;$rawFrom=$m['from']['id'] ?? null;
    if ((!is_int($rawChat) && !is_string($rawChat)) || (!is_int($rawFrom) && !is_string($rawFrom))) return null;
    $chat=(string)$rawChat;$from=(string)$rawFrom;
    if (!preg_match('/^[1-9]\d{0,18}$/D',$chat) || $chat!==$from) return null;
    $text=$m['text'] ?? '';
    if (!is_string($text) || !preg_match('//u',$text) || strlen($text)>16384) return null;
    $text=trim($text);
    $action='question';$query=$text;
    if (str_starts_with($text,'/')) {
        if (!preg_match('/^\/([a-z]+)(?:@[a-zA-Z0-9_]+)?(?:\s+(.*))?$/usD',$text,$match)) $action='help';
        else {$action=in_array($match[1],['start','help','ai','stop','search','contact'],true)?$match[1]:'help';$query=trim($match[2] ?? '');}
    } elseif ($text==='') $action='help';
    $name=$m['from']['username'] ?? '';
    if (!is_string($name) || !preg_match('/^[a-zA-Z0-9_]{3,32}$/D',$name)) $name='';
    return ['update'=>$uid,'chat'=>$chat,'username'=>$name,'action'=>$action,'query'=>$query,'language'=>cms_language_tag($m['from']['language_code'] ?? null)];
}
function sps_assistant_state_address(): array {
    $address=cms_store_address(sps_module_data('telegram').'/assistant-state.json');
    if (!$address||$address['space']!=='module:telegram'||$address['key']!=='assistant-state.json')
        throw new LogicException('Invalid assistant state namespace.');
    return $address;
}
function sps_assistant_state_decode(?string $raw): array {
    $state=$raw===null?['version'=>1,'day'=>'','ai'=>0,'minute'=>0,'requests'=>0,'chats'=>[],'receipts'=>[]]:
        json_decode($raw,true,64,JSON_THROW_ON_ERROR);
    if (!is_array($state)||($state['version']??null)!==1||!is_string($state['day']??null)||!is_int($state['ai']??null)
        ||!is_int($state['minute']??null)||!is_int($state['requests']??null)
        ||!is_array($state['chats']??null)||!is_array($state['receipts']??null))
        throw new RuntimeException('Недоступно состояние помощника.');
    return $state;
}
function sps_assistant_state_read(PDO $db): array {
    return sps_assistant_state_decode(cms_store_read(sps_assistant_state_address(),$db));
}
function sps_assistant_state_change(callable $fn): mixed {
    return cms_store_mutate_module(cms_db(),sps_assistant_state_address(),static function(?string $raw, PDO $db) use($fn): array {
        $state=sps_assistant_state_decode($raw);
        $result=$fn($state,$db);
        return [json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$result];
    });
}
function sps_assistant_require_pending(PDO $db,string $id,string $attempt): void {
    $row=sps_assistant_state_read($db)['receipts'][$id]??null;
    if (!$row||($row['attempt']??null)!==$attempt||$row['status']!=='pending')
        throw new DomainException('Assistant attempt changed.');
}
function sps_assistant_prune_inside(PDO $db,array &$state,int $now): int {
    if (!$db->inTransaction()) throw new LogicException('Assistant recovery transaction required.');
    $n=0;
    foreach($state['receipts'] as $id=>$row) if ($row['at']<$now-7*86400) {
        if ($row['status']==='pending') {
            $phase=cms_external_attempt_phase($db,'telegram.assistant',$id,$row['attempt']);
            if($phase==='started') {
                if(!cms_external_expire_unclaimed_inside($db,'telegram.assistant',$id,$row['attempt'],null,$now,$now-7*86400))
                    throw new DomainException('Assistant reservation changed during recovery.');
            } elseif($phase==='claimed') {
                // A claimed request may have reached Telegram. Retention
                // cleanup never represents that request as provably unsent.
                cms_external_receipt_inside($db,'telegram.assistant',$id,$row['attempt'],null,'abandoned',$now);
            }
        }
        unset($state['receipts'][$id]);++$n;
    }
    foreach($state['chats'] as $id=>$row) if ($row['last']<$now-30*86400) {unset($state['chats'][$id]);++$n;}
    return $n;
}
function sps_assistant_recover(int $now): int {
    if (cms_store_read(sps_assistant_state_address(),cms_db())===null) return 0;
    return sps_assistant_state_change(static fn(array &$state,PDO $db)=>sps_assistant_prune_inside($db,$state,$now));
}
function sps_assistant_claim(array $message,array $cfg,?int $now=null): array {
    $now ??=time();$day=gmdate('Y-m-d',$now);$bot=explode(':',$cfg['token'],2)[0];
    $receipt=hash('sha256',$bot.':'.$message['update']);
    $chat=hash_hmac('sha256',$bot.':'.$message['chat'],$cfg['secret']);
    return sps_assistant_state_change(static function(array &$state, PDO $db) use($message,$cfg,$now,$day,$receipt,$chat) {
        // Prune once per minute (and via the existing recovery scheduler),
        // not on every incoming message. Same bounded seven-day policy.
        $minute=intdiv($now,60);
        if($state['minute']!==$minute) {
            sps_assistant_prune_inside($db,$state,$now);
            $state['minute']=$minute;$state['requests']=0;
        }
        if (isset($state['receipts'][$receipt])) return ['mode'=>'ignore'];
        if ($state['day']!==$day) {$state['day']=$day;$state['ai']=0;}
        // Bound webhook abuse independently of the configurable model budget.
        if (($state['requests']>=120 || count($state['receipts'])>=100000) && $message['action']!=='stop') return ['mode'=>'ignore'];
        $state['requests']++;
        $row=$state['chats'][$chat] ?? ['consent'=>0,'last'=>0,'day'=>$day,'ai'=>0,'contacts'=>0];
        if ($row['day']!==$day) {$row['day']=$day;$row['ai']=0;$row['contacts']=0;}
        $mode=$message['action'];
        if ($row['last']>$now-2 && !in_array($mode,['stop','ai'],true)) return ['mode'=>'ignore'];
        $row['last']=$now;
        if ($mode==='ai') $row['consent']=$now+30*86400;
        elseif ($mode==='stop') $row['consent']=0;
        elseif ($mode==='question') {
            if (!$cfg['ai'] || $row['consent']<$now) $mode='search';
            elseif ($state['ai']>=$cfg['daily'] || $row['ai']>=$cfg['per_chat']) $mode='quota';
            else {++$state['ai'];++$row['ai'];}
        } elseif ($mode==='contact') {
            if ($row['contacts']>=3) $mode='contact-quota';
            else ++$row['contacts'];
        }
        $state['chats'][$chat]=$row;
        $attempt=bin2hex(random_bytes(16));
        $state['receipts'][$receipt]=['at'=>$now,'status'=>'pending','attempt'=>$attempt];
        cms_external_receipt_inside($db,'telegram.assistant',$receipt,$attempt,null,'started',$now);
        return ['mode'=>$mode,'receipt'=>$receipt,'attempt'=>$attempt];
    });
}
function sps_assistant_finish(string $id,string $attempt,string $status): bool {
    if (!in_array($status,['sent','failed','cancelled'],true)||!cms_core_event_detail_id($id,64)||!cms_core_event_detail_id($attempt))
        throw new InvalidArgumentException('Invalid assistant receipt.');
    return sps_assistant_state_change(static function(array &$state, PDO $db) use($id,$attempt,$status): bool {
        $row=$state['receipts'][$id]??null;
        if (!$row||($row['attempt']??null)!==$attempt||$row['status']!=='pending') return false;
        $state['receipts'][$id]['status']=$status;
        cms_external_receipt_inside($db,'telegram.assistant',$id,$attempt,null,match($status) {
            'sent'=>'completed','failed'=>'failed','cancelled'=>'cancelled'
        },time());
        return true;
    });
}

function sps_assistant_consent_current(array $message,array $cfg,?int $now=null): bool {
    $now ??=time();$bot=explode(':',$cfg['token'],2)[0];
    $chat=hash_hmac('sha256',$bot.':'.$message['chat'],$cfg['secret']);
    $state=sps_assistant_state_read(cms_db());
    return is_int($state['chats'][$chat]['consent']??null)&&$state['chats'][$chat]['consent']>=$now;
}
