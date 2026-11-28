<?php
require_once dirname(__DIR__,2).'/system/core/block-actions.php';
require_once dirname(__DIR__,2).'/system/core/block-actor.php';
require_once dirname(__DIR__,2).'/system/ai/client.php';
require_once dirname(__DIR__,2).'/system/ai/prompts.php';
function cms_chat_db(): PDO {return cms_module_db('ai-chat');}
function cms_chat_history(PDO $db,int $block,int $account,int $page,int $size): array {
    $count=(int)cms_query($db,'SELECT count(*) FROM mod_ai_chat__turns WHERE block_id=? AND account_id=?',[$block,$account])->fetchColumn();
    $pages=max(1,(int)ceil($count/$size));$page=min(max(1,$page),$pages);
    $rows=cms_query($db,'SELECT id,locale,question,answer,status,created_at FROM mod_ai_chat__turns WHERE block_id=? AND account_id=? ORDER BY id DESC LIMIT ? OFFSET ?',[$block,$account,$size,($page-1)*$size])->fetchAll();
    foreach($rows as &$row) if ($row['status']==='pending' && (int)$row['created_at']<time()-180) $row['status']='error';
    unset($row);return ['items'=>array_reverse($rows),'pages'=>$pages,'number'=>$page];
}
function cms_chat_messages(PDO $db,int $block,int $account,int $turns,string $question,array $prompt): array {
    $rows=cms_query($db,"SELECT question,answer FROM mod_ai_chat__turns WHERE block_id=? AND account_id=? AND status='complete' ORDER BY id DESC LIMIT ?",[$block,$account,$turns])->fetchAll();
    $history=[];$bytes=strlen($question);
    foreach($rows as $row) {
        $size=strlen($row['question'])+strlen($row['answer']);
        if ($bytes+$size>65536) break;
        $bytes+=$size;$history[]=['question'=>$row['question'],'answer'=>$row['answer']];
    }
    return [['role'=>'system','content'=>$prompt['text']],['role'=>'user','content'=>json_encode(
        ['history'=>array_reverse($history),'question'=>$question],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]];
}
function cms_chat_reply($raw): string {
    $value=sps_ai_result_object($raw,['answer']);
    return cms_plain_text($value['answer'],65536);
}
function cms_chat_action(array $block,object $user,string $action,array $post,?callable $model=null): array {
    $id=(int)$block['id'];$account=(int)$user->id;$c=$block['config'];
    if (!in_array($action,['chat_send','chat_clear'],true)) throw new InvalidArgumentException('Unknown action.');
    $db=cms_chat_db();$lockDir=sps_private_area('chat-locks');
    // A user cannot execute simultaneous paid requests through multiple blocks.
    $lock=fopen($lockDir.'/'.hash('sha256',(string)$account).'.lock','c');
    if (!$lock) throw new RuntimeException('Chat unavailable.');
    if (!flock($lock,LOCK_EX|LOCK_NB)) {fclose($lock);return ['result'=>'busy'];}
    try {
        if (!cms_block_actor_current($db,$block,$user)) return ['result'=>'unavailable'];
        if ($action==='chat_clear') {
            if (($post['confirm']??null)!=='1') throw new InvalidArgumentException('Confirm deletion.');
            cms_query($db,'DELETE FROM mod_ai_chat__turns WHERE block_id=? AND account_id=?',[$id,$account]);
            return ['result'=>'saved'];
        }
        if (($post['consent']??null)!=='1') throw new InvalidArgumentException('Consent required.');
        $question=cms_plain_text($post['question']??null,16384);$locale=cms_language($post['language']??null);
        $nonce=$post['request_key']??null;
        if (!is_string($nonce)||!preg_match('/^[a-f0-9]{32}$/D',$nonce)) throw new InvalidArgumentException('Invalid request ID.');
        cms_query($db,"UPDATE mod_ai_chat__turns SET status='error',finished_at=? WHERE block_id=? AND account_id=? AND status='pending' AND created_at<?",[time(),$id,$account,time()-180]);
        $old=cms_query($db,'SELECT status FROM mod_ai_chat__turns WHERE block_id=? AND account_id=? AND request_key=?',[$id,$account,$nonce])->fetchColumn();
        if ($old!==false) return ['result'=>match($old){'complete'=>'saved','pending'=>'busy',default=>'error'}];
        if (!cms_ai_allowed('ai-chat','private-chat')) return ['result'=>'unavailable'];
        $prompt=sps_ai_prompt('chat',$locale);
        if (!cms_rate_reserve('ai-chat-user',(string)$id.':'.$account,(int)$c['per_minute'],60)) return ['result'=>'limit'];
        if (!cms_rate_reserve('ai-chat-block',(string)$id,(int)$c['daily_limit'],86400)) return ['result'=>'limit'];
        $messages=cms_chat_messages($db,$id,$account,(int)$c['context_turns'],$question,$prompt);
        if (!cms_block_actor_current($db,$block,$user)) return ['result'=>'unavailable'];
        cms_query($db,'INSERT INTO mod_ai_chat__turns(block_id,account_id,request_key,locale,question,prompt_revision,created_at) VALUES(?,?,?,?,?,?,?)',
            [$id,$account,$nonce,$locale,$question,$prompt['revision'],time()]);
        $turn=(int)$db->lastInsertId();
        try {
            // No open SQL transaction or PHP session during the network call.
            $stamp=cms_ai_permission_stamp('ai-chat','private-chat');
            $answer=cms_chat_reply(($model??static fn(array $m)=>cms_ai_model('ai-chat','private-chat',$m))($messages));
            cms_ai_assert_stamp('ai-chat','private-chat',$stamp);
            if (!hash_equals($prompt['revision'],sps_ai_prompt('chat',$locale)['revision'])||!cms_block_actor_current($db,$block,$user))
                throw new RuntimeException('Request context changed.');
            $q=cms_query($db,"UPDATE mod_ai_chat__turns SET answer=?,status='complete',finished_at=? WHERE id=? AND block_id=? AND account_id=? AND status='pending'",[$answer,time(),$turn,$id,$account]);
            return ['result'=>$q->rowCount()===1?'saved':'unavailable'];
        } catch(Throwable $e) {
            cms_query($db,"UPDATE mod_ai_chat__turns SET status='error',finished_at=? WHERE id=? AND block_id=? AND account_id=? AND status='pending'",[time(),$turn,$id,$account]);
            error_log('CMS: AI conversation failed: '.get_class($e));
            return ['result'=>'error'];
        }
    } finally {flock($lock,LOCK_UN);fclose($lock);}
}
