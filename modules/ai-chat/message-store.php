<?php
require_once dirname(__DIR__,2).'/system/core/external-receipts.php';
require_once dirname(__DIR__,2).'/system/core/conversation-blocks.php';
// Internal persistence: callers establish the live member or guest/duty
// scope, sender, mode, permissions and transaction before entering the store.
function cms_chat_write_required(PDO $db): void {
    if (!$db->inTransaction()) throw new LogicException('Chat transaction required.');
}
function cms_chat_request_input($body,$locale,$nonce): array {
    $body=cms_plain_text($body,PHP_INT_MAX);$locale=cms_language($locale);
    if (!is_string($nonce)||!preg_match('/^[a-f0-9]{32}$/D',$nonce)) throw new InvalidArgumentException('Invalid request ID.');
    return [$body,$locale,$nonce];
}
function cms_chat_request_post(array $post): array {
    return [...cms_chat_request_input($post['question']??null,$post['language']??null,$post['request_key']??null),
        ($post['reply_to']??'')===''?null:cms_input_integer($post['reply_to'],1)];
}
function cms_chat_message_receipt(array $append,array $params=[],?string $result=null): array {
    $id=$append['id']??null;
    if(!is_int($id)||$id<0) throw new LogicException('Invalid message receipt.');
    $result??=match($append['status']??null){'complete'=>'saved','pending'=>'busy','error'=>'error',default=>throw new LogicException('Invalid message status.')};
    return ['result'=>$result,'params'=>$params,'message_id'=>$id>0?$id:null];
}
function cms_chat_store_domain(bool $guest): string {return $guest?'guest':'member';}
function cms_chat_store_actor(bool $guest,int $actor): ?int {
    if ($guest&&$actor!==0||!$guest&&$actor<1) throw new InvalidArgumentException('Invalid job actor.');
    return $guest?null:$actor;
}
function cms_chat_store_contains(PDO $db,bool $guest,string $chat,int $message,int $after=0): bool {
    return cms_query($db,'SELECT 1 FROM mod_ai_chat__messages WHERE chat_id=? AND domain=? AND id=? AND id>?',
        [$chat,cms_chat_store_domain($guest),$message,$after])->fetchColumn()!==false;
}
function cms_chat_store_receipt(PDO $db,bool $guest,string $chat,int $actor,int $message,string $phase,int $now): void {
    cms_external_receipt_inside($db,$guest?'ai-chat.guest':'ai-chat.member',$chat,$message,cms_chat_store_actor($guest,$actor),$phase,$now);
}
// A domain job is terminalized by the same transaction that records its
// external outcome. Expired is reserved for provably unclaimed requests.
// Claimed or restored-without-receipt work has an unconfirmed outcome;
// an already terminal journal remains authoritative after a partial restore.
function cms_chat_store_end_receipt_inside(PDO $db,bool $guest,string $chat,int $actor,int $message,string $intent,int $now): void {
    cms_chat_write_required($db);
    if (!in_array($intent,['expired','cancelled','failed'],true)) throw new LogicException('Invalid chat termination.');
    $adapter=$guest?'ai-chat.guest':'ai-chat.member';$principal=cms_chat_store_actor($guest,$actor);
    $phase=cms_external_attempt_phase($db,$adapter,$chat,$message);
    if (in_array($phase,['completed','failed','expired','cancelled','abandoned'],true)) return;
    if ($phase==='started'&&$intent==='expired') {
        if (!cms_external_expire_unclaimed_inside($db,$adapter,$chat,$message,$principal,$now,$now))
            throw new DomainException('Chat reservation changed.');
        return;
    }
    if ($phase==='claimed'||$phase===null) $intent='abandoned';
    elseif ($phase!=='started') throw new DomainException('Unknown chat reservation phase.');
    cms_chat_store_receipt($db,$guest,$chat,$actor,$message,$intent,$now);
}
// One CAS transition for a failed, expired or locally cancelled request.
function cms_chat_store_error_inside(PDO $db,bool $guest,string $chat,int $actor,int $now,?int $message=null): void {
    cms_chat_write_required($db);cms_chat_id($chat);
    $where=$message===null?'created_at<?':'message_id=?';
    $q=cms_query($db,"UPDATE mod_ai_chat__jobs SET status='error',finished_at=?
        WHERE chat_id=? AND domain=? AND actor_id IS NOT DISTINCT FROM ? AND status='pending' AND $where RETURNING message_id",
        [$now,$chat,cms_chat_store_domain($guest),cms_chat_store_actor($guest,$actor),$message??($now-180)]);
    $ids=$q->fetchAll(PDO::FETCH_COLUMN);$q->closeCursor();
    foreach($ids as $id) cms_chat_store_end_receipt_inside($db,$guest,$chat,$actor,(int)$id,$message===null?'expired':'failed',$now);
}
function cms_chat_store_expire_inside(PDO $db,bool $guest,string $chat,int $actor,int $now): void {
    cms_chat_store_error_inside($db,$guest,$chat,$actor,$now);
}
function cms_chat_store_fail(PDO $db,bool $guest,string $chat,int $actor,int $message): void {
    $write=static fn(PDO $db)=>cms_chat_store_error_inside($db,$guest,$chat,$actor,time(),$message);
    if ($db->inTransaction()) $write($db);else cms_transaction($db,$write);
}
function cms_chat_store_cancel_pending_inside(PDO $db,bool $guest,string $chat): void {
    cms_chat_write_required($db);cms_chat_id($chat);$now=time();
    $q=cms_query($db,"UPDATE mod_ai_chat__jobs SET status='error',finished_at=? WHERE chat_id=? AND domain=?
        AND status='pending' RETURNING message_id,actor_id",[$now,$chat,cms_chat_store_domain($guest)]);
    $rows=$q->fetchAll();$q->closeCursor();
    foreach($rows as $row) cms_chat_store_end_receipt_inside($db,$guest,$chat,(int)$row['actor_id'],(int)$row['message_id'],'cancelled',$now);
}
function cms_chat_store_prune_guests_inside(PDO $db,int $now): void {
    cms_chat_write_required($db);
    $q=cms_query($db,"UPDATE mod_ai_chat__jobs SET status='error',finished_at=? WHERE domain='guest' AND status='pending'
        AND chat_id IN (SELECT chat_id FROM mod_ai_chat__conversations WHERE domain='guest' AND expires_at<=?)
        RETURNING chat_id,message_id",[$now,$now]);
    $rows=$q->fetchAll();$q->closeCursor();
    foreach($rows as $row) cms_chat_store_end_receipt_inside($db,true,$row['chat_id'],0,(int)$row['message_id'],'expired',$now);
    cms_query($db,"DELETE FROM mod_ai_chat__conversations WHERE domain='guest' AND expires_at<=?",[$now]);
}
function cms_chat_store_require_pending(PDO $db,bool $guest,string $chat,int $actor,int $message,?array $expected=null): void {
    cms_chat_id($chat);
    $row=cms_query($db,"SELECT prompt_revision,permission_stamp FROM mod_ai_chat__jobs WHERE chat_id=? AND domain=?
        AND message_id=? AND actor_id IS NOT DISTINCT FROM ? AND status='pending'",
        [$chat,cms_chat_store_domain($guest),$message,cms_chat_store_actor($guest,$actor)])->fetch();
    if (!$row||($expected!==null&&($row['prompt_revision']!==$expected['prompt_revision']||$row['permission_stamp']!==$expected['stamp'])))
        throw new DomainException('AI request no longer pending or changed.');
}
function cms_chat_store_append_inside(PDO $db,bool $guest,string $chat,int|string $sender,string $mode,int $after,
    string $body,string $locale,string $nonce,?int $reply,?array $job): array {
    cms_chat_write_required($db);cms_chat_id($chat);$domain=cms_chat_store_domain($guest);
    if ($guest?(!in_array($sender,['guest','duty'],true)||!in_array($mode,['ai','duty'],true)||
        ($mode==='ai'&&($sender!=='guest'||$job===null))||($mode==='duty'&&$job!==null)):
        (!is_int($sender)||$sender<1||!in_array($mode,['ai','direct','group','mixed'],true)||
        ($mode==='ai'&&$job===null)||($job!==null&&!in_array($mode,['ai','mixed'],true))))
        throw new DomainException('Sender or AI action unavailable.');
    if ($job!==null&&(!is_string($job['prompt_revision']??null)||$job['prompt_revision']===''||!is_string($job['stamp']??null)||$job['stamp']===''))
        throw new InvalidArgumentException('Invalid AI reservation context.');
    [$body,$locale,$nonce]=cms_chat_request_input($body,$locale,$nonce);
    if ($job!==null&&strlen($body)>65536) throw new InvalidArgumentException('Message exceeds AI context budget.');
    if ($reply!==null&&!cms_chat_store_contains($db,$guest,$chat,$reply,$after)) throw new DomainException('Quoted message unavailable.');
    $actor=$guest?null:$sender;$kind=$guest?$sender:'user';
    // The supplied mode is trusted domain context, but its exact identity is
    // also checked here. A guest cannot attach to a member conversation.
    if (!cms_query($db,"SELECT 1 FROM mod_ai_chat__conversations WHERE chat_id=? AND domain=? AND ".($guest?'mode':'kind').'=?',[$chat,$domain,$mode])->fetchColumn())
        throw new DomainException('Conversation unavailable.');
    $now=time();cms_chat_store_expire_inside($db,$guest,$chat,$guest?0:$sender,$now);
    $old=cms_query($db,"SELECT x.id,x.body,x.locale,x.reply_to,j.status AS job_status FROM mod_ai_chat__messages x
        LEFT JOIN mod_ai_chat__jobs j ON j.message_id=x.id
        WHERE x.chat_id=? AND x.domain=? AND x.kind=? AND x.sender_id IS NOT DISTINCT FROM ? AND x.request_key=?",
        [$chat,$domain,$kind,$actor,$nonce])->fetch();
    if ($old) {
        if ((int)$old['id']<=$after) throw new DomainException('Request is outside the visible history.');
        if ($old['body']!==$body||$old['locale']!==$locale||$old['reply_to']!==$reply||($old['job_status']!==null)!==($job!==null))
            throw new DomainException('Request identity was already used.');
        return ['id'=>(int)$old['id'],'new'=>false,'status'=>$old['job_status']??'complete']+($guest?['body'=>$body,'locale'=>$locale]:[]);
    }
    $status=$job===null?'complete':'pending';
    if ($job!==null&&cms_query($db,"SELECT 1 FROM mod_ai_chat__jobs WHERE chat_id=? AND domain=? AND actor_id IS NOT DISTINCT FROM ? AND status='pending' LIMIT 1",
        [$chat,$domain,$actor])->fetchColumn()!==false) return ['id'=>0,'new'=>false,'status'=>'pending'];
    $id=cms_insert_id($db,'INSERT INTO mod_ai_chat__messages(chat_id,domain,sender_id,kind,body,locale,reply_to,request_key,created_at) VALUES(?,?,?,?,?,?,?,?,?)',
        [$chat,$domain,$actor,$kind,$body,$locale,$reply,$nonce,$now]);
    if ($job!==null) {
        cms_query($db,"INSERT INTO mod_ai_chat__jobs(message_id,chat_id,domain,actor_id,message_kind,status,prompt_revision,permission_stamp,created_at)
            VALUES(?,?,?,?,?,'pending',?,?,?)",[$id,$chat,$domain,$actor,$kind,$job['prompt_revision'],$job['stamp'],$now]);
        cms_chat_store_receipt($db,$guest,$chat,$guest?0:$sender,$id,'started',$now);
    }
    return ['id'=>$id,'new'=>true,'status'=>$status]+($guest?['body'=>$body,'locale'=>$locale]:[]);
}
function cms_chat_store_finish_inside(PDO $db,bool $guest,string $chat,int $actor,int $message,string $answer,string $locale,array $blocks=[]): void {
    cms_chat_write_required($db);$answer=cms_plain_text($answer,65536);$locale=cms_language($locale);$now=time();
    $domain=cms_chat_store_domain($guest);$principal=cms_chat_store_actor($guest,$actor);
    cms_chat_store_require_pending($db,$guest,$chat,$actor,$message);
    if (cms_external_attempt_phase($db,$guest?'ai-chat.guest':'ai-chat.member',$chat,$message)!=='claimed')
        throw new DomainException('AI request is not claimed.');
    if($blocks&&($guest||cms_query($db,"SELECT kind FROM mod_ai_chat__conversations WHERE chat_id=? AND domain='member'",[$chat])->fetchColumn()!=='ai'))
        throw new DomainException('Conversation block scope unavailable.');
    $encoded=json_encode(cms_conversation_blocks_validate($blocks),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $id=cms_insert_id($db,"INSERT INTO mod_ai_chat__messages(chat_id,domain,kind,body,blocks_json,locale,reply_to,created_at) VALUES(?,?,'assistant',?,?,?,?,?)",
        [$chat,$domain,$answer,$encoded,$locale,$message,$now]);
    if (cms_query($db,"UPDATE mod_ai_chat__jobs SET status='complete',reply_id=?,finished_at=?
        WHERE message_id=? AND chat_id=? AND domain=? AND actor_id IS NOT DISTINCT FROM ? AND status='pending'",
        [$id,$now,$message,$chat,$domain,$principal])->rowCount()!==1) throw new DomainException('AI request changed.');
    cms_chat_store_receipt($db,$guest,$chat,$actor,$message,'completed',$now);
}
function cms_chat_store_read_inside(PDO $db,bool $guest,string $chat,int $actor,int $through,int $after=0): void {
    cms_chat_write_required($db);
    if (!cms_chat_store_contains($db,$guest,$chat,$through,$after)) throw new DomainException('Message unavailable.');
    if ($guest) cms_query($db,"UPDATE mod_ai_chat__conversations SET read_through=CASE WHEN read_through>=? THEN read_through ELSE ? END WHERE chat_id=? AND domain='guest'",[$through,$through,$chat]);
    else cms_chat_membership_store()->advanceReadInside($db,$chat,$actor,$through);
}

// The scheduled recovery service also runs without an interactive visitor.
function cms_chat_store_recover_inside(PDO $db,int $now): int {
    cms_chat_write_required($db);
    $q=cms_query($db,"UPDATE mod_ai_chat__jobs SET status='error',finished_at=? WHERE status='pending' AND created_at<?
        RETURNING domain,chat_id,message_id,actor_id",[$now,$now-180]);
    $rows=$q->fetchAll();$q->closeCursor();
    foreach($rows as $row) cms_chat_store_end_receipt_inside($db,$row['domain']==='guest',$row['chat_id'],(int)$row['actor_id'],(int)$row['message_id'],'expired',$now);
    cms_chat_store_prune_guests_inside($db,$now);
    return count($rows);
}
