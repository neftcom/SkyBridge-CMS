<?php
require_once dirname(__DIR__,2).'/system/core/block-actions.php';
require_once dirname(__DIR__,2).'/system/core/block-actor.php';
require_once __DIR__.'/format.php';
function cms_chat_db(): PDO {return cms_module_db('ai-chat');}
function cms_chat_eligible(PDO $db,int $actor): bool {return cms_access_allowed($db,$actor,'module.ai-chat.interact');}
function cms_chat_require_actor(PDO $db,int $actor): void {
    if (!cms_chat_eligible($db,$actor)) throw new DomainException('Conversation unavailable.');
}
function cms_chat_peer(PDO $db,$login,int $actor,bool $eligible=true): int {
    $login=cms_account_login($login);
    $id=cms_query($db,'SELECT id FROM core_accounts WHERE login=?',[$login])->fetchColumn();
    if ($id===false||(int)$id===$actor||($eligible&&!cms_chat_eligible($db,(int)$id)))
        throw new DomainException('Participant unavailable.');
    return (int)$id;
}
function cms_chat_blocked(PDO $db,int $a,int $b): bool {
    return cms_query($db,'SELECT 1 FROM mod_ai_chat__blocks WHERE (account_id=? AND blocked_id=?) OR (account_id=? AND blocked_id=?)',[$a,$b,$b,$a])->fetchColumn()!==false;
}
function cms_chat_member(PDO $db,string $chat,int $actor,bool $active=true): ?array {
    if (!cms_chat_eligible($db,$actor)) return null;
    cms_chat_id($chat);
    $row=cms_query($db,"SELECT c.*,m.role,m.state,m.visible_after,m.read_through,m.invited_by
        FROM mod_ai_chat__conversations c JOIN mod_ai_chat__members m USING(chat_id)
        WHERE c.chat_id=? AND m.account_id=? AND m.state IN ('active','invited') AND (c.kind<>'ai' OR c.private_account=m.account_id)",[$chat,$actor])->fetch();
    return !$row||($active&&$row['state']!=='active')?null:$row;
}
function cms_chat_require_member(PDO $db,string $chat,int $actor,bool $active=true): array {
    return cms_chat_member($db,$chat,$actor,$active)??throw new DomainException('Conversation unavailable.');
}
function cms_chat_write_required(PDO $db): void {
    if (!$db->inTransaction()) throw new LogicException('Chat transaction required.');
}
function cms_chat_tail(PDO $db,string $chat): int {
    return (int)cms_query($db,'SELECT coalesce(max(id),0) FROM mod_ai_chat__messages WHERE chat_id=?',[$chat])->fetchColumn();
}
function cms_chat_open(PDO $db,int $actor,string $kind,$title,$peer=''): string {
    cms_chat_write_required($db);cms_chat_require_actor($db,$actor);cms_chat_kind($kind);
    $pair=null;$private=null;$other=null;
    if ($kind==='direct') {
        $other=cms_chat_peer($db,$peer,$actor);
        if (cms_chat_blocked($db,$actor,$other)) throw new DomainException('Participant unavailable.');
        $pair=cms_chat_pair($actor,$other);
        $existing=cms_query($db,'SELECT chat_id FROM mod_ai_chat__conversations WHERE pair_key=?',[$pair])->fetchColumn();
        if ($existing!==false) {
            $mine=cms_query($db,'SELECT state FROM mod_ai_chat__members WHERE chat_id=? AND account_id=?',[$existing,$actor])->fetchColumn();
            if ($mine==='invited') return $existing;
            if ($mine!=='active') {
                $tail=cms_chat_tail($db,$existing);
                cms_query($db,"UPDATE mod_ai_chat__members SET state='active',role='member',visible_after=?,read_through=? WHERE chat_id=? AND account_id=? AND state='left'",[$tail,$tail,$existing,$actor]);
            }
            cms_chat_require_member($db,$existing,$actor);
            $tail=cms_chat_tail($db,$existing);
            cms_query($db,"UPDATE mod_ai_chat__members SET state='invited',role='member',invited_by=?,visible_after=?,read_through=? WHERE chat_id=? AND account_id=? AND state='left'",[$actor,$tail,$tail,$existing,$other]);
            return $existing;
        }
    }
    if ($kind==='ai') $private=$actor;
    $name=cms_plain_text($title,4096,in_array($kind,['ai','direct'],true));
    if ($kind==='direct') $name='';
    $chat=bin2hex(random_bytes(16));
    cms_query($db,'INSERT INTO mod_ai_chat__conversations(chat_id,kind,title,private_account,pair_key,created_at) VALUES(?,?,?,?,?,?)',
        [$chat,$kind,$name,$private,$pair,time()]);
    cms_query($db,"INSERT INTO mod_ai_chat__members(chat_id,account_id,role,state) VALUES(?,?,'owner','active')",[$chat,$actor]);
    if ($other!==null) cms_query($db,"INSERT INTO mod_ai_chat__members(chat_id,account_id,invited_by,role,state) VALUES(?,?,?,'member','invited')",[$chat,$other,$actor]);
    return $chat;
}
function cms_chat_invite(PDO $db,string $chat,int $actor,$login): void {
    cms_chat_write_required($db);
    $m=cms_chat_require_member($db,$chat,$actor);
    if (!in_array($m['kind'],['group','mixed'],true)||$m['role']!=='owner') throw new DomainException('Invitation unavailable.');
    $peer=cms_chat_peer($db,$login,$actor);
    if (cms_chat_blocked($db,$actor,$peer)) throw new DomainException('Participant unavailable.');
    $tail=cms_chat_tail($db,$chat);
    cms_query($db,"INSERT INTO mod_ai_chat__members(chat_id,account_id,invited_by,role,state,visible_after,read_through)
        VALUES(?,?,?,'member','invited',?,?) ON CONFLICT(chat_id,account_id) DO UPDATE SET
        invited_by=excluded.invited_by,role='member',state='invited',visible_after=excluded.visible_after,read_through=excluded.read_through
        WHERE state IN ('left','invited')",[$chat,$peer,$actor,$tail,$tail]);
}
function cms_chat_membership(PDO $db,string $chat,int $actor,string $action): void {
    cms_chat_write_required($db);
    $m=cms_chat_require_member($db,$chat,$actor,false);
    if ($action==='accept'&&$m['state']==='invited') {
        $inviter=(int)$m['invited_by'];
        if (!$inviter||!cms_chat_member($db,$chat,$inviter)||cms_chat_blocked($db,$actor,$inviter))
            throw new DomainException('Invitation unavailable.');
        $tail=cms_chat_tail($db,$chat);
        $owner=cms_query($db,"SELECT 1 FROM mod_ai_chat__members WHERE chat_id=? AND role='owner' AND state='active'",[$chat])->fetchColumn();
        cms_query($db,"UPDATE mod_ai_chat__members SET state='active',role=?,visible_after=?,read_through=? WHERE chat_id=? AND account_id=? AND state='invited'",
            [$owner===false?'owner':'member',$tail,$tail,$chat,$actor]);
        return;
    }
    if (($action==='decline'&&$m['state']==='invited')||($action==='leave'&&$m['state']==='active'&&$m['kind']!=='ai')) {
        cms_query($db,"UPDATE mod_ai_chat__members SET state='left',role='member' WHERE chat_id=? AND account_id=?",[$chat,$actor]);
        if ($m['role']==='owner'&&in_array($m['kind'],['group','mixed'],true)) {
            $next=cms_query($db,"SELECT account_id FROM mod_ai_chat__members WHERE chat_id=? AND state='active' ORDER BY account_id LIMIT 1",[$chat])->fetchColumn();
            if ($next!==false) cms_query($db,"UPDATE mod_ai_chat__members SET role='owner' WHERE chat_id=? AND account_id=?",[$chat,$next]);
        }
        return;
    }
    if ($action==='claim'&&$m['state']==='active'&&in_array($m['kind'],['group','mixed'],true)) {
        $owner=cms_query($db,"SELECT account_id FROM mod_ai_chat__members WHERE chat_id=? AND role='owner' AND state='active'",[$chat])->fetchColumn();
        if ($owner!==false&&!cms_chat_eligible($db,(int)$owner))
            cms_query($db,"UPDATE mod_ai_chat__members SET role='member' WHERE chat_id=? AND account_id=?",[$chat,(int)$owner]);
        cms_query($db,"UPDATE mod_ai_chat__members SET role='owner' WHERE chat_id=? AND account_id=?
            AND NOT EXISTS(SELECT 1 FROM mod_ai_chat__members WHERE chat_id=? AND state='active' AND role='owner')",[$chat,$actor,$chat]);
        return;
    }
    throw new DomainException('Membership action unavailable.');
}
function cms_chat_remove_member(PDO $db,string $chat,int $actor,$login): void {
    cms_chat_write_required($db);$m=cms_chat_require_member($db,$chat,$actor);
    if (!in_array($m['kind'],['group','mixed'],true)||$m['role']!=='owner') throw new DomainException('Action unavailable.');
    $peer=cms_chat_peer($db,$login,$actor,false);
    cms_query($db,"UPDATE mod_ai_chat__members SET state='left',role='member' WHERE chat_id=? AND account_id=? AND role<>'owner'",[$chat,$peer]);
}
function cms_chat_set_block(PDO $db,int $actor,$login,bool $blocked): void {
    cms_chat_write_required($db);cms_chat_require_actor($db,$actor);
    $peer=cms_chat_peer($db,$login,$actor,false);
    if ($blocked) cms_query($db,'INSERT OR IGNORE INTO mod_ai_chat__blocks VALUES(?,?,?)',[$actor,$peer,time()]);
    else cms_query($db,'DELETE FROM mod_ai_chat__blocks WHERE account_id=? AND blocked_id=?',[$actor,$peer]);
}
function cms_chat_inbox(PDO $db,int $actor,string $mode): array {
    cms_chat_require_actor($db,$actor);
    $rows=cms_query($db,"SELECT c.chat_id,c.kind,c.title,m.state,
        (SELECT a.login FROM mod_ai_chat__members p JOIN core_accounts a ON a.id=p.account_id
          WHERE p.chat_id=c.chat_id AND p.account_id<>m.account_id ORDER BY p.account_id LIMIT 1) AS peer,
        CASE WHEN m.state='active' THEN (SELECT count(*) FROM mod_ai_chat__messages x
          WHERE x.chat_id=c.chat_id AND x.id>m.read_through AND (x.sender_id IS NULL OR x.sender_id<>m.account_id)) ELSE 0 END AS unread,
        CASE WHEN m.state='active' THEN (SELECT coalesce(max(id),0) FROM mod_ai_chat__messages WHERE chat_id=c.chat_id AND id>m.visible_after) ELSE 0 END AS latest,
        CASE WHEN m.state='active' THEN coalesce((SELECT max(created_at) FROM mod_ai_chat__messages WHERE chat_id=c.chat_id AND id>m.visible_after),c.created_at) ELSE c.created_at END AS activity
        FROM mod_ai_chat__members m JOIN mod_ai_chat__conversations c USING(chat_id)
        WHERE m.account_id=? AND m.state IN ('active','invited') AND (c.kind<>'ai' OR c.private_account=m.account_id) ORDER BY latest DESC,c.created_at DESC,c.chat_id",[$actor])->fetchAll();
    return array_values(array_filter($rows,static fn($r)=>cms_chat_mode_allowed($mode,$r['kind'])));
}
function cms_chat_people(PDO $db,string $chat,int $actor): array {
    cms_chat_require_member($db,$chat,$actor);
    return cms_query($db,"SELECT a.login,m.role,m.state FROM mod_ai_chat__members m JOIN core_accounts a ON a.id=m.account_id
        WHERE chat_id=? AND state IN ('active','invited') ORDER BY m.role,a.login",[$chat])->fetchAll();
}
function cms_chat_history(PDO $db,string $chat,int $actor,int $page,int $size): array {
    $m=cms_chat_require_member($db,$chat,$actor);$after=(int)$m['visible_after'];
    if ($size<1) throw new InvalidArgumentException('Invalid page size.');
    $count=(int)cms_query($db,'SELECT count(*) FROM mod_ai_chat__messages WHERE chat_id=? AND id>?',[$chat,$after])->fetchColumn();
    $pages=max(1,(int)ceil($count/$size));$page=min(max(1,$page),$pages);
    $rows=cms_query($db,"SELECT x.id,x.kind,x.body,x.locale,x.sender_id,a.login AS author,x.reply_to,x.created_at,
        quote.body AS quote_body,quote.kind AS quote_kind,qa.login AS quote_author,
        j.status AS job_status,j.created_at AS job_created
        FROM mod_ai_chat__messages x LEFT JOIN core_accounts a ON a.id=x.sender_id
        LEFT JOIN mod_ai_chat__messages quote ON quote.chat_id=x.chat_id AND quote.id=x.reply_to AND quote.id>?
        LEFT JOIN core_accounts qa ON qa.id=quote.sender_id LEFT JOIN mod_ai_chat__jobs j ON j.message_id=x.id
        WHERE x.chat_id=? AND x.id>? ORDER BY x.id DESC LIMIT ? OFFSET ?",[$after,$chat,$after,$size,($page-1)*$size])->fetchAll();
    foreach($rows as &$row) if ($row['job_status']==='pending'&&(int)$row['job_created']<time()-180) $row['job_status']='error';
    unset($row);return ['items'=>array_reverse($rows),'pages'=>$pages,'number'=>$page];
}
function cms_chat_can_send(PDO $db,array $m,int $actor): bool {
    if ($m['state']!=='active') return false;
    if ($m['kind']!=='direct') return true;
    $other=cms_query($db,"SELECT account_id FROM mod_ai_chat__members WHERE chat_id=? AND account_id<>? AND state='active'",[$m['chat_id'],$actor])->fetchColumn();
    return $other!==false&&cms_chat_eligible($db,(int)$other)&&!cms_chat_blocked($db,$actor,(int)$other);
}
function cms_chat_message(PDO $db,string $chat,int $actor,string $body,string $locale,string $nonce,?int $reply,?array $job=null): array {
    cms_chat_write_required($db);$m=cms_chat_require_member($db,$chat,$actor);
    if (!cms_chat_can_send($db,$m,$actor)) throw new DomainException('Conversation unavailable.');
    $body=cms_plain_text($body,PHP_INT_MAX);$locale=cms_language($locale);
    if (!preg_match('/^[a-f0-9]{32}$/D',$nonce)) throw new InvalidArgumentException('Invalid request ID.');
    if ($reply!==null&&cms_query($db,'SELECT 1 FROM mod_ai_chat__messages WHERE chat_id=? AND id=? AND id>?',[$chat,$reply,(int)$m['visible_after']])->fetchColumn()===false)
        throw new DomainException('Quoted message unavailable.');
    $old=cms_query($db,'SELECT x.*,j.status AS job_status FROM mod_ai_chat__messages x LEFT JOIN mod_ai_chat__jobs j ON j.message_id=x.id
        WHERE x.chat_id=? AND x.sender_id=? AND x.request_key=?',[$chat,$actor,$nonce])->fetch();
    if ($old) {
        if ($old['body']!==$body||$old['locale']!==$locale||$old['reply_to']!==$reply||($old['job_status']!==null)!==($job!==null))
            throw new DomainException('Request identity was already used.');
        return ['id'=>(int)$old['id'],'new'=>false,'status'=>$old['job_status']??'complete'];
    }
    if (($m['kind']==='ai'&&$job===null)||($job!==null&&!in_array($m['kind'],['ai','mixed'],true)))
        throw new DomainException('AI action unavailable.');
    if ($job!==null&&cms_query($db,"SELECT 1 FROM mod_ai_chat__jobs WHERE chat_id=? AND actor_id=? AND status='pending' LIMIT 1",[$chat,$actor])->fetchColumn()!==false)
        return ['id'=>0,'new'=>false,'status'=>'pending'];
    cms_query($db,"INSERT INTO mod_ai_chat__messages(chat_id,sender_id,kind,body,locale,reply_to,request_key,created_at)
        VALUES(?,?,'user',?,?,?,?,?)",[$chat,$actor,$body,$locale,$reply,$nonce,time()]);
    $id=(int)$db->lastInsertId();
    if ($job!==null) cms_query($db,"INSERT INTO mod_ai_chat__jobs(message_id,chat_id,actor_id,status,prompt_revision,permission_stamp,created_at)
        VALUES(?,?,?,'pending',?,?,?)",[$id,$chat,$actor,$job['prompt_revision'],$job['stamp'],time()]);
    return ['id'=>$id,'new'=>true,'status'=>$job===null?'complete':'pending'];
}
function cms_chat_read(PDO $db,string $chat,int $actor,int $through): void {
    cms_chat_write_required($db);$m=cms_chat_require_member($db,$chat,$actor);
    if ($through<=(int)$m['visible_after']||cms_query($db,'SELECT 1 FROM mod_ai_chat__messages WHERE chat_id=? AND id=?',[$chat,$through])->fetchColumn()===false)
        throw new DomainException('Message unavailable.');
    cms_query($db,'UPDATE mod_ai_chat__members SET read_through=max(read_through,?) WHERE chat_id=? AND account_id=?',[$through,$chat,$actor]);
}
function cms_chat_clear(PDO $db,string $chat,int $actor): void {
    cms_chat_write_required($db);$m=cms_chat_require_member($db,$chat,$actor);
    if ($m['kind']!=='ai'||(int)$m['private_account']!==$actor) throw new DomainException('Only a private AI chat can be deleted.');
    cms_query($db,'DELETE FROM mod_ai_chat__conversations WHERE chat_id=? AND private_account=?',[$chat,$actor]);
}
function cms_chat_ai_history(PDO $db,string $chat,int $actor,int $before,int $turns): iterable {
    $m=cms_chat_require_member($db,$chat,$actor);
    if ($m['kind']!=='ai'||(int)$m['private_account']!==$actor) return;
    yield from cms_query($db,"SELECT x.kind,x.body FROM mod_ai_chat__messages x LEFT JOIN mod_ai_chat__jobs j ON j.message_id=x.id
        WHERE x.chat_id=? AND x.id<? AND x.id>? AND (x.kind='assistant' OR (x.sender_id=? AND j.status='complete'))
        ORDER BY x.id DESC LIMIT ?",[$chat,$before,(int)$m['visible_after'],$actor,$turns*2]);
}
function cms_chat_finish(PDO $db,string $chat,int $actor,int $message,string $answer,string $locale): void {
    cms_chat_write_required($db);$m=cms_chat_require_member($db,$chat,$actor);
    if (!in_array($m['kind'],['ai','mixed'],true)||$message<=(int)$m['visible_after']) throw new DomainException('Conversation unavailable.');
    $job=cms_query($db,"SELECT 1 FROM mod_ai_chat__jobs WHERE message_id=? AND chat_id=? AND actor_id=? AND status='pending'",[$message,$chat,$actor])->fetchColumn();
    if (!$job) throw new DomainException('AI request unavailable.');
    cms_query($db,"INSERT INTO mod_ai_chat__messages(chat_id,kind,body,locale,reply_to,created_at) VALUES(?,'assistant',?,?,?,?)",[$chat,cms_plain_text($answer,65536),$locale,$message,time()]);
    $reply=(int)$db->lastInsertId();
    if (cms_query($db,"UPDATE mod_ai_chat__jobs SET status='complete',reply_id=?,finished_at=? WHERE message_id=? AND chat_id=? AND status='pending'",[$reply,time(),$message,$chat])->rowCount()!==1)
        throw new DomainException('AI request changed.');
}

function cms_chat_member_stamp(PDO $db,string $chat): string {
    $ctx=hash_init('sha256');
    foreach(cms_query($db,"SELECT account_id,role,visible_after FROM mod_ai_chat__members WHERE chat_id=? AND state='active' ORDER BY account_id",[$chat]) as $row)
        hash_update($ctx,json_encode($row,JSON_THROW_ON_ERROR)."\n");
    return hash_final($ctx);
}
