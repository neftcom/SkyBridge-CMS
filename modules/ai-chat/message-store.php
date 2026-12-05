<?php
require_once dirname(__DIR__,2).'/system/core/external-receipts.php';
// Internal persistence. Callers must establish the live member or guest/duty
// scope, sender, mode, permissions and transaction before using this store.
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
function cms_chat_store_table(bool $guest): string {return $guest?'mod_ai_chat__guest_messages':'mod_ai_chat__messages';}
function cms_chat_store_contains(PDO $db,bool $guest,string $chat,int $message,int $after=0): bool {
    return cms_query($db,'SELECT 1 FROM '.cms_chat_store_table($guest).' WHERE chat_id=? AND id=? AND id>?',[$chat,$message,$after])->fetchColumn()!==false;
}
// The existing module rows are adapters for the common private receipt
// protocol. Both expiry and explicit failure share the same scoped CAS.
function cms_chat_store_receipt(PDO $db,bool $guest,string $chat,int $actor,int $message,string $phase,int $now): void {
    cms_external_receipt_inside($db,$guest?'ai-chat.guest':'ai-chat.member',$chat,$message,$guest?null:$actor,$phase,$now);
}
function cms_chat_store_error_inside(PDO $db,bool $guest,string $chat,int $actor,int $now,?int $message=null): void {
    cms_chat_write_required($db);
    $where=$message===null?'created_at<?':($guest?'id=?':'message_id=?');
    $target=$message??($now-180);
    $q=$guest?cms_query($db,"UPDATE mod_ai_chat__guest_messages SET status='error' WHERE chat_id=? AND status='pending' AND $where RETURNING id",[$chat,$target]):
        cms_query($db,"UPDATE mod_ai_chat__jobs SET status='error',finished_at=? WHERE chat_id=? AND actor_id=? AND status='pending' AND $where RETURNING message_id",[$now,$chat,$actor,$target]);
    $ids=$q->fetchAll(PDO::FETCH_COLUMN);$q->closeCursor();
    foreach($ids as $id) cms_chat_store_receipt($db,$guest,$chat,$actor,(int)$id,$message===null?'expired':'failed',$now);
}
function cms_chat_store_expire_inside(PDO $db,bool $guest,string $chat,int $actor,int $now): void {
    cms_chat_store_error_inside($db,$guest,$chat,$actor,$now);
}
function cms_chat_store_fail(PDO $db,bool $guest,string $chat,int $actor,int $message): void {
    $write=static fn(PDO $db)=>cms_chat_store_error_inside($db,$guest,$chat,$actor,time(),$message);
    if ($db->inTransaction()) $write($db);else cms_transaction($db,$write);
}
// A membership transition or deletion revokes local completion rights, not
// an external request that may already have reached its provider. Never retry
// the cancelled item automatically. Update only live pending rows.
function cms_chat_store_cancel_pending_inside(PDO $db,bool $guest,string $chat): void {
    cms_chat_write_required($db);cms_chat_id($chat);$now=time();
    $q=$guest?cms_query($db,"UPDATE mod_ai_chat__guest_messages SET status='error' WHERE chat_id=? AND status='pending' RETURNING id AS message_id,0 AS actor_id",[$chat]):
        cms_query($db,"UPDATE mod_ai_chat__jobs SET status='error',finished_at=? WHERE chat_id=? AND status='pending' RETURNING message_id,actor_id",[$now,$chat]);
    $rows=$q->fetchAll();$q->closeCursor();
    foreach($rows as $row) cms_chat_store_receipt($db,$guest,$chat,(int)$row['actor_id'],(int)$row['message_id'],'cancelled',$now);
}
function cms_chat_store_require_pending(PDO $db,bool $guest,string $chat,int $actor,int $message): void {
    cms_chat_id($chat);
    $pending=$guest?cms_query($db,"SELECT 1 FROM mod_ai_chat__guest_messages WHERE chat_id=? AND id=? AND kind='guest' AND status='pending'",[$chat,$message])->fetchColumn():
        cms_query($db,"SELECT 1 FROM mod_ai_chat__jobs WHERE chat_id=? AND message_id=? AND actor_id=? AND status='pending'",[$chat,$message,$actor])->fetchColumn();
    if ($pending===false) throw new DomainException('AI request no longer pending.');
}
function cms_chat_store_append_inside(PDO $db,bool $guest,string $chat,int|string $sender,string $mode,int $after,
    string $body,string $locale,string $nonce,?int $reply,?array $job): array {
    cms_chat_write_required($db);cms_chat_id($chat);
    if ($guest?(!in_array($sender,['guest','duty'],true)||($sender==='duty'&&$mode!=='duty')):(!is_int($sender)||$sender<1))
        throw new DomainException('Sender unavailable.');
    [$body,$locale,$nonce]=cms_chat_request_input($body,$locale,$nonce);
    if ($guest&&$mode==='ai'&&strlen($body)>65536) throw new InvalidArgumentException('Message exceeds AI context budget.');
    if ($reply!==null&&!cms_chat_store_contains($db,$guest,$chat,$reply,$after)) throw new DomainException('Quoted message unavailable.');
    $now=time();cms_chat_store_expire_inside($db,$guest,$chat,$guest?0:$sender,$now);
    $table=cms_chat_store_table($guest);
    $old=$guest?cms_query($db,"SELECT * FROM $table WHERE chat_id=? AND kind=? AND request_key=?",[$chat,$sender,$nonce])->fetch():
        cms_query($db,"SELECT x.*,j.status AS job_status FROM $table x LEFT JOIN mod_ai_chat__jobs j ON j.message_id=x.id WHERE x.chat_id=? AND x.sender_id=? AND x.request_key=?",[$chat,$sender,$nonce])->fetch();
    if ($old) {
        if ($old['body']!==$body||$old['locale']!==$locale||$old['reply_to']!==$reply||(!$guest&&($old['job_status']!==null)!==($job!==null)))
            throw new DomainException('Request identity was already used.');
        return $guest?$old+['new'=>false]:['id'=>(int)$old['id'],'new'=>false,'status'=>$old['job_status']??'complete'];
    }
    if (!$guest&&(($mode==='ai'&&$job===null)||($job!==null&&!in_array($mode,['ai','mixed'],true)))) throw new DomainException('AI action unavailable.');
    $status=$job===null?'complete':'pending';
    if ($job!==null) {
        $busy=$guest?cms_query($db,"SELECT 1 FROM $table WHERE chat_id=? AND status='pending'",[$chat])->fetchColumn():
            cms_query($db,"SELECT 1 FROM mod_ai_chat__jobs WHERE chat_id=? AND actor_id=? AND status='pending' LIMIT 1",[$chat,$sender])->fetchColumn();
        if ($busy!==false) return $guest?['new'=>false,'status'=>'pending']:['id'=>0,'new'=>false,'status'=>'pending'];
    }
    if ($guest) cms_query($db,"INSERT INTO $table(chat_id,kind,body,locale,request_key,reply_to,status,created_at) VALUES(?,?,?,?,?,?,?,?)",[$chat,$sender,$body,$locale,$nonce,$reply,$status,$now]);
    else cms_query($db,"INSERT INTO $table(chat_id,sender_id,kind,body,locale,reply_to,request_key,created_at) VALUES(?,?,'user',?,?,?,?,?)",[$chat,$sender,$body,$locale,$reply,$nonce,$now]);
    $id=(int)$db->lastInsertId();
    if (!$guest&&$job!==null) cms_query($db,"INSERT INTO mod_ai_chat__jobs(message_id,chat_id,actor_id,status,prompt_revision,permission_stamp,created_at) VALUES(?,?,?,'pending',?,?,?)",[$id,$chat,$sender,$job['prompt_revision'],$job['stamp'],$now]);
    if ($job!==null) cms_chat_store_receipt($db,$guest,$chat,$guest?0:$sender,$id,'started',$now);
    $out=['id'=>$id,'new'=>true,'status'=>$status];
    return $guest?$out+['body'=>$body,'locale'=>$locale]:$out;
}
function cms_chat_store_finish_inside(PDO $db,bool $guest,string $chat,int $actor,int $message,string $answer,string $locale): void {
    cms_chat_write_required($db);$answer=cms_plain_text($answer,65536);$locale=cms_language($locale);$now=time();
    if ($guest) {
        if (cms_query($db,"UPDATE mod_ai_chat__guest_messages SET status='complete' WHERE chat_id=? AND id=? AND kind='guest' AND status='pending'",[$chat,$message])->rowCount()!==1)
            throw new DomainException('AI request changed.');
    } elseif (!cms_query($db,"SELECT 1 FROM mod_ai_chat__jobs WHERE message_id=? AND chat_id=? AND actor_id=? AND status='pending'",[$message,$chat,$actor])->fetchColumn())
        throw new DomainException('AI request unavailable.');
    $table=cms_chat_store_table($guest);$fields=$guest?',status':'';$values=$guest?",'complete'":'';
    cms_query($db,"INSERT INTO $table(chat_id,kind,body,locale,reply_to,created_at$fields) VALUES(?,'assistant',?,?,?,?$values)",[$chat,$answer,$locale,$message,$now]);
    if (!$guest) {
        $id=(int)$db->lastInsertId();
        if (cms_query($db,"UPDATE mod_ai_chat__jobs SET status='complete',reply_id=?,finished_at=? WHERE message_id=? AND chat_id=? AND actor_id=? AND status='pending'",[$id,$now,$message,$chat,$actor])->rowCount()!==1)
            throw new DomainException('AI request changed.');
    }
    cms_chat_store_receipt($db,$guest,$chat,$actor,$message,'completed',$now);
}
function cms_chat_store_read_inside(PDO $db,bool $guest,string $chat,int $actor,int $through,int $after=0): void {
    cms_chat_write_required($db);
    if (!cms_chat_store_contains($db,$guest,$chat,$through,$after)) throw new DomainException('Message unavailable.');
    if ($guest) cms_query($db,'UPDATE mod_ai_chat__guest_threads SET read_through=max(read_through,?) WHERE chat_id=?',[$through,$chat]);
    else cms_chat_membership_store()->advanceReadInside($db,$chat,$actor,$through);
}
