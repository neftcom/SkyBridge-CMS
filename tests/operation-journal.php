<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/db.php';
require_once dirname(__DIR__).'/system/core/operation-events.php';
$bridge=($argv[1]??'')==='--bridge';
if ($bridge) {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql) $db->exec($sql);}
$n=0;
function oj_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function oj_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException|PDOException $e){oj_check(true,'rejected');return;}throw new RuntimeException('Unexpected event accepted.');}
function oj_count(PDO $db,string $sql,array $args=[]): int {return (int)cms_query($db,$sql,$args)->fetchColumn();}
foreach([1,2,3] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'user'.$i,'u'.$i.'@example.invalid','fixture']);
$subject=str_repeat('a',32);$now=time();
// Identical opaque IDs in independent domains must not collide.
cms_transaction($db,static function(PDO $db) use($subject): void {
    cms_query($db,"INSERT INTO core_group_records(kind,group_id,title,owner_account_id,created_at) VALUES('project',?,'Group',1,1)",[$subject]);
    cms_query($db,"INSERT INTO core_group_memberships(kind,group_id,account_id,state,joined_at) VALUES('project',?,1,'active',1)",[$subject]);
    cms_query($db,'INSERT INTO core_workspaces(workspace_id,owner_account_id,created_at) VALUES(?,1,1)',[$subject]);
});
$emit=static fn(string $kind,?int $actor,string $id,int $revision,array $detail=[])=>cms_transaction($db,static fn(PDO $db)=>cms_core_event_append($db,$kind,$actor,$id,$revision,$now,$detail));
$public=static fn()=>cms_transaction($db,static fn(PDO $db)=>cms_core_public_catalog_changed($db));
$public();$emit('project.create',2,$subject,1,['visibility'=>'private']);$emit('file.workspace.create',2,$subject,1);$public();
oj_check(cms_core_event_generation($db,'public.catalog.changed')===2,'private events do not increment the public counter');
oj_check(oj_count($db,'SELECT count(*) FROM core_operation_events WHERE subject=?',[$subject])===2,'same id and revision in two domains');
oj_check(cms_query($db,"SELECT detail_json FROM core_operation_events WHERE kind='project.create'")->fetchColumn()==='{"visibility":"private"}','typed project receipt');
oj_reject(fn()=>$emit('project.metadata',2,$subject,1,['visibility'=>'public']));
oj_reject(fn()=>$emit('file.node.delete',2,$subject,1,['node_id'=>$subject]));
oj_reject(fn()=>$emit('project.metadata',2,$subject,2,['visibility'=>'public']));
oj_reject(fn()=>$emit('project.create',2,str_repeat('b',32),1,['visibility'=>'private']));
oj_reject(fn()=>$emit('project.create',null,$subject,1));
oj_reject(fn()=>$emit('project.unknown',2,$subject,1));
oj_reject(fn()=>$emit('file.workspace.create',2,$subject,1,['content'=>'secret']));
oj_reject(fn()=>$emit('project.role.save',2,$subject,1,['role_id'=>'reviewer','before'=>[['secret'=>'not permitted']],'after'=>[]]));
oj_reject(fn()=>$emit('project.metadata',2,$subject,1,['visibility'=>'private diagnostic']));
oj_reject(fn()=>$emit('project.metadata',2,$subject,1,[]));
oj_reject(fn()=>$emit('scheduler.completed',2,$subject,1,['raw'=>'secret']));
oj_reject(fn()=>$emit('scheduler.completed',99,$subject,1));
oj_reject(fn()=>cms_core_event_append($db,'project.create',2,$subject,1,$now));
oj_reject(fn()=>$emit('public.catalog.changed',null,'catalog',7));
oj_reject(fn()=>cms_core_event_generation($db,'project.create'));
oj_reject(fn()=>cms_core_event_generation($db,'file.workspace.create'));
oj_reject(fn()=>cms_query($db,"UPDATE core_operation_events SET detail_json='{}' WHERE kind='project.create'"));
oj_reject(fn()=>cms_query($db,"DELETE FROM core_operation_events WHERE kind='project.create'"));
oj_reject(fn()=>cms_query($db,"INSERT OR REPLACE INTO core_operation_events(kind,actor_id,subject,revision,occurred_at) VALUES('project.metadata',2,?,1,1)",[$subject]));
oj_reject(fn()=>cms_query($db,"INSERT OR REPLACE INTO core_operation_events(event_id,kind,actor_id,subject,revision,occurred_at) VALUES(1,'scheduler.completed',2,?,1,1)",[$subject]));
oj_reject(fn()=>cms_query($db,'DELETE FROM core_group_records WHERE kind=\'project\' AND group_id=?',[$subject]));
oj_reject(fn()=>cms_query($db,'DELETE FROM core_workspaces WHERE workspace_id=?',[$subject]));
try {cms_transaction($db,static function(PDO $db) use($subject,$now) {
    cms_query($db,'UPDATE core_group_records SET revision=2 WHERE kind=\'project\' AND group_id=?',[$subject]);
    cms_core_event_append($db,'project.metadata',2,$subject,2,$now,['visibility'=>'public']);
    throw new DomainException('rollback fixture');
});throw new RuntimeException('Expected rollback.');}catch(DomainException $e){oj_check($e->getMessage()==='rollback fixture','rollback executed');}
oj_check(oj_count($db,'SELECT revision FROM core_project_groups WHERE group_id=?',[$subject])===1&&oj_count($db,"SELECT count(*) FROM core_operation_events WHERE kind='project.metadata'")===0,'state and event rollback together');
// Both domains use the same aggregate revision primitive. Verify ordering,
// stale requests, callback failure and receipt failure are all transactional.
$after=0;
$commit=static fn(string $domain,int $revision,string $action,array $detail=[],?callable $afterCas=null)=>cms_transaction($db,
    static fn(PDO $db)=>cms_core_resource_revision_inside($db,$domain,$subject,2,$revision,$action,$detail,$afterCas));
oj_check($commit('project',1,'metadata',['visibility'=>'public'],static function(PDO $db) use(&$after,$subject): void {
    oj_check(oj_count($db,'SELECT revision FROM core_project_groups WHERE group_id=?',[$subject])===2,'cleanup runs after CAS');
    oj_check(oj_count($db,"SELECT count(*) FROM core_operation_events WHERE kind='project.metadata'")===0,'cleanup precedes event');++$after;
})===['group_id'=>$subject,'revision'=>2]&&$after===1,'shared project revision result');
oj_reject(fn()=>$commit('project',1,'metadata',['visibility'=>'private']));
oj_reject(fn()=>$commit('file',1,'node.delete',['node_id'=>$subject],static function(PDO $db): void {throw new DomainException('cleanup failure');}));
oj_check(oj_count($db,'SELECT revision FROM core_workspaces WHERE workspace_id=?',[$subject])===1,'cleanup failure rolls back CAS');
oj_reject(fn()=>$commit('file',1,'node.delete',['node_id'=>'bad id']));
oj_check(oj_count($db,'SELECT revision FROM core_workspaces WHERE workspace_id=?',[$subject])===1,'receipt failure rolls back CAS');
oj_check($commit('file',1,'node.delete',['node_id'=>$subject])===['workspace_id'=>$subject,'revision'=>2],'shared file revision result');
cms_query($db,'DELETE FROM core_accounts WHERE id=2');
oj_check(oj_count($db,'SELECT count(*) FROM core_operation_events WHERE actor_id=2')===4,'historical actor survives account removal');
oj_check(oj_count($db,'SELECT count(*) FROM core_operation_events')===6,'no rejected receipts');
// The same executor owns the committed external claim and the domain's
// transactional completion. Replaying a claim must not invoke transport.
require_once dirname(__DIR__).'/system/core/external-receipts.php';
$scope=str_repeat('c',32);$calls=0;$guards=0;$failed=0;
$reserve=static fn(int $id)=>cms_transaction($db,static fn(PDO $db)=>cms_external_receipt_inside($db,'ai-chat.member',$scope,$id,1,'started',time()));
$guard=static function() use(&$guards): void {++$guards;};
$prepare=static fn()=>['message'=>'not in journal'];
$transport=static function($input) use($db,&$calls) {
    oj_check(!$db->inTransaction(),'network outside transaction');
    oj_check($input===['message'=>'not in journal'],'prepared input');++$calls;return 'answer';
};
$finish=static function($answer) use($db,$scope): string {
    oj_check($db->inTransaction(),'atomic completion');
    cms_external_receipt_inside($db,'ai-chat.member',$scope,1,1,'completed',time());return $answer;
};
$run=static fn(int $id,callable $send,callable $done,?callable $fail=null)=>cms_external_run_reserved($db,'ai-chat.member',$scope,$id,1,$guard,$prepare,$send,$done,$fail);
$reserve(1);
oj_check($run(1,$transport,$finish)==='answer'&&$calls===1&&$guards===3,'common executor');
oj_reject(fn()=>$run(1,$transport,$finish));
oj_check($calls===1,'replay did not dispatch');
oj_reject(fn()=>$run(99,$transport,$finish));
$reserve(2);
$uncertain=static function() use(&$calls): never {++$calls;throw new DomainException('uncertain');};
oj_reject(fn()=>$run(2,$uncertain,$finish));
oj_reject(fn()=>$run(2,$transport,$finish));
oj_check($calls===2,'uncertain delivery is never resent');
$reserve(3);
$failure=static function() use($db,$scope,&$failed): void {
    cms_transaction($db,static fn(PDO $db)=>cms_external_receipt_inside($db,'ai-chat.member',$scope,3,1,'failed',time()));++$failed;
};
$rollback=static function() use($db,$scope): never {
    cms_external_receipt_inside($db,'ai-chat.member',$scope,3,1,'completed',time());
    throw new DomainException('commit rollback');
};
oj_reject(fn()=>$run(3,$transport,$rollback,$failure));
$phases=static fn(int $id)=>cms_query($db,'SELECT kind FROM core_operation_events WHERE subject=? ORDER BY event_id',[cms_external_receipt_subject('ai-chat.member',$scope,$id)])->fetchAll(PDO::FETCH_COLUMN);
oj_check($phases(1)===['external.started','external.claimed','external.completed'],'completed attempt lifecycle');
oj_check($phases(2)===['external.started','external.claimed'],'ambiguous attempt remains for reconciliation');
oj_check($phases(3)===['external.started','external.claimed','external.failed']&&$failed===1,'rollback before failure receipt');
oj_check(cms_core_event_generation($db,'public.catalog.changed')===2,'execution events remain private');
oj_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
if (!$bridge) cms_db_integrity($db,true);
// The same journal provides a durable core intake identity, without
// a copied message, recipient, or module-specific receipt table.
$intake=str_repeat('e',32);$subject=cms_intake_subject($intake);
oj_check(cms_intake_phase($db,$intake)===null,'fresh intake identity');
try {
    cms_transaction($db,static function(PDO $db)use($intake): void {
        cms_intake_reserve_inside($db,$intake);
        throw new RuntimeException('fixture rollback');
    });
    throw new LogicException('Expected transaction rollback');
} catch(RuntimeException $e) {oj_check(cms_intake_phase($db,$intake)===null,'failed enqueue leaves no receipt');}
cms_transaction($db,static fn(PDO $db)=>cms_intake_reserve_inside($db,$intake));
oj_check(cms_intake_phase($db,$intake)==='accepted','intake acceptance is durable');
oj_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_intake_reserve_inside($db,$intake)));
cms_transaction($db,static fn(PDO $db)=>cms_intake_close_inside($db,$intake));
cms_transaction($db,static fn(PDO $db)=>cms_intake_close_inside($db,$intake));
oj_check(cms_intake_phase($db,$intake)==='closed'&&oj_count($db,'SELECT count(*) FROM core_operation_events WHERE subject=?',[$subject])===2,'closure is immutable and idempotent');
oj_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_intake_reserve_inside($db,$intake)));
oj_check(oj_count($db,"SELECT count(*) FROM core_operation_events WHERE subject=? AND actor_id IS NULL AND detail_json='{}'",[$subject])===2,'intake journal contains digest and status only');
echo "PASS: $n common operation journal, domain integrity, isolation and rollback checks.\n";
