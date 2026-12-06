<?php
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require DR.'/system/core/calculations.php';
require_once DR.'/system/install-site.php';
require_once DR.'/system/content-backup.php';
$n=0;function ck($ok,string $label): void {global $n;if(!$ok)throw new LogicException($label);++$n;}
function denied(callable $fn,string $label): void {
    try {$fn();}catch(DomainException|InvalidArgumentException $e){ck(true,$label);return;}
    throw new LogicException('Expected refusal: '.$label);
}
$db=cms_db_connect(':memory:');cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$tx=static fn(callable $fn)=>cms_transaction($db,$fn);
$now=time()-100;$at=$now+1;$origin='https://continuation.example.test';
$GLOBALS['cms_host']=['origin'=>$origin,'primary'=>true];
foreach([1,2] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,?)',[$i,'actor'.$i,'actor'.$i.'@example.test','fixture-password',$now]);
$plan=sps_install_choice(['mode'=>'manual','blocks'=>['geometry','continuation-fixture']]);
$tx(fn(PDO $db)=>sps_install_components_inside($db,$plan,$origin));
$op='block.continuation-fixture.sum';$def=cms_calculation_definition($op,1);$spec=$def['calculation'];
$catalog=$tx(fn(PDO $db)=>array_column(cms_calculation_catalogue($db,1),null,'operation'))[$op];
ck($catalog['modes']===['scheduled']&&$catalog['fields']===['count'=>'positive','mode'=>'string']&&$catalog['result']===['sum'=>'integer'],'Public contract omits checkpoint');
ck(!isset($catalog['execution']['initial'])&&!function_exists('continuation_fixture_loaded'),'Metadata review no provider code');
foreach([['step_items'=>2],['continuation'=>['initial'=>['index'=>0],'max_steps'=>8]],['continuation'=>['initial'=>['index'=>0,'sum'=>0],'max_steps'=>0]]] as $bad)
    denied(fn()=>cms_calculation_declaration(array_replace($spec,$bad),$def),'Malformed declaration');
$bad=$def;$bad['result']['checkpoint']=['wrong'=>'integer'];denied(fn()=>cms_calculation_declaration($spec,$bad),'Incompatible state type');
$input=['count'=>3,'mode'=>'normal'];
denied(fn()=>cms_calculation_inputs($op,1,[$input+['checkpoint'=>['index'=>99,'sum'=>99]]]),'Client cannot seed checkpoint');
denied(fn()=> $tx(fn(PDO $db)=>cms_calculation_run($db,1,$op,1,[$input])),'Continuing operation not synchronous facade');
$submit=static fn(array $inputs,string $key,int $actor=1)=>$tx(fn(PDO $db)=>cms_calculation_submit_inside($db,$actor,$op,1,$inputs,$key,$at,$now));
$status=static fn(string $id,int $actor=1)=>$tx(fn(PDO $db)=>cms_calculation_status($db,$actor,$id,$op,1));
$page=static fn(string $id,int $actor=1)=>$tx(fn(PDO $db)=>cms_calculation_results($db,$actor,$id,$op,1,-1,50));
$claim=static fn(int $seconds=60)=>$tx(fn(PDO $db)=>cms_scheduler_claim($db,time(),$seconds));
$run=static fn(array $c)=>cms_scheduler_run_claim($db,$c['job_id'],$c['lease_token']);
$item=static fn(string $id,int $pos=0)=>cms_query($db,'SELECT * FROM core_calculation_items WHERE job_id=? AND position=?',[$id,$pos])->fetch();
putenv('SKYBRIDGE_CALC_ACCOUNT_STEPS='.($spec['continuation']['max_steps']*2-1));
denied(fn()=> $submit([$input,['count'=>2,'mode'=>'normal']],str_repeat('a',32)),'Declared continuation steps reserve aggregate capacity');
putenv('SKYBRIDGE_CALC_ACCOUNT_STEPS='.($spec['continuation']['max_steps']*2));
$job=$submit([$input,['count'=>2,'mode'=>'normal']],str_repeat('a',32));$id=$job['job_id'];
denied(fn()=> $submit([$input],str_repeat('0',32)),'Active continuation retains full declared step reservation');
putenv('SKYBRIDGE_CALC_ACCOUNT_STEPS');
ck($submit([$input,['count'=>2,'mode'=>'normal']],str_repeat('a',32))===$job,'Submission idempotency');
ck($item($id)['checkpoint_json']===null&&(int)$item($id)['steps']===0,'No duplicate initial state');
$c=$claim();ck($run($c)==='yielded','First pure transition');
$r=$item($id);ck((int)$r['steps']===1&&json_decode($r['checkpoint_json'],true)===['index'=>1,'sum'=>1]&&$r['checkpoint_sha256']===hash('sha256',$r['checkpoint_json']),'Persist exact checkpoint');
ck($status($id)['completed']===0&&$status($id)['checkpoint_steps']===1&&$page($id)['items']===[],'Intermediate value remains private');
denied(fn()=> $page($id,2),'Other account cannot read checkpoint');
$c=$claim();
$prepared=$tx(fn(PDO $db)=>cms_calculation_prepare_claim($db,$id,$c['lease_token'],time()));
$output=cms_calculation_execute_claim($db,$prepared);
ck($output[0]['checkpoint']===['index'=>2,'sum'=>3],'Recovered transition consumes stored state');
// Use the production snapshot writer, not a synthetic copy of selected rows.
// The snapshot is a separate PDO connection; the original live claim remains.
$folder=sys_get_temp_dir().'/cms-calc-snapshot-'.bin2hex(random_bytes(12));
if(!mkdir($folder,0700)) throw new RuntimeException('Cannot create private fixture directory.');
$path=$folder.'/site.sqlite3';$copy=null;
try {
    $lease=$c['lease_token'];
    $pausedJob=$submit([$input],str_repeat('c',32),2);
    $pausedCopy=$tx(fn(PDO $db)=>cms_calculation_control_inside($db,2,$pausedJob['job_id'],$op,1,$pausedJob['revision'],'pause',time()));
    $receipt=cms_db_snapshot_file($db,$path);
    ck($receipt['schema']===CMS_DB_SCHEMA&&$receipt['sha256']===hash_file('sha256',$path),'Verified complete DB snapshot');
    $copy=cms_db_connect($path);
    $live=cms_query($db,'SELECT state,lease_token,revision FROM core_scheduled_operations WHERE job_id=?',[$id])->fetch();
    $saved=cms_query($copy,'SELECT state,lease_token,revision FROM core_scheduled_operations WHERE job_id=?',[$id])->fetch();
    ck($live['state']==='leased'&&$live['lease_token']===$lease&&$live['revision']===$c['revision'],'Snapshot never changes live lease');
    ck($saved['state']==='queued'&&$saved['lease_token']===null&&(int)$saved['revision']===(int)$c['revision']+1,'Copied claim requeued under new revision');
    ck(!str_contains(file_get_contents($path),$lease),'Old calculation credential absent from compacted snapshot bytes');
    ck(cms_query($copy,'SELECT * FROM core_calculation_items WHERE job_id=? AND position=0',[$id])->fetch()===$r,'Exact committed checkpoint retained');
    ck(cms_transaction($copy,fn(PDO $db)=>cms_calculation_commit_claim($db,$prepared,$output,time()))==='stale','Old executor cannot finish restored claim');
    ck(cms_transaction($copy,fn(PDO $db)=>cms_calculation_status($db,2,$pausedJob['job_id'],$op,1))===$pausedCopy,'Paused calculation survives unchanged');
    denied(fn()=>cms_transaction($copy,fn(PDO $db)=>cms_calculation_status($db,2,$id,$op,1)),'Restored account ACL remains isolated');
    ck((int)cms_query($copy,"SELECT count(*) FROM core_operation_events WHERE kind='scheduler.yielded' AND subject=? AND revision=?",[$id,$saved['revision']])->fetchColumn()===1,'One copied requeue receipt');
    for($i=0;$i<4;++$i) {
        $fresh=cms_transaction($copy,fn(PDO $db)=>cms_scheduler_claim($db,time(),60));
        ck($fresh['job_id']===$id&&$fresh['lease_token']!==$lease,'Restored worker acquires a fresh lease');
        ck(cms_scheduler_run_claim($copy,$id,$fresh['lease_token'])===($i===3?'completed':'yielded'),'Restore resumes only remaining transitions');
    }
    $restored=cms_transaction($copy,fn(PDO $db)=>cms_calculation_results($db,1,$id,$op,1,-1,50));
    ck(array_column($restored['items'],'result')===[['sum'=>6],['sum'=>3]]&&$restored['run']['checkpoint_steps']===5,'Restored results match uninterrupted execution');
    ck($copy->query('PRAGMA foreign_key_check')->fetch()===false,'Restored database integrity');
    ck(cms_query($db,'SELECT * FROM core_calculation_items WHERE job_id=? AND position=0',[$id])->fetch()===$r,'Restored progress never mutates original data');
    $tx(fn(PDO $db)=>cms_calculation_control_inside($db,2,$pausedJob['job_id'],$op,1,$pausedCopy['revision'],'cancel',time()));
} finally {
    $copy=null;
    // Includes hidden calculation slot directories in this disposable copy.
    sps_backup_remove_tree($folder);
}
$paused=$tx(fn(PDO $db)=>cms_scheduler_control($db,1,$id,(int)$c['revision'],time(),'pause'));
ck($tx(fn(PDO $db)=>cms_calculation_commit_claim($db,$prepared,$output,time()))==='stale'&&$item($id)===$r,'Pause fences late transition');
$tx(fn(PDO $db)=>cms_scheduler_control($db,1,$id,$paused['revision'],time(),'resume'));
ck($run($claim())==='yielded'&&(int)$item($id)['steps']===2,'Resume from checkpoint');
$c=$claim();$prepared=$tx(fn(PDO $db)=>cms_calculation_prepare_claim($db,$id,$c['lease_token'],time()));$output=cms_calculation_execute_claim($db,$prepared);
cms_query($db,'UPDATE core_scheduled_operations SET lease_until=? WHERE job_id=?',[time()-1,$id]);
$next=$claim();ck($tx(fn(PDO $db)=>cms_calculation_commit_claim($db,$prepared,$output,time()))==='stale','Expired lease cannot finalize');
ck($run($next)==='yielded'&&$status($id)['completed']===1,'First item completes after reclaim');
$r=$item($id);ck($r['checkpoint_json']===null&&$r['checkpoint_sha256']===null&&(int)$r['steps']===3&&json_decode($r['result_json'],true)===['sum'=>6],'Terminal state replaced by final value');
ck($page($id)['items'][0]['result']===['sum'=>6]&&$item($id,1)['steps']===0,'Only committed item returned');
ck($run($claim())==='yielded'&&$run($claim())==='completed','Next item independent continuation');
ck($status($id)['completed']===2&&array_column($page($id)['items'],'result')===[['sum'=>6],['sum'=>3]],'Exact final results');
foreach([['count'=>3,'mode'=>'stuck'],['count'=>3,'mode'=>'invalid'],['count'=>10,'mode'=>'normal']] as $i=>$bad) {
    $badJob=$submit([$bad],str_repeat((string)($i+1),32));$badId=$badJob['job_id'];
    $out='yielded';for($j=0;$j<8&&$out==='yielded';++$j)$out=$run($claim());
    // Type violations from the trusted provider are terminal, not infinite retries.
    ck($out==='denied'&&$status($badId)['completed']===0,'Invalid transition/budget terminal');
}
$badJob=$submit([$input],str_repeat('d',32));$badId=$badJob['job_id'];ck($run($claim())==='yielded','Tamper fixture initial step');
cms_query($db,'UPDATE core_calculation_items SET checkpoint_sha256=? WHERE job_id=?',[str_repeat('0',64),$badId]);
ck($run($claim())==='denied'&&$status($badId)['completed']===0,'Checkpoint digest mismatch fails closed');
$orphan=$submit([$input],str_repeat('e',32),2);$oid=$orphan['job_id'];ck($run($claim())==='yielded','Account deletion fixture');
cms_query($db,'DELETE FROM core_accounts WHERE id=2');
ck((int)cms_query($db,'SELECT count(*) FROM core_calculation_items WHERE job_id=?',[$oid])->fetchColumn()===0,'Account deletion erases continuation');
ck($db->query('PRAGMA foreign_key_check')->fetch()===false,'Foreign keys intact');
// The same continuing provider also executes through the remote contract.
$remote=cms_db_connect(':memory:');cms_transaction($remote,static fn(PDO $db)=>cms_core_install_inside($db));
cms_transaction($remote,fn(PDO $db)=>sps_install_components_inside($db,$plan,$origin));
$key=str_repeat('a',64);$endpoint='https://compute.example.test/api/v1/computestep';
putenv('SKYBRIDGE_COMPUTE_ENDPOINT='.$endpoint);putenv('SKYBRIDGE_COMPUTE_KEY='.$key);putenv('SKYBRIDGE_COMPUTE_OPERATIONS='.$op.'@1');
$receiver=['key'=>$key,'operations'=>[$op=>1]];
$remoteJob=$tx(fn(PDO $db)=>cms_calculation_submit_inside($db,1,$op,1,[$input],str_repeat('f',32),$at,$now,'remote'));
$calls=0;$transport=static function($url,$method,$headers,$wire,$policy)use($db,$remote,$receiver,$key,&$calls):array {
    ck(!$db->inTransaction(),'Continuing remote transition outside writer transaction');
    $p=cms_compute_open($wire,$key,'request');
    ck($p['items'][0]['steps']===$calls,'Remote receives exact committed continuation state');
    ++$calls;return ['ok'=>true,'http'=>200,'redirect'=>'','type'=>'application/json','body'=>cms_compute_receive($remote,$wire,$receiver,time())];
};
for($i=0;$i<3;++$i) {
    $c=$claim();ck(cms_calculation_run_claim($db,$c['job_id'],$c['lease_token'],$transport)===($i===2?'completed':'yielded'),'Remote continuation lifecycle');
}
ck($calls===3&&$page($remoteJob['job_id'])['items'][0]['result']===['sum'=>6],'Remote and local continuing result identical');
foreach(['SKYBRIDGE_COMPUTE_ENDPOINT','SKYBRIDGE_COMPUTE_KEY','SKYBRIDGE_COMPUTE_OPERATIONS'] as $env) putenv($env);
$limited=$submit([$input],str_repeat('0',32));
$bytes=static fn()=> (int)cms_query($db,'SELECT coalesce(sum(payload_bytes),0) FROM core_calculation_items')->fetchColumn();
$before=$bytes();putenv('SKYBRIDGE_CALC_SITE_PAYLOAD_BYTES='.$before);
ck($run($claim())==='denied'&&$item($limited['job_id'])['checkpoint_json']===null&&$bytes()===$before,'First growing checkpoint is rolled back on quota failure');
putenv('SKYBRIDGE_CALC_SITE_PAYLOAD_BYTES');
$shrink=$submit([$input],str_repeat('b',32));
ck($run($claim())==='yielded'&&$run($claim())==='yielded','Retained checkpoint before reduction');
$before=$bytes();putenv('SKYBRIDGE_CALC_SITE_PAYLOAD_BYTES=0');
ck($run($claim())==='completed'&&$bytes()<$before,'A shrinking terminal transition may complete after quota reduction');
putenv('SKYBRIDGE_CALC_SITE_PAYLOAD_BYTES');
echo "CALCULATION_CONTINUATION_FIXTURE=PASS checks=$n\n";
