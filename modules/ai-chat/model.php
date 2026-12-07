<?php
require_once dirname(__DIR__,2).'/system/core/block-actions.php';
require_once dirname(__DIR__,2).'/system/core/block-actor.php';
require_once __DIR__.'/format.php';
require_once __DIR__.'/history.php';
require_once __DIR__.'/message-store.php';
require_once dirname(__DIR__,2).'/system/core/membership.php';
function cms_chat_membership_store(): CmsMembershipStore {return CmsMembershipStore::coreChat();}
// Every actual change to the active participant set revokes pending AI work
// atomically, including a leave/rejoin that might recreate the same stamp.
function cms_chat_change_member_inside(PDO $db,string $chat,int $account,string $action,?int $inviter=null,int $cursor=0,string $role='member'): bool {
    return cms_chat_membership_store()->changeInside($db,$chat,$account,$action,$inviter,$cursor,$role,
        afterChange:static function(PDO $db,string $group,int $id,?string $from,?string $to): void {
            if ($from==='active'||$to==='active') cms_chat_store_cancel_pending_inside($db,false,$group);
        });
}
function cms_chat_db(): PDO {return cms_module_db('ai-chat');}
function cms_chat_eligible(PDO $db,int $actor): bool {return cms_access_allowed($db,$actor,'module.ai-chat.interact');}
function cms_chat_require_actor(PDO $db,int $actor): void {
    if (!cms_chat_eligible($db,$actor)) throw new DomainException('Conversation unavailable.');
}
function cms_chat_peer(PDO $db,$login,int $actor,bool $eligible=true): int {
    $login=cms_account_login($login);
    $id=cms_account_id_by_login($db,$login);
    if ($id===null||$id===$actor||($eligible&&!cms_chat_eligible($db,$id)))
        throw new DomainException('Participant unavailable.');
    return (int)$id;
}
function cms_chat_blocked(PDO $db,int $a,int $b): bool {
    return cms_query($db,'SELECT 1 FROM mod_ai_chat__blocks WHERE (account_id=? AND blocked_id=?) OR (account_id=? AND blocked_id=?)',[$a,$b,$b,$a])->fetchColumn()!==false;
}
function cms_chat_member(PDO $db,string $chat,int $actor,bool $active=true): ?array {
    cms_chat_id($chat);
    [$scope,$args]=cms_access_resource_scope('module.ai-chat.interact',$actor);
    $row=cms_query($db,"$scope SELECT c.chat_id,c.kind,c.title,m.private_account,c.pair_key,c.created_at,m.role,m.state,m.visible_after,m.read_through,m.invited_by
        FROM eligible e JOIN core_chat_members m ON m.account_id=e.account_id JOIN mod_ai_chat__conversations c USING(chat_id)
        WHERE c.chat_id=? AND c.domain='member' AND m.state IN ('active','invited') AND (c.kind<>'ai' OR m.private_account=m.account_id)",[...$args,$chat])->fetch();
    return !$row||($active&&$row['state']!=='active')?null:$row;
}
function cms_chat_require_member(PDO $db,string $chat,int $actor,bool $active=true): array {
    return cms_chat_member($db,$chat,$actor,$active)??throw new DomainException('Conversation unavailable.');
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
            $mine=cms_query($db,'SELECT state FROM core_chat_members WHERE chat_id=? AND account_id=?',[$existing,$actor])->fetchColumn();
            if ($mine==='invited') return $existing;
            if ($mine!=='active') {
                $tail=cms_chat_tail($db,$existing);
                cms_chat_change_member_inside($db,$existing,$actor,'rejoin',cursor:$tail);
            }
            cms_chat_require_member($db,$existing,$actor);
            $tail=cms_chat_tail($db,$existing);
            cms_chat_membership_store()->changeInside($db,$existing,$other,'reinvite',$actor,$tail);
            return $existing;
        }
    }
    if ($kind==='ai') $private=$actor;
    $name=cms_plain_text($title,4096,in_array($kind,['ai','direct'],true));
    if ($kind==='direct') $name='';
    $chat=bin2hex(random_bytes(16));
    cms_group_chat_create_inside($db,$chat,$private);
    cms_query($db,'INSERT INTO mod_ai_chat__conversations(chat_id,kind,title,pair_key,created_at) VALUES(?,?,?,?,?)',
        [$chat,$kind,$name,$pair,time()]);
    cms_chat_membership_store()->changeInside($db,$chat,$actor,'join',role:'owner');
    if ($other!==null) cms_chat_membership_store()->changeInside($db,$chat,$other,'invite',$actor);
    return $chat;
}
function cms_chat_invite(PDO $db,string $chat,int $actor,$login): void {
    cms_chat_write_required($db);
    $m=cms_chat_require_member($db,$chat,$actor);
    if (!in_array($m['kind'],['group','mixed'],true)||$m['role']!=='owner') throw new DomainException('Invitation unavailable.');
    $peer=cms_chat_peer($db,$login,$actor);
    if (cms_chat_blocked($db,$actor,$peer)) throw new DomainException('Participant unavailable.');
    $tail=cms_chat_tail($db,$chat);
    cms_chat_membership_store()->changeInside($db,$chat,$peer,'invite',$actor,$tail);
}
function cms_chat_membership(PDO $db,string $chat,int $actor,string $action): void {
    cms_chat_write_required($db);
    $m=cms_chat_require_member($db,$chat,$actor,false);
    if ($action==='accept'&&$m['state']==='invited') {
        $inviter=(int)$m['invited_by'];
        if (!$inviter||!cms_chat_member($db,$chat,$inviter)||cms_chat_blocked($db,$actor,$inviter))
            throw new DomainException('Invitation unavailable.');
        $tail=cms_chat_tail($db,$chat);
        $owner=cms_chat_membership_store()->activeOwner($db,$chat);
        cms_chat_change_member_inside($db,$chat,$actor,'accept',cursor:$tail,role:$owner===null?'owner':'member');
        return;
    }
    if (($action==='decline'&&$m['state']==='invited')||($action==='leave'&&$m['state']==='active'&&$m['kind']!=='ai')) {
        cms_chat_change_member_inside($db,$chat,$actor,$action);
        if ($m['role']==='owner'&&in_array($m['kind'],['group','mixed'],true)) {
            // An active row is not enough: a revoked or banned account
            // cannot inherit the owner role.
            [$scope,$args]=cms_access_resource_scope('module.ai-chat.interact');
            $candidate=cms_query($db,"$scope SELECT m.account_id FROM core_chat_members m
                JOIN eligible e ON e.account_id=m.account_id WHERE m.chat_id=? AND m.state='active'
                ORDER BY m.account_id LIMIT 1",[...$args,$chat])->fetchColumn();
            if ($candidate!==false) cms_chat_membership_store()->promoteOwnerInside($db,$chat,(int)$candidate);
        }
        return;
    }
    if ($action==='claim'&&$m['state']==='active'&&in_array($m['kind'],['group','mixed'],true)) {
        $store=cms_chat_membership_store();$owner=$store->activeOwner($db,$chat);
        if ($store->promoteOwnerInside($db,$chat,$actor,$owner!==null&&!cms_chat_eligible($db,$owner)?$owner:null))
            cms_chat_store_cancel_pending_inside($db,false,$chat);
        return;
    }
    throw new DomainException('Membership action unavailable.');
}
function cms_chat_remove_member(PDO $db,string $chat,int $actor,$login): void {
    cms_chat_write_required($db);$m=cms_chat_require_member($db,$chat,$actor);
    if (!in_array($m['kind'],['group','mixed'],true)||$m['role']!=='owner') throw new DomainException('Action unavailable.');
    $peer=cms_chat_peer($db,$login,$actor,false);
    cms_chat_change_member_inside($db,$chat,$peer,'remove');
}
function cms_chat_set_block(PDO $db,int $actor,$login,bool $blocked): void {
    cms_chat_write_required($db);cms_chat_require_actor($db,$actor);
    $peer=cms_chat_peer($db,$login,$actor,false);
    if ($blocked) cms_query($db,'INSERT INTO mod_ai_chat__blocks(account_id,blocked_id,created_at) VALUES(?,?,?) ON CONFLICT(account_id,blocked_id) DO NOTHING',[$actor,$peer,time()]);
    else cms_query($db,'DELETE FROM mod_ai_chat__blocks WHERE account_id=? AND blocked_id=?',[$actor,$peer]);
}
function cms_chat_inbox(PDO $db,int $actor,string $mode): array {
    // One authorized snapshot and one indexed message traversal per active
    // conversation. The eligible sentinel distinguishes empty inbox from denial.
    [$scope,$args]=cms_access_resource_scope('module.ai-chat.interact',$actor);
    $rows=cms_query($db,"$scope, inbox AS (
        SELECT c.chat_id,c.kind,c.title,m.state,c.created_at AS sort_created,
        (SELECT a.login FROM core_chat_members p JOIN core_accounts a ON a.id=p.account_id
          WHERE p.chat_id=c.chat_id AND p.account_id<>m.account_id ORDER BY p.account_id LIMIT 1) AS peer,
        count(CASE WHEN x.id>m.read_through AND (x.sender_id IS NULL OR x.sender_id<>m.account_id) THEN 1 END) AS unread,
        coalesce(max(x.id),0) AS latest,coalesce(max(x.created_at),c.created_at) AS activity
        FROM eligible e JOIN core_chat_members m ON m.account_id=e.account_id
        JOIN mod_ai_chat__conversations c USING(chat_id)
        LEFT JOIN mod_ai_chat__messages x ON m.state='active' AND x.chat_id=c.chat_id AND x.id>m.visible_after
        WHERE c.domain='member' AND m.state IN ('active','invited') AND (c.kind<>'ai' OR m.private_account=m.account_id)
        GROUP BY c.chat_id,m.account_id)
        SELECT i.chat_id,i.kind,i.title,i.state,i.peer,i.unread,i.latest,i.activity
        FROM eligible e LEFT JOIN inbox i ON 1 ORDER BY i.latest DESC,i.sort_created DESC,i.chat_id",$args)->fetchAll();
    if (!$rows) throw new DomainException('Conversation unavailable.');
    return array_values(array_filter($rows,static fn($r)=>$r['chat_id']!==null&&cms_chat_mode_allowed($mode,$r['kind'])));
}
function cms_chat_people(PDO $db,string $chat,int $actor): array {
    // Authorization and the participant projection must observe one snapshot.
    $read=static function(PDO $db) use($chat,$actor): array {
        cms_chat_require_member($db,$chat,$actor);
        return cms_query($db,"SELECT a.login,m.role,m.state FROM core_chat_members m JOIN core_accounts a ON a.id=m.account_id
            WHERE chat_id=? AND state IN ('active','invited') ORDER BY m.role,a.login",[$chat])->fetchAll();
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
function cms_chat_history(PDO $db,string $chat,int $actor,int $page,int $size): array {
    $read=static function(PDO $db) use($chat,$actor,$page,$size): array {
        $m=cms_chat_require_member($db,$chat,$actor);$after=(int)$m['visible_after'];
        return cms_chat_history_page($db,'SELECT count(*) FROM mod_ai_chat__messages WHERE chat_id=? AND id>?',
            "SELECT x.id,x.kind,x.body,x.blocks_json,x.locale,x.sender_id,a.login AS author,x.reply_to,x.created_at,
            quote.body AS quote_body,quote.kind AS quote_kind,qa.login AS quote_author,
            j.status AS job_status,j.created_at AS job_created
            FROM mod_ai_chat__messages x LEFT JOIN core_accounts a ON a.id=x.sender_id
            LEFT JOIN mod_ai_chat__messages quote ON quote.chat_id=x.chat_id AND quote.id=x.reply_to AND quote.id>?
            LEFT JOIN core_accounts qa ON qa.id=quote.sender_id LEFT JOIN mod_ai_chat__jobs j ON j.message_id=x.id
            WHERE x.chat_id=? AND x.id>? ORDER BY x.id DESC LIMIT ? OFFSET ?",
            [$chat,$after],$page,$size,'job_created',[$after,$chat,$after],$m['kind']==='ai'&&(int)$m['private_account']===$actor);
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
function cms_chat_can_send(PDO $db,array $m,int $actor): bool {
    if ($m['state']!=='active') return false;
    if ($m['kind']!=='direct') return true;
    [$scope,$args]=cms_access_resource_scope('module.ai-chat.interact');
    return cms_query($db,"$scope SELECT 1 FROM eligible e WHERE e.account_id=(
        SELECT account_id FROM core_chat_members WHERE chat_id=? AND account_id<>? AND state='active' LIMIT 1)
        AND NOT EXISTS(SELECT 1 FROM mod_ai_chat__blocks b WHERE (b.account_id=? AND b.blocked_id=e.account_id)
            OR (b.blocked_id=? AND b.account_id=e.account_id))",[...$args,$m['chat_id'],$actor,$actor,$actor])->fetchColumn()!==false;
}
function cms_chat_message(PDO $db,string $chat,int $actor,string $body,string $locale,string $nonce,?int $reply,?array $job=null): array {
    cms_chat_write_required($db);$m=cms_chat_require_member($db,$chat,$actor);
    if (!cms_chat_can_send($db,$m,$actor)) throw new DomainException('Conversation unavailable.');
    return cms_chat_store_append_inside($db,false,$chat,$actor,$m['kind'],(int)$m['visible_after'],$body,$locale,$nonce,$reply,$job);
}
function cms_chat_read(PDO $db,string $chat,int $actor,int $through): void {
    cms_chat_write_required($db);$m=cms_chat_require_member($db,$chat,$actor);
    cms_chat_store_read_inside($db,false,$chat,$actor,$through,(int)$m['visible_after']);
}
function cms_chat_clear(PDO $db,string $chat,int $actor): void {
    cms_chat_write_required($db);$m=cms_chat_require_member($db,$chat,$actor);
    if ($m['kind']!=='ai'||(int)$m['private_account']!==$actor) throw new DomainException('Only a private AI chat can be deleted.');
    cms_chat_store_cancel_pending_inside($db,false,$chat);
    cms_group_chat_remove_inside($db,$chat,$actor);
}
function cms_chat_ai_history(PDO $db,string $chat,int $actor,int $before,int $turns): iterable {
    $m=cms_chat_require_member($db,$chat,$actor);
    if ($m['kind']!=='ai'||(int)$m['private_account']!==$actor) return;
    yield from cms_query($db,"SELECT x.kind,x.body FROM mod_ai_chat__messages x LEFT JOIN mod_ai_chat__jobs j ON j.message_id=x.id
        WHERE x.chat_id=? AND x.id<? AND x.id>? AND (x.kind='assistant' OR (x.sender_id=? AND j.status='complete'))
        ORDER BY x.id DESC LIMIT ?",[$chat,$before,(int)$m['visible_after'],$actor,$turns*2]);
}
function cms_chat_finish(PDO $db,string $chat,int $actor,int $message,string $answer,string $locale,array $blocks=[]): void {
    cms_chat_write_required($db);$m=cms_chat_require_member($db,$chat,$actor);
    if (!in_array($m['kind'],['ai','mixed'],true)||$message<=(int)$m['visible_after']) throw new DomainException('Conversation unavailable.');
    cms_chat_store_finish_inside($db,false,$chat,$actor,$message,$answer,$locale,$blocks);
}

function cms_chat_member_stamp(PDO $db,string $chat): string {
    $ctx=hash_init('sha256');
    [$scope,$args]=cms_access_resource_scope('module.ai-chat.interact');
    foreach(cms_query($db,"$scope SELECT m.account_id,m.role,m.visible_after,m.revision,e.account_id IS NOT NULL AS eligible
        FROM core_chat_members m LEFT JOIN eligible e ON e.account_id=m.account_id
        WHERE m.chat_id=? AND m.state='active' ORDER BY m.account_id",[...$args,$chat]) as $row)
        hash_update($ctx,json_encode($row,JSON_THROW_ON_ERROR)."\n");
    return hash_final($ctx);
}
