<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);require_once $root.'/system/core/db.php';require_once $root.'/system/core/scheduler.php';
$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql) $db->exec($sql);
$n=0;function ck(bool $b,string $label): void {global $n;if (!$b) throw new LogicException($label);++$n;}
$now=time();$tx=static fn(callable $fn)=>cms_transaction($db,$fn);
$job=$tx(static fn()=>cms_scheduler_system_ensure_inside($db,'system.recover',60,$now));
$id=$job['job_id'];
ck(cms_scheduler_system_identity($job),'typed system identity');
ck($tx(static fn()=>cms_scheduler_system_ensure_inside($db,'system.recover',90,$now))['repeat_seconds']===60,'ensure never overwrites operator setting');
$claim=static fn(int $at)=>cms_transaction($db,static fn()=>cms_scheduler_claim($db,$at,60));
$a=$claim($now);$calls=0;
$poll=static function($op) use($db,&$calls): array {
    ck(!$db->inTransaction()&&$op==='system.recover','poll outside database transaction');
    ++$calls;return ['more'=>$calls===1,'result'=>['count'=>$calls]];
};
ck(cms_scheduler_system_run_claim($db,$id,$a['lease_token'],$poll)==='yielded','yield for further ready work');
ck(cms_scheduler_system_run_claim($db,$id,$a['lease_token'],$poll)==='stale'&&$calls===1,'old lease cannot act');
$b=$claim(time());ck($b!==null&&$b['lease_token']!==$a['lease_token'],'new lease for yield');
ck(cms_scheduler_system_run_claim($db,$id,$b['lease_token'],$poll)==='completed','recurring poll complete');
$row=cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$id])->fetch();
ck($row['state']==='queued'&&$row['available_at']>time(),'next occurrence');
$paused=$tx(static fn()=>cms_scheduler_system_pause_inside($db,'system.recover',(int)$row['revision'],time()));
ck($paused['state']==='paused'&&$claim(time()+120)===null,'pause respected even after due');
$set=$tx(static fn()=>cms_scheduler_system_set_inside($db,'system.recover',120,$paused['revision'],time()));
ck($set['state']==='queued'&&$set['repeat_seconds']===120,'explicit resume/configure');
try {$tx(static fn()=>cms_scheduler_system_set_inside($db,'system.recover',120,$paused['revision'],time()));throw new LogicException('Stale configure accepted');}
catch(DomainException $e) {ck(true,'stale configure rejected');}
$c=$claim(time());$new=null;
$stalePoll=static function() use($claim,&$new): array {$new=$claim(time()+61);return ['more'=>false,'result'=>['outcome'=>'done']];};
ck(cms_scheduler_system_run_claim($db,$id,$c['lease_token'],$stalePoll)==='stale'&&$new!==null,'expired poller cannot finalize after reclaim');
ck(cms_scheduler_system_run_claim($db,$id,$new['lease_token'],static fn()=>['more'=>false,'result'=>['outcome'=>'idle']])==='completed','reclaimed poller resumes discovery');
$scope=str_repeat('a',64);$first=str_repeat('b',32);$second=str_repeat('c',32);
$tx(static function() use($db,$scope,$first,$second,$now): void {
    foreach([$first,$second] as $attempt) cms_external_receipt_inside($db,'news-digest.selection',$scope,$attempt,null,'started',$now-200);
    ck(cms_core_external_claim_inside($db,cms_external_receipt_subject('news-digest.selection',$scope,$second),null,$now-199),'second attempt claimed');
    ck(cms_external_expire_unclaimed_inside($db,'news-digest.selection',$scope,$first,null,$now,$now-180),'never dispatched expires');
    ck(!cms_external_expire_unclaimed_inside($db,'news-digest.selection',$scope,$second,null,$now,$now-180),'claimed attempt cannot recover as never sent');
    ck(!cms_core_external_claim_inside($db,cms_external_receipt_subject('news-digest.selection',$scope,$first),null,$now),'expired attempt cannot dispatch');
});
ck(count(cms_external_open_attempts($db,$now))===1,'only uncertain attempt remains');
ck(cms_core_event_generation($db,'public.catalog.changed')===0,'private scheduler events never change public generation');
echo "PASS: $n shared system scheduler, lease, recurrence, yield and uncertain recovery checks.\n";
