<?php
// Actual production DDL, core dispatcher, scheduler and geometry providers.
// Run in a disposable source distribution. No network or target SQLite bypass.
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));define('HTTPS',true);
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
$now=time()-120;$at=$now+1;$origin='https://calculation.example.test';
$GLOBALS['cms_host']=['origin'=>$origin,'primary'=>true];
foreach([1,2,3,4,5] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,?,?)',[$i,'actor'.$i,'actor'.$i.'@example.test','fixture-password',$i===3?0:1,$now]);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,4)');
$plan=sps_install_choice(['mode'=>'manual','blocks'=>['geometry']]);
$tx(static fn(PDO $db)=>sps_install_components_inside($db,$plan,$origin));
$catalog=$tx(static fn(PDO $db)=>cms_calculation_catalogue($db,1));
ck(count($catalog)===3&&array_column($catalog,'operation')===['block.geometry.normalize','block.geometry.separation','block.geometry.circle_points'],'Only explicitly registered pure operations');
ck(!function_exists('cms_geometry_angle'),'Catalogue does not execute provider');
foreach([3,4,99] as $actor) denied(fn()=> $tx(fn(PDO $db)=>cms_calculation_catalogue($db,$actor)),'Live ordinary account required');
$op='block.geometry.normalize';
foreach(['structures.catalog','search.query','content.publish','module.text-library.browse','block.geometry.unknown'] as $bad)
    denied(fn()=>cms_calculation_definition($bad,1),'Non-calculation operation');
denied(fn()=>cms_calculation_definition($op,2),'Exact operation version');
foreach([[['degrees'=>10]],[['degrees'=>'1','extra'=>1]],[],[['degrees'=>str_repeat('1',131073)]]] as $bad)
    denied(fn()=>cms_calculation_inputs($op,1,$bad,true),'Strict input type or byte budget');
$ctx=CmsCoreApiContext::session($db,$origin);
$one=str_repeat('a',64);$two=str_repeat('b',64);
foreach([[1,$one],[2,$two]] as [$actor,$secret])
    cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',[hash('sha256',$secret),$actor,$origin,time()+600]);
$session=static function(string $secret)use($origin):void {
    $_COOKIE['__Host-cms_user']=$secret;
    $_SERVER=['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>$origin,'HTTP_SEC_FETCH_SITE'=>'same-origin'];
    $_POST=['csrf'=>cms_security_user_csrf($secret,$origin)];
};
$args=['operation'=>$op,'operation_version'=>1,'inputs'=>[['degrees'=>'-30'],['degrees'=>'180']]];
denied(fn()=>cms_core_api_call('calculation.run',$args,CmsCoreApiContext::anonymous($origin),1),'Anonymous execution denied');
$session($one);
ck(cms_core_api_call('calculation.catalog',[],$ctx,1)['operations']===$catalog,'Browser catalogue uses shared dispatcher');
$sync=cms_core_api_call('calculation.run',$args,$ctx,1);
ck($sync['results'][0]['result']===['signed'=>'-30.0000000000','unsigned'=>'330.0000000000'],'Sync real geometry');
ck($sync['results'][1]['result']['signed']==='-180.0000000000','Signed boundary');
ck($sync['input_sha256']===cms_calculation_digest($args['inputs'])&&$sync['results'][0]['sha256']===cms_calculation_digest($sync['results'][0]['result']),'Input and result integrity');
ck(isset($sync['provenance']['blocks']['geometry']['files']['api.php'],$sync['provenance']['engine_sha256'])&&$sync['provenance']['data_revision']==='builtin-geometry-v1','Pinned implementation and data');
$target=['operation'=>$op,'operation_version'=>1];
$submit=static fn(array $inputs,string $key,int $actor=1)=>$tx(fn(PDO $db)=>cms_calculation_submit_inside($db,$actor,$op,1,$inputs,$key,$at,$now));
$status=static fn(string $id,int $actor=1)=>$tx(fn(PDO $db)=>cms_calculation_status($db,$actor,$id,$op,1));
$page=static fn(string $id,int $after=-1,int $size=128,int $actor=1)=>$tx(fn(PDO $db)=>cms_calculation_results($db,$actor,$id,$op,1,$after,$size));
$inputs=array_fill(0,140,['degrees'=>'-30']);
$job=$submit($inputs,str_repeat('1',32));$id=$job['job_id'];
ck($job['state']==='queued'&&$job['total']===140&&$job['completed']===0&&$submit($inputs,str_repeat('1',32))===$job,'Durable idempotent submission');
denied(fn()=> $submit([['degrees'=>'10']],str_repeat('1',32)),'Idempotency conflict');
denied(fn()=> $status($id,2),'Foreign job status hidden');
denied(fn()=> $page($id,-1,50,2),'Foreign result hidden');
denied(fn()=> $tx(fn(PDO $db)=>cms_scheduler_enqueue($db,1,str_repeat('2',32),'calculation.batch',[],$at,$now)),'Generic scheduler cannot forge calculation');
ck($page($id)['items']===[],'No uncommitted results');
$claim=static fn(int $seconds=60)=>$tx(fn(PDO $db)=>cms_scheduler_claim($db,time(),$seconds));
$run=static fn(array $c)=>cms_scheduler_run_claim($db,$c['job_id'],$c['lease_token']);
$c=$claim();unset($_COOKIE['__Host-cms_user']);$_POST=[];
ck($c['job_id']===$id&&$run($c)==='yielded','Actual common worker first slice, no browser token');
ck($status($id)['completed']===64&&$status($id)['state']==='queued','Committed checkpoint');
ck($run($c)==='stale','Duplicate worker fenced');
$p=$page($id,-1,20);ck(count($p['items'])===20&&$p['next']===19&&$p['items'][0]['result']===$sync['results'][0]['result'],'Paginated sync-equivalent results');
$c=$claim();
$prepared=$tx(fn(PDO $db)=>cms_calculation_prepare_claim($db,$id,$c['lease_token'],time()));
$computed=cms_calculation_execute_claim($db,$prepared);
ck(count($computed)===64&&!$db->inTransaction(),'Slice releases transaction before commit');
$pause=$tx(fn(PDO $db)=>cms_scheduler_control($db,1,$id,(int)$c['revision'],time(),'pause'));
ck($pause['state']==='paused'&&$status($id)['completed']===64,'Pause retains checkpoint');
ck($tx(fn(PDO $db)=>cms_calculation_commit_claim($db,$prepared,$computed,time()))==='stale','Late result after pause rejected');
ck($claim()===null,'Paused job not leased');
$tx(fn(PDO $db)=>cms_scheduler_control($db,1,$id,$pause['revision'],time(),'resume'));
ck($run($claim())==='yielded'&&$status($id)['completed']===128,'Resume skips already committed rows');
$c=$claim(1);$prepared=$tx(fn(PDO $db)=>cms_calculation_prepare_claim($db,$id,$c['lease_token'],time()));
$computed=cms_calculation_execute_claim($db,$prepared);
$tx(fn(PDO $db)=>cms_query($db,'UPDATE core_scheduled_operations SET lease_until=? WHERE job_id=?',[time()-1,$id]));
$replacement=$claim();ck($replacement['lease_token']!==$c['lease_token'],'Expired lease reclaimed');
ck($tx(fn(PDO $db)=>cms_calculation_commit_claim($db,$prepared,$computed,time()))==='stale','Expired worker fenced');
ck($run($replacement)==='completed'&&$status($id)['completed']===140,'Recovery completes remaining rows');
$all=$page($id,-1,128);$tail=$page($id,$all['next'],128);
ck(count($all['items'])===128&&count($tail['items'])===12&&$tail['next']===139,'All results exactly once');
ck((int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE kind='scheduler.completed' AND subject=?",[$id])->fetchColumn()===1,'One completion receipt');
$session($one);
ck(cms_core_api_call('calculation.status',$target+['job_id'=>$id],$ctx,1)===$status($id),'Owned API status');
ck(cms_core_api_call('calculation.results',$target+['job_id'=>$id,'after'=>-1,'size'=>1],$ctx,1)['items'][0]['position']===0,'Owned API result projection');
$session($two);denied(fn()=>cms_core_api_call('calculation.status',$target+['job_id'=>$id],$ctx,1),'Other session denied');
$cancel=$submit($inputs,str_repeat('3',32));$cid=$cancel['job_id'];$c=$claim();
$prep=$tx(fn(PDO $db)=>cms_calculation_prepare_claim($db,$cid,$c['lease_token'],time()));
$out=cms_calculation_execute_claim($db,$prep);
$tx(fn(PDO $db)=>cms_scheduler_cancel($db,1,$cid,(int)$c['revision'],time()));
ck($tx(fn(PDO $db)=>cms_calculation_commit_claim($db,$prep,$out,time()))==='stale'&&$status($cid)['state']==='cancelled'&&$status($cid)['completed']===0,'Cancellation fences results');
$revoked=$submit($inputs,str_repeat('4',32));$rid=$revoked['job_id'];$c=$claim();
cms_query($db,'UPDATE core_accounts SET banned_until=? WHERE id=1',[time()+600]);
ck($run($c)==='denied','Worker reauthorizes account');
denied(fn()=> $status($rid),'Banned account cannot read results');
cms_query($db,'UPDATE core_accounts SET banned_until=0 WHERE id=1');
$changed=$submit($inputs,str_repeat('5',32));$did=$changed['job_id'];
$tx(static function(PDO $db):void {
    $path=sps_data_path('config/site-profile.json');$profile=sps_storage_json_read($path,[],$db);$profile['core_blocks']=[];
    cms_store_write_inside($db,cms_store_address($path),json_encode($profile,JSON_THROW_ON_ERROR));
});
ck($tx(fn(PDO $db)=>cms_calculation_catalogue($db,1))===[],'Neutral site has empty calculation catalogue');
ck($run($claim())==='denied'&&$status($did)['completed']===0,'Disabled block stops pending run');
ck($status($id)['state']==='completed','Historical owned result remains readable after block disable');
$tx(static fn(PDO $db)=>sps_install_components_inside($db,$plan,$origin));
$change=$submit($inputs,str_repeat('6',32));$eid=$change['job_id'];
$tx(static function(PDO $db)use($eid):void {
    $r=cms_query($db,'SELECT input_json FROM core_scheduled_operations WHERE job_id=?',[$eid])->fetchColumn();
    $m=json_decode($r,true,32,JSON_THROW_ON_ERROR);$m['provenance']['engine_sha256']=str_repeat('0',64);
    cms_query($db,'UPDATE core_scheduled_operations SET input_json=? WHERE job_id=?',[cms_calculation_json($m),$eid]);
});
ck($run($claim())==='denied'&&$status($eid)['completed']===0,'Pinned implementation mismatch stops run');
$orphan=$submit($inputs,str_repeat('7',32),5);$oid=$orphan['job_id'];
cms_query($db,'DELETE FROM core_accounts WHERE id=5');
ck((int)cms_query($db,'SELECT count(*) FROM core_calculation_items WHERE job_id=?',[$oid])->fetchColumn()===0,'Deleted account payload erased');
ck(cms_query($db,'SELECT input_json FROM core_scheduled_operations WHERE job_id=?',[$oid])->fetchColumn()==='{}','Detached audit job scrubbed');
ck($db->query('PRAGMA foreign_key_check')->fetch()===false,'Foreign keys intact');
// Real scheduler admission: active-only indexed reservations, shared limits.
$limits=['ACCOUNT_JOBS'=>1,'ACCOUNT_ITEMS'=>2,'ACCOUNT_STEPS'=>2,
         'SITE_JOBS'=>2,'SITE_ITEMS'=>4,'SITE_STEPS'=>4];
foreach($limits as $k=>$v) putenv('SKYBRIDGE_CALC_'.$k.'='.$v);
$small=[['degrees'=>'1'],['degrees'=>'2']];
$first=$submit($small,str_repeat('8',32));
ck($submit($small,str_repeat('8',32))===$first,'Exact replay consumes no capacity');
denied(fn()=> $submit([['degrees'=>'3']],str_repeat('9',32)),'Account job budget');
$second=$submit($small,str_repeat('a',32),2);
$paused=$tx(fn(PDO $db)=>cms_scheduler_control($db,1,$first['job_id'],$first['revision'],time(),'pause'));
denied(fn()=> $submit([['degrees'=>'3']],str_repeat('9',32)),'Paused job retains reservation');
putenv('SKYBRIDGE_CALC_ACCOUNT_JOBS=2');
putenv('SKYBRIDGE_CALC_ACCOUNT_ITEMS=3');
putenv('SKYBRIDGE_CALC_ACCOUNT_STEPS=3');
denied(fn()=> $submit([['degrees'=>'3']],str_repeat('9',32)),'Site capacity across accounts');
$tx(fn(PDO $db)=>cms_scheduler_control($db,1,$first['job_id'],$paused['revision'],time(),'cancel'));
putenv('SKYBRIDGE_CALC_ACCOUNT_ITEMS=2');
denied(fn()=> $submit(array_fill(0,3,['degrees'=>'3']),str_repeat('9',32)),'One job cannot exceed item budget');
putenv('SKYBRIDGE_CALC_ACCOUNT_ITEMS=3');
putenv('SKYBRIDGE_CALC_ACCOUNT_STEPS=2');
denied(fn()=> $submit(array_fill(0,3,['degrees'=>'3']),str_repeat('9',32)),'One job cannot exceed step budget');
$third=$submit([['degrees'=>'3']],str_repeat('9',32));
putenv('SKYBRIDGE_CALC_SITE_JOBS=0');
ck($submit([['degrees'=>'3']],str_repeat('9',32))===$third,'Replay works with admission disabled');
denied(fn()=> $submit([['degrees'=>'4']],str_repeat('c',32)),'Zero policy blocks new jobs');
ck($run($claim())==='completed'&&$run($claim())==='completed','Accepted work drains after lower quota');
putenv('SKYBRIDGE_CALC_SITE_JOBS=2');
putenv('SKYBRIDGE_CALC_ACCOUNT_JOBS=invalid');
denied(fn()=> $submit([['degrees'=>'4']],str_repeat('c',32)),'Malformed deployment policy fails closed');
putenv('SKYBRIDGE_CALC_ACCOUNT_JOBS=1');
$fourth=$submit([['degrees'=>'4']],str_repeat('c',32));
ck($fourth['state']==='queued','Terminal jobs do not consume active quota');
$planRows=cms_query($db,"EXPLAIN QUERY PLAN SELECT actor_id,json_extract(input_json,'$.total'),json_extract(input_json,'$.max_steps_per_item') FROM core_scheduled_operations INDEXED BY core_calculation_active WHERE operation='calculation.batch' AND state IN ('queued','leased')")->fetchAll();
ck(str_contains(implode(' ',array_column($planRows,'detail')),'core_calculation_active'),'Active reservation query uses partial index');
foreach($limits as $k=>$v) putenv('SKYBRIDGE_CALC_'.$k);
// Logical retained bytes are charged for active and terminal rows alike.
$control=static fn(array $job,string $action,int $actor=1)=>$tx(fn(PDO $db)=>cms_calculation_control_inside($db,$actor,$job['job_id'],$op,1,$job['revision'],$action,time()));
denied(fn()=> $control($fourth,'purge'),'Cannot purge an active run');
$fourth=$control($fourth,'cancel');
$ownBytes=static fn()=> (int)cms_query($db,"SELECT coalesce(sum(i.payload_bytes),0) FROM core_scheduled_operations j JOIN core_calculation_items i ON i.job_id=j.job_id WHERE j.actor_id=1")->fetchColumn();
$siteBytes=static fn()=> (int)cms_query($db,"SELECT coalesce(sum(payload_bytes),0) FROM core_calculation_items")->fetchColumn();
$before=$ownBytes();$records=(int)cms_query($db,"SELECT count(*) FROM core_scheduled_operations")->fetchColumn();
putenv('SKYBRIDGE_CALC_ACCOUNT_PAYLOAD_BYTES='.$before);
denied(fn()=> $submit([['degrees'=>'5']],str_repeat('d',32)),'Retained terminal data counts toward new admission');
ck($ownBytes()===$before&&(int)cms_query($db,"SELECT count(*) FROM core_scheduled_operations")->fetchColumn()===$records,'Rejected admission rolls back entire reservation');
putenv('SKYBRIDGE_CALC_ACCOUNT_PAYLOAD_BYTES');
putenv('SKYBRIDGE_CALC_SITE_PAYLOAD_BYTES='.$siteBytes());
denied(fn()=> $submit([['degrees'=>'5']],str_repeat('d',32)),'Site-wide retained data counts across accounts');
putenv('SKYBRIDGE_CALC_SITE_PAYLOAD_BYTES');
$terminal=$status($id);$oldBytes=$tx(fn(PDO $db)=>cms_calculation_payload_bytes($db,$id));
denied(fn()=> $control($terminal,'purge',2),'Foreign cleanup denied');
$stale=$terminal;$stale['revision']--;
denied(fn()=> $control($stale,'purge'),'Stale cleanup denied');
$purged=$control($terminal,'purge');
ck($purged['state']==='purged'&&$purged['completed']===0&&$purged['total']===$terminal['total']&&$ownBytes()===$before-$oldBytes,'Cleanup frees only owned payload and keeps identity');
ck($control($terminal,'purge')===$purged&&$page($id)['items']===[],'Cleanup retry is idempotent and historical payload absent');
ck($submit($inputs,str_repeat('1',32))===$purged,'Old request key cannot recreate purged data');
ck((int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE kind='scheduler.purged' AND subject=?",[$id])->fetchColumn()===1,'One cleanup receipt');
$grow=$submit([['degrees'=>'5']],str_repeat('d',32));
$growBefore=$ownBytes();
putenv('SKYBRIDGE_CALC_ACCOUNT_PAYLOAD_BYTES='.$growBefore);
ck($run($claim())==='denied'&&$page($grow['job_id'])['items']===[]&&$ownBytes()===$growBefore,'Growing result fails atomically at retained-byte budget');
putenv('SKYBRIDGE_CALC_ACCOUNT_PAYLOAD_BYTES');
$record=cms_query($db,'SELECT payload_bytes,input_json,result_json,checkpoint_json FROM core_calculation_items WHERE job_id=? LIMIT 1',[$third['job_id']])->fetch();
ck($record['payload_bytes']===strlen($record['input_json'])+strlen($record['result_json']??'')+strlen($record['checkpoint_json']??''),'Derived bytes match stored payload');
$tx(fn(PDO $db)=>cms_query($db,"UPDATE core_calculation_items SET input_json=? WHERE job_id=?",[cms_calculation_json(['degrees'=>'é']),$fourth['job_id']]));
ck($tx(fn(PDO $db)=>cms_calculation_payload_bytes($db,$fourth['job_id']))===strlen(cms_calculation_json(['degrees'=>'é'])),'UTF-8 byte rather than character accounting');
$control($fourth,'purge');
// A snapshot must retain terminal identity/tombstone and never re-admit
// a purged calculation. Use the same production writer as full backups.
$folder=sys_get_temp_dir().'/cms-calc-purge-snapshot-'.bin2hex(random_bytes(12));
if(!mkdir($folder,0700)) throw new RuntimeException('Cannot create snapshot fixture directory.');
$path=$folder.'/site.sqlite3';$copy=null;
try {
    cms_db_snapshot_file($db,$path);$copy=cms_db_connect($path);
    ck(cms_transaction($copy,fn(PDO $db)=>cms_calculation_status($db,1,$id,$op,1))===$purged,'Snapshot retains purged identity and revision');
    ck(cms_transaction($copy,fn(PDO $db)=>cms_calculation_submit_inside($db,1,$op,1,$inputs,str_repeat('1',32),$at,$now))===$purged,'Restored tombstone prevents repeat submission');
    ck(cms_transaction($copy,fn(PDO $db)=>cms_calculation_results($db,1,$id,$op,1,-1,50))['items']===[],'Snapshot does not resurrect purged payload');
    ck(cms_transaction($copy,fn(PDO $db)=>cms_calculation_status($db,1,$grow['job_id'],$op,1))===$status($grow['job_id']),'Denied terminal run unchanged');
} finally {
    $copy=null;
    // Includes hidden calculation slot directories in this disposable copy.
    sps_backup_remove_tree($folder);
}
// Actual file locks shared by independent connections to one database.
$folder=sys_get_temp_dir().'/cms-calc-slots-'.bin2hex(random_bytes(12));
if(!mkdir($folder,0700)) throw new RuntimeException('Cannot create execution fixture directory.');
$a=$b=$other=null;
$busy=static function(callable $fn,string $label):void {
    try {$fn();}catch(CmsCalculationBusy $e){ck(true,$label);return;}
    throw new LogicException('Expected busy: '.$label);
};
try {
    $a=cms_db_connect($folder.'/site.sqlite3');$a->exec('CREATE TABLE fixture(id INTEGER)');
    $b=cms_db_connect($folder.'/site.sqlite3');
    $other=cms_db_connect($folder.'/other.sqlite3');$other->exec('CREATE TABLE fixture(id INTEGER)');
    putenv('SKYBRIDGE_CALC_SITE_PARALLEL=2');putenv('SKYBRIDGE_CALC_ACCOUNT_PARALLEL=1');
    $out=cms_calculation_execution_scope($a,1,static function()use($a,$b,$other,$busy):string {
        $busy(fn()=>cms_calculation_execution_scope($b,1,static fn()=>null),'Second connection shares account slot');
        ck(cms_calculation_execution_scope($other,1,static fn()=>true),'Different database has independent pool');
        return cms_calculation_execution_scope($b,2,static function()use($a,$busy):string {
            $busy(fn()=>cms_calculation_execution_scope($a,null,static fn()=>null),'Receiver shares site capacity');
            return 'ok';
        });
    });
    ck($out==='ok'&&cms_calculation_execution_scope($a,null,static fn()=>true),'Slots released after return');
    try {cms_calculation_execution_scope($b,1,static fn()=>throw new LogicException('fixture'));throw new LogicException('Callback failure lost');}
    catch(LogicException $ex){ck($ex->getMessage()==='fixture','Callback exception propagated');}
    ck(cms_calculation_execution_scope($b,1,static fn()=>true),'Slots released on exception');
    putenv('SKYBRIDGE_CALC_SITE_PARALLEL=0');
    $busy(fn()=>cms_calculation_execution_scope($a,null,static fn()=>null),'Zero site capacity refuses work');
    putenv('SKYBRIDGE_CALC_SITE_PARALLEL=1');
    $queued=$submit([['degrees'=>'5']],str_repeat('e',32));$c=$claim();
    $busy(fn()=>cms_calculation_execution_scope($db,1,fn()=> $tx(fn(PDO $db)=>cms_calculation_run($db,1,$op,1,[['degrees'=>'5']]))),'Synchronous facade cannot bypass shared slot');
    ck(cms_calculation_execution_scope($db,1,fn()=> $run($c))==='retry'&&$status($queued['job_id'])['completed']===0,'Busy worker yields to existing retry policy');
    cms_query($db,'UPDATE core_scheduled_operations SET available_at=? WHERE job_id=?',[time(),$queued['job_id']]);
    ck($run($claim())==='completed','Worker resumes when capacity available');
} finally {
    putenv('SKYBRIDGE_CALC_SITE_PARALLEL');putenv('SKYBRIDGE_CALC_ACCOUNT_PARALLEL');
    $a=$b=$other=null;
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $part) {$part->isDir()&&!$part->isLink()?rmdir($part->getPathname()):unlink($part->getPathname());}
    rmdir($folder);
}
echo "CALCULATION_SCHEDULER_FIXTURE=PASS checks=$n\n";
