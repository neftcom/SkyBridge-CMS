<?php
// Exercise the real chat store and external journal with the current module
// schema. Minimal identity tables are fixtures; no model/network is called.
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);define('DR',$root);
require_once $root.'/system/core/db.php';
require_once $root.'/system/core/locale.php';
require_once $root.'/modules/ai-chat/format.php';
require_once $root.'/modules/ai-chat/message-store.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else $db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec('PRAGMA foreign_keys=ON');
$db->exec('CREATE TABLE core_accounts(id INTEGER PRIMARY KEY); CREATE TABLE core_page_blocks(id INTEGER PRIMARY KEY); CREATE TABLE core_group_records(chat_group_id TEXT NOT NULL,chat_private INTEGER NOT NULL,PRIMARY KEY(chat_group_id,chat_private)) WITHOUT ROWID;');
$sql=file_get_contents($root.'/system/core/schema.sql');
$start=strpos($sql,'CREATE TABLE core_operation_events (');$end=strpos($sql,'CREATE TABLE core_scheduled_operations (');
if ($start===false||$end===false||$end<=$start) throw new LogicException('Journal schema unavailable.');
$db->exec(substr($sql,$start,$end-$start));
$db->exec(file_get_contents($root.'/modules/ai-chat/schema.sql'));
cms_query($db,'INSERT INTO core_accounts(id) VALUES(1),(2)');
cms_query($db,'INSERT INTO core_page_blocks(id) VALUES(1)');
$n=0;function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function denied(callable $fn): void {try {$fn();}catch(DomainException $e){ck(true,'rejected');return;}throw new LogicException('Expected denial.');}
$now=time();$job=['prompt_revision'=>'prompt','stamp'=>'grant'];$seq=0;
$tx=static fn(callable $fn)=>cms_transaction($db,$fn);
$create=static function(bool $guest,int $expires=0) use($db,$now,&$seq): string {
    $chat=str_pad(dechex(++$seq),32,'0',STR_PAD_LEFT);
    if ($guest) cms_query($db,"INSERT INTO mod_ai_chat__conversations(chat_id,domain,kind,title,created_at,block_id,block_revision,origin,mode,expires_at) VALUES(?,'guest','guest','',?,1,1,'https://example.test','ai',?)",[$chat,$now-1000,$expires?:$now+3600]);
    else {
        cms_query($db,'INSERT INTO core_group_records(chat_group_id,chat_private) VALUES(?,0)',[$chat]);
        cms_query($db,"INSERT INTO mod_ai_chat__conversations(chat_id,kind,title,created_at) VALUES(?,'mixed','',?)",[$chat,$now-1000]);
    }
    return $chat;
};
$append=static fn(bool $guest,string $chat,string $key,int $after=0,?array $ctx=null)=>$tx(fn()=>cms_chat_store_append_inside($db,$guest,$chat,$guest?'guest':1,$guest?'ai':'mixed',$after,'question','en',$key,null,$ctx));
$subject=static fn(bool $guest,string $chat,int $id)=>cms_external_receipt_subject($guest?'ai-chat.guest':'ai-chat.member',$chat,$id);
$phase=static fn(bool $guest,string $chat,int $id)=>cms_external_attempt_phase($db,$guest?'ai-chat.guest':'ai-chat.member',$chat,$id);
$events=static fn(bool $guest,string $chat,int $id)=>cms_query($db,'SELECT kind FROM core_operation_events WHERE subject=? ORDER BY event_id',[$subject($guest,$chat,$id)])->fetchAll(PDO::FETCH_COLUMN);
$status=static fn(int $id)=>cms_query($db,'SELECT status FROM mod_ai_chat__jobs WHERE message_id=?',[$id])->fetchColumn();
$claim=static fn(bool $guest,string $chat,int $id)=>$tx(fn()=>cms_core_external_claim_inside($db,$subject($guest,$chat,$id),$guest?null:1,time()));
$finish=static fn(bool $guest,string $chat,int $id)=>$tx(fn()=>cms_chat_store_finish_inside($db,$guest,$chat,$guest?0:1,$id,'answer','en'));
$nonce=str_repeat('a',32);
foreach([false,true] as $guest) {
    $actor=$guest?0:1;
    $chat=$create($guest);$id=$append($guest,$chat,$nonce,0,$job)['id'];
    ck($phase($guest,$chat,$id)==='started'&&$status($id)==='pending','reservation');
    denied(fn()=>$finish($guest,$chat,$id));
    ck($status($id)==='pending'&&$events($guest,$chat,$id)===['external.started'],'unclaimed completion rolled back');
    ck($claim($guest,$chat,$id)&&!$claim($guest,$chat,$id),'exclusive claim');
    $finish($guest,$chat,$id);
    ck($status($id)==='complete'&&$events($guest,$chat,$id)===['external.started','external.claimed','external.completed'],'atomic completion');
    denied(fn()=>$finish($guest,$chat,$id));
    $old=$append($guest,$chat,$nonce,0,$job);ck(!$old['new']&&$old['id']===$id&&$old['status']==='complete','exact replay never dispatches');
    cms_chat_store_fail($db,$guest,$chat,$actor,$id);
    ck($phase($guest,$chat,$id)==='completed','late failure preserves completion');
    // Timeout of an unclaimed reservation is the only safe expiry.
    $chat=$create($guest);$id=$append($guest,$chat,$nonce,0,$job)['id'];
    $tx(fn()=>cms_chat_store_expire_inside($db,$guest,$chat,$actor,time()+181));
    ck($status($id)==='error'&&$events($guest,$chat,$id)===['external.started','external.expired'],'unclaimed expiry');
    ck(!$claim($guest,$chat,$id),'expired cannot claim');
    // A claimed timeout may already have reached the provider.
    $chat=$create($guest);$id=$append($guest,$chat,$nonce,0,$job)['id'];ck($claim($guest,$chat,$id),'claim before timeout');
    $tx(fn()=>cms_chat_store_expire_inside($db,$guest,$chat,$actor,time()+181));
    ck($status($id)==='error'&&$events($guest,$chat,$id)===['external.started','external.claimed','external.abandoned'],'claimed expiry is unconfirmed');
    denied(fn()=>$finish($guest,$chat,$id));
    $old=$append($guest,$chat,$nonce,0,$job);ck(!$old['new']&&$old['id']===$id&&$old['status']==='error','ambiguous request cannot replay');
    // Both cancellation and failure share the phase-aware terminal path.
    foreach(['cancel','fail'] as $intent) foreach([false,true] as $claimed) {
        $chat=$create($guest);$id=$append($guest,$chat,$nonce,0,$job)['id'];
        if ($claimed) ck($claim($guest,$chat,$id),'claimed request');
        if ($intent==='cancel') $tx(fn()=>cms_chat_store_cancel_pending_inside($db,$guest,$chat));
        else cms_chat_store_fail($db,$guest,$chat,$actor,$id);
        $last=$claimed?'abandoned':($intent==='cancel'?'cancelled':'failed');
        $expected=$claimed?['external.started','external.claimed','external.'.$last]:['external.started','external.'.$last];
        ck($status($id)==='error'&&$events($guest,$chat,$id)===$expected,'phase-aware '.$intent);
        cms_chat_store_fail($db,$guest,$chat,$actor,$id);ck($events($guest,$chat,$id)===$expected,'terminal receipt remains unique');
        ck(!$claim($guest,$chat,$id),'terminated cannot claim');
    }
    // Simulate a selected restore without a journal, and a restored pending
    // pointer with an already-terminal journal. Never invent safe expiry.
    $chat=$create($guest);
    $id=$tx(function()use($db,$guest,$chat,$now,$nonce) {
        cms_query($db,'INSERT INTO mod_ai_chat__messages(chat_id,domain,sender_id,kind,body,locale,request_key,created_at) VALUES(?,?,?,?,?,?,?,?)',[$chat,$guest?'guest':'member',$guest?null:1,$guest?'guest':'user','question','en',$nonce,$now-500]);
        $id=(int)$db->lastInsertId();
        cms_query($db,"INSERT INTO mod_ai_chat__jobs(message_id,chat_id,domain,actor_id,message_kind,status,prompt_revision,permission_stamp,created_at) VALUES(?,?,?,?,?,'pending','prompt','grant',?)",[$id,$chat,$guest?'guest':'member',$guest?null:1,$guest?'guest':'user',$now-500]);
        return $id;
    });
    $tx(fn()=>cms_chat_store_expire_inside($db,$guest,$chat,$actor,time()));
    ck($events($guest,$chat,$id)===['external.abandoned']&&$status($id)==='error','missing journal is uncertain');
    $chat=$create($guest);$id=$append($guest,$chat,$nonce,0,$job)['id'];
    $tx(fn()=>cms_chat_store_receipt($db,$guest,$chat,$actor,$id,'cancelled',time()));
    denied(fn()=>$finish($guest,$chat,$id));
    cms_chat_store_fail($db,$guest,$chat,$actor,$id);
    ck($events($guest,$chat,$id)===['external.started','external.cancelled']&&$status($id)==='error','restored pending pointer cannot replace terminal receipt');
    $chat=$create($guest);$id=$append($guest,$chat,$nonce,0,$job)['id'];ck($claim($guest,$chat,$id),'claim for rollback');
    $db->beginTransaction();cms_chat_store_cancel_pending_inside($db,$guest,$chat);$db->rollBack();
    ck($status($id)==='pending'&&$phase($guest,$chat,$id)==='claimed','rollback preserves job and receipt');
    $finish($guest,$chat,$id);
}
// Scheduler recovery and guest lifetime cleanup use the same path.
$member=$create(false);$m=$append(false,$member,$nonce,0,$job)['id'];ck($claim(false,$member,$m),'scheduler claimed member');
$guest=$create(true);$g=$append(true,$guest,$nonce,0,$job)['id'];
ck($tx(fn()=>cms_chat_store_recover_inside($db,time()+181))===2,'scheduler recovers both domains');
ck($phase(false,$member,$m)==='abandoned'&&$phase(true,$guest,$g)==='expired','scheduler phase distinction');
ck($tx(fn()=>cms_chat_store_recover_inside($db,time()+181))===0,'recovery idempotent');
$guest=$create(true,$now+60);$g=$append(true,$guest,$nonce,0,$job)['id'];ck($claim(true,$guest,$g),'guest lifetime claim');
$tx(fn()=>cms_chat_store_prune_guests_inside($db,$now+60));
ck($status($g)===false&&$phase(true,$guest,$g)==='abandoned','guest cleanup preserves unknown receipt');
// A reused request key must not expose an old message after a membership
// visibility cutoff. The authorized adapter passes the current cursor.
$chat=$create(false);$id=$append(false,$chat,$nonce)['id'];
ck(!$append(false,$chat,$nonce)['new'],'human replay in current scope');
denied(fn()=>$append(false,$chat,$nonce,$id));
ck((int)cms_query($db,'SELECT count(*) FROM mod_ai_chat__messages WHERE chat_id=?',[$chat])->fetchColumn()===1,'old nonce creates no duplicate');
ck($db->query('PRAGMA foreign_key_check')->fetch()===false,'schema integrity');
echo "PASS: $n chat job, common journal, replay and recovery checks (identity fixture).\n";
