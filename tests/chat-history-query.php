<?php
require_once __DIR__.'/document-fixture.php';
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);define('DR',$root);
require $root.'/modules/ai-chat/guest.php';
if (($argv[1]??'')==='--bridge') {
    require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();
} else {
    $db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');foreach(cms_core_base_sql() as $sql) $db->exec($sql);
    $db->exec(file_get_contents($root.'/modules/ai-chat/schema.sql'));
}
$n=0;function ch_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Chat history check '.($n+1));++$n;}
function ch_reject(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException $e){ch_check(true);return;}throw new LogicException('Unexpected history access or page.');}
$now=time();$a=str_repeat('a',32);$b=str_repeat('b',32);$g=str_repeat('c',32);$h=str_repeat('d',32);$p=str_repeat('e',32);
cms_access_initialize($db);
cms_query($db,"INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('site','','member','module.ai-chat.interact')");
foreach(range(1,3) as $id) {
    cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$id,'u'.$id,'u'.$id.'@example.test','fixture']);
    cms_query($db,"INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES('site',?,'members')",[$id]);
}
foreach([$a,$b] as $chat) {
    cms_query($db,"INSERT INTO core_group_records(kind,group_id,title) VALUES('chat',?,'')",[$chat]);
    cms_query($db,"INSERT INTO mod_ai_chat__conversations(chat_id,kind,title,created_at) VALUES(?,'mixed','Fixture',1)",[$chat]);
}
cms_query($db,"INSERT INTO core_group_memberships(kind,group_id,account_id,role,state,visible_after,read_through) VALUES('chat',?,1,'owner','active',0,0),('chat',?,2,'member','active',1,1),('chat',?,3,'owner','active',0,0)",[$a,$a,$b]);
foreach([[1,$a,1,'hidden',null],[2,$a,1,'visible',1],[3,$a,2,'recent',2],[4,$a,1,'latest',null],[5,$b,3,'other',null]] as [$id,$chat,$sender,$body,$quote])
    cms_query($db,"INSERT INTO mod_ai_chat__messages(id,chat_id,sender_id,kind,body,locale,reply_to,created_at) VALUES(?,?,?,'user',?,'en',?,?)",[$id,$chat,$sender,$body,$quote,$now]);
foreach([[3,2,$now-400],[4,1,$now]] as [$id,$actor,$created]) cms_query($db,"INSERT INTO mod_ai_chat__jobs(message_id,chat_id,actor_id,status,prompt_revision,permission_stamp,created_at) VALUES(?,?,?,'pending','p','s',?)",[$id,$a,$actor,$created]);
$r=cms_chat_history($db,$a,2,1,2);
ch_check(array_keys($r)===['items','pages','number']&&$r['pages']===2&&$r['number']===1);
ch_check(array_column($r['items'],'id')===[3,4]);
ch_check($r['items'][0]['job_status']==='error'&&$r['items'][1]['job_status']==='pending');
ch_check($r['items'][0]['quote_body']==='visible'&&$r['items'][0]['quote_author']==='u1');
$r=cms_chat_history($db,$a,2,PHP_INT_MAX,2);
ch_check($r['number']===2&&array_column($r['items'],'id')===[2]);
ch_check($r['items'][0]['quote_body']===null&&$r['items'][0]['quote_author']===null);
ch_check(cms_chat_history($db,$a,2,-1,PHP_INT_MAX)['number']===1);
ch_reject(fn()=>cms_chat_history($db,$a,3,1,2));
ch_reject(fn()=>cms_chat_history($db,$a,2,1,0));ch_check(!$db->inTransaction());
cms_transaction($db,function(PDO $db) use($a) {
    cms_query($db,"UPDATE core_group_memberships SET state='left' WHERE kind='chat' AND group_id=? AND account_id=2",[$a]);
    ch_reject(fn()=>cms_chat_history($db,$a,2,1,2));ch_check($db->inTransaction());
});
ch_check(cms_query($db,'SELECT status FROM mod_ai_chat__jobs WHERE message_id=3')->fetchColumn()==='pending');
cms_fixture_document_insert($db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,'fixture','Fixture','Fixture',0,1,1,1,1,'{}')",[$p]);
cms_query($db,"INSERT INTO core_page_blocks(id,page_uid,module_id,position) VALUES(1,?,'ai-chat',1)",[$p]);
foreach([$g,$h] as $chat) cms_query($db,"INSERT INTO mod_ai_chat__conversations(chat_id,domain,kind,block_id,block_revision,origin,mode,title,created_at,expires_at) VALUES(?,'guest','guest',1,1,'https://example.test','ai','Fixture',1,?)",[$chat,$now+400]);
foreach([[6,$g,'guest','first',null,$now-400],[7,$g,'assistant','reply',6,$now],[8,$g,'guest','old pending',null,$now-400],[9,$h,'guest','other',null,$now]] as [$id,$chat,$kind,$body,$quote,$created])
    cms_query($db,"INSERT INTO mod_ai_chat__messages(id,chat_id,domain,kind,body,locale,request_key,reply_to,created_at) VALUES(?,?,'guest',?,?,'en',?,?,?)",[$id,$chat,$kind,$body,$kind==='assistant'?null:str_pad((string)$id,32,'0',STR_PAD_LEFT),$quote,$created]);
foreach([[6,$g,'complete',7,$now-400],[8,$g,'pending',null,$now-400],[9,$h,'pending',null,$now]] as [$id,$chat,$status,$reply,$created])
    cms_query($db,"INSERT INTO mod_ai_chat__jobs(message_id,chat_id,domain,message_kind,status,prompt_revision,permission_stamp,reply_id,created_at) VALUES(?,?,'guest','guest',?,'p','s',?,?)",[$id,$chat,$status,$reply,$created]);
$r=cms_chat_guest_history($db,$g,1,2);
ch_check($r['pages']===2&&$r['number']===1&&array_column($r['items'],'id')===[7,8]);
ch_check($r['items'][0]['quote_body']==='first'&&$r['items'][0]['author']===null&&$r['items'][1]['job_status']==='error');
ch_check(cms_chat_guest_history($db,$g,PHP_INT_MAX,2)['items'][0]['id']===6);
ch_check(cms_chat_guest_history($db,$h,1,2)['items'][0]['job_status']==='pending');
ch_check(cms_chat_guest_history($db,str_repeat('f',32),100,1)===['items'=>[],'pages'=>1,'number'=>1]);
ch_check(cms_chat_guest_history($db,$a,1,20)['items']===[]);
ch_check(cms_chat_member($db,$g,1)===null);
ch_reject(fn()=>cms_chat_guest_history($db,$g,1,0));ch_check(!$db->inTransaction());
ch_check(cms_query($db,'SELECT status FROM mod_ai_chat__jobs WHERE message_id=8')->fetchColumn()==='pending');
// Live resource grants, including individual override and revocation.
ch_check(cms_chat_member($db,$a,1)!==null);
cms_query($db,'INSERT INTO core_account_individual(account_id) VALUES(?)',[1]);
ch_check(cms_chat_member($db,$a,1)===null);
cms_query($db,'DELETE FROM core_account_individual WHERE account_id=?',[1]);
ch_check(cms_chat_member($db,$a,1)!==null);
// Both adapters expire exactly once, with a private receipt in the same transaction.
$public=cms_core_event_generation($db,'public.catalog.changed');
$memberSubject=cms_external_receipt_subject('ai-chat.member',$a,3);
$guestSubject=cms_external_receipt_subject('ai-chat.guest',$g,8);
ch_check($memberSubject!==$guestSubject);
cms_transaction($db,static function(PDO $db) use($a,$g,$now) {
    cms_chat_store_expire_inside($db,false,$a,2,$now);
    cms_chat_store_expire_inside($db,true,$g,0,$now);
});
cms_chat_store_fail($db,false,$a,2,3);
cms_chat_store_fail($db,true,$g,0,8);
foreach([$memberSubject,$guestSubject] as $subject) {
    $events=cms_query($db,'SELECT kind,revision,detail_json FROM core_operation_events WHERE subject=?',[$subject])->fetchAll();
    ch_check(count($events)===1&&$events[0]['kind']==='external.expired'&&(int)$events[0]['revision']===2&&$events[0]['detail_json']==='{}');
}
ch_check(cms_core_event_generation($db,'public.catalog.changed')===$public);
// Rollback must undo the terminal state and its receipt.
$db->beginTransaction();
cms_chat_store_fail($db,false,$a,1,4);
$db->rollBack();
ch_check(cms_query($db,'SELECT status FROM mod_ai_chat__jobs WHERE message_id=4')->fetchColumn()==='pending');
ch_check(cms_query($db,'SELECT count(*) FROM core_operation_events WHERE subject=?',[cms_external_receipt_subject('ai-chat.member',$a,4)])->fetchColumn()==0);
ch_check($db->query('PRAGMA foreign_key_check')->fetch()===false);
echo "PASS: $n common chat history, snapshot, scope and status checks.\n";
