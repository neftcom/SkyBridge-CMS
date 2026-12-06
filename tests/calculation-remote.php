<?php
// The production sender, receiver, parser, scheduler and typed block API,
// with two isolated databases. No actual TLS endpoint is claimed here.
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require DR.'/system/core/calculation-remote.php';
require_once DR.'/system/core/calculation-remote-http.php';
require_once DR.'/system/install-site.php';
$n=0;function ck($ok,string $label): void {global $n;if(!$ok)throw new LogicException($label);++$n;}
function denied(callable $fn,string $label): void {try {$fn();}catch(DomainException|InvalidArgumentException|JsonException|CmsMobileHttpError $e){ck(true,$label);return;}throw new LogicException('Expected refusal: '.$label);}
$db=cms_db_connect(':memory:');$remote=cms_db_connect(':memory:');
foreach([$db,$remote] as $d) cms_transaction($d,static fn(PDO $db)=>cms_core_install_inside($db));
$tx=static fn(callable $fn)=>cms_transaction($db,$fn);
$now=time()-100;$at=$now+1;$origin='https://primary.example.test';$endpoint='https://compute.example.test/api/v1/computestep';
$GLOBALS['cms_host']=['origin'=>$origin,'primary'=>true];
cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'actor','actor@example.test','fixture-password',1,?)",[$now]);
$plan=sps_install_choice(['mode'=>'manual','blocks'=>['geometry']]);
foreach([$db,$remote] as $d) cms_transaction($d,fn(PDO $db)=>sps_install_components_inside($db,$plan,$origin));
$op='block.geometry.normalize';$key=str_repeat('a',64);
$env=['SKYBRIDGE_COMPUTE_ENDPOINT','SKYBRIDGE_COMPUTE_KEY','SKYBRIDGE_COMPUTE_OPERATIONS','SKYBRIDGE_COMPUTE_ACCEPT_KEY','SKYBRIDGE_COMPUTE_ACCEPT_OPERATIONS'];
foreach($env as $var) putenv($var);
register_shutdown_function(static function()use($env):void {foreach($env as $var) putenv($var);});
$submit=static fn(string $id,string $mode='local',array $inputs=[['degrees'=>'-30']])=>$tx(fn(PDO $db)=>cms_calculation_submit_inside($db,1,$op,1,$inputs,$id,$at,$now,$mode));
$status=static fn(string $id)=>$tx(fn(PDO $db)=>cms_calculation_status($db,1,$id,$op,1));
$page=static fn(string $id)=>$tx(fn(PDO $db)=>cms_calculation_results($db,1,$id,$op,1,-1,50));
$claim=static fn()=>$tx(fn(PDO $db)=>cms_scheduler_claim($db,time(),60));
$catalog=static fn()=>$tx(fn(PDO $db)=>array_column(cms_calculation_catalogue($db,1),null,'operation'))[$op];
$server=['REQUEST_METHOD'=>'POST','HTTPS'=>'on','CONTENT_TYPE'=>'application/json'];
$target=sps_request_target(CMS_COMPUTE_PATH);
ck($catalog()['executors']===['local'],'Remote disabled by default');
denied(fn()=> $submit(str_repeat('1',32),'remote'),'Unconfigured remote denied');
denied(fn()=>cms_compute_http_preflight($target,$server,'{}',time()),'Receiver disabled by default');
foreach(['http://compute.example.test/api/v1/computestep','https://compute.example.test/other','https://user@compute.example.test/api/v1/computestep','https://compute.example.test/api/v1/computestep?x=1'] as $bad)
    denied(fn()=>cms_compute_endpoint($bad),'Only deployment HTTPS endpoint');
foreach(['','block.geometry.normalize@0','block.geometry.normalize@1,block.geometry.normalize@2','structures.catalog@1'] as $bad)
    denied(fn()=>cms_compute_operations($bad),'Strict operation allowlist');
putenv('SKYBRIDGE_COMPUTE_ENDPOINT='.$endpoint);putenv('SKYBRIDGE_COMPUTE_KEY='.$key);putenv('SKYBRIDGE_COMPUTE_OPERATIONS='.$op.'@1');
putenv('SKYBRIDGE_COMPUTE_ACCEPT_KEY='.$key);putenv('SKYBRIDGE_COMPUTE_ACCEPT_OPERATIONS='.$op.'@1');
ck($catalog()['executors']===['local','remote'],'Approved operation advertised');
ck(!str_contains(json_encode($catalog()),$key)&&!str_contains(json_encode($catalog()),$endpoint),'No deployment secret or address in catalogue');
ck(isset(cms_network_targets()['compute']),'Shared network target');
$job=$submit(str_repeat('2',32),'remote');$id=$job['job_id'];
ck($job['executor']==='remote'&&$submit(str_repeat('2',32),'remote')===$job,'Remote reservation idempotent');
denied(fn()=> $submit(str_repeat('2',32),'local'),'Cannot silently switch execution site');
ck(!str_contains(json_encode($job),$key)&&!str_contains(json_encode($job),$endpoint),'No secret in model');
$c=$claim();$prepared=$tx(fn(PDO $db)=>cms_calculation_prepare_claim($db,$id,$c['lease_token'],time()));
$request=cms_compute_request($prepared,time());$wire=cms_compute_sign($request,$key,'request');
$verified=cms_compute_http_preflight($target,$server,$wire,time());
ck($verified['wire']===$wire,'Actual machine preflight');
foreach([['REQUEST_METHOD'=>'GET'],['HTTPS'=>'off'],['HTTP_COOKIE'=>'fixture'],['HTTP_AUTHORIZATION'=>'Bearer fixture'],['HTTP_ORIGIN'=>$origin],['CONTENT_TYPE'=>'text/plain']] as $bad)
    denied(fn()=>cms_compute_http_preflight($target,$bad+$server,$wire,time()),'No alternate authorization or transport');
denied(fn()=>cms_compute_http_preflight(sps_request_target(CMS_COMPUTE_PATH.'?x=1'),$server,$wire,time()),'No query arguments');
denied(fn()=>cms_compute_open($wire,str_repeat('b',64),'request'),'Wrong key');
denied(fn()=>cms_compute_open($wire,$key,'response'),'Separate signing domains');
denied(fn()=>cms_compute_open($wire."\n",$key,'request'),'Canonical envelope required');
denied(fn()=>cms_compute_open(str_replace('-30','-31',$wire),$key,'request'),'Tamper rejected');
denied(fn()=>cms_compute_request_validate($request,$request['expires_at']),'Expired request');
putenv('SKYBRIDGE_CALC_SITE_PARALLEL=0');
try {cms_compute_receive($remote,$wire,$verified['config'],time());throw new LogicException('Receiver bypassed capacity.');}
catch(CmsCalculationBusy $e) {ck(true,'Trusted receiver shares local capacity');}
finally {putenv('SKYBRIDGE_CALC_SITE_PARALLEL');}
$reply=cms_compute_receive($remote,$wire,$verified['config'],time());
$out=cms_compute_response_open($reply,$key,$request,time());
ck($out[0]['result']['signed']==='-30.0000000000','Actual remote typed provider');
$bad=$request;$bad['nonce']=str_repeat('f',32);denied(fn()=>cms_compute_response_open($reply,$key,$bad,time()),'Response bound to exact request');
denied(fn()=>cms_compute_response_open($reply,$key,$request,$request['expires_at']),'Expired response');
$bad=$request;$bad['provenance']['engine_sha256']=str_repeat('0',64);
denied(fn()=>cms_compute_receive($remote,cms_compute_sign($bad,$key,'request'),$verified['config'],time()),'Implementation mismatch');
denied(fn()=>cms_compute_receive($remote,$wire,['key'=>$key,'operations'=>[]],time()),'Receiver allowlist');
$bad=$request;$bad['items'][0]['steps']=1;
denied(fn()=>cms_compute_receive($remote,cms_compute_sign($bad,$key,'request'),$verified['config'],time()),'Invalid checkpoint');
$calls=0;
$transport=static function(string $url,string $method,array $headers,string $body,array $policy)use($db,$remote,$endpoint,$key,$target,$server,&$calls):array {
    ck(!$db->inTransaction()&&!$remote->inTransaction(),'Transport outside site transaction');
    ck($url===$endpoint&&$method==='POST'&&$policy['route']===['mode'=>'environment']&&$policy['timeout_ms']<=45000,'Shared network policy');
    ck(!str_contains($body,'"actor_id"')&&!str_contains($body,'"lease_token"')&&!str_contains($body,'"job_id"')&&!str_contains($body,$key),'No site identity, lease or key sent');
    ++$calls;$v=cms_compute_http_preflight($target,$server,$body,time());
    return ['ok'=>true,'http'=>200,'redirect'=>'','type'=>'application/json; charset=UTF-8','body'=>cms_compute_receive($remote,$v['wire'],$v['config'],time())];
};
$out=cms_calculation_execute_claim($db,$prepared,$transport);
ck($calls===1&&$tx(fn(PDO $db)=>cms_calculation_commit_claim($db,$prepared,$out,time()))==='completed','Remote result committed by original scheduler');
ck($page($id)['items'][0]['result']['signed']==='-30.0000000000'&&$status($id)['completed']===1,'Owned exact result');
ck((int)cms_query($remote,'SELECT count(*) FROM core_accounts')->fetchColumn()===0&&(int)cms_query($remote,'SELECT count(*) FROM core_scheduled_operations')->fetchColumn()===0,'No account or second queue on receiver');
$local=$submit(str_repeat('3',32));$lc=$claim();
ck(cms_calculation_run_claim($db,$lc['job_id'],$lc['lease_token'],$transport)==='completed'&&$calls===1&&$status($local['job_id'])['executor']==='local','Default does not transmit');
$late=$submit(str_repeat('4',32),'remote');$c=$claim();$p=$tx(fn(PDO $db)=>cms_calculation_prepare_claim($db,$c['job_id'],$c['lease_token'],time()));$out=cms_calculation_execute_claim($db,$p,$transport);
$tx(fn(PDO $db)=>cms_scheduler_cancel($db,1,$late['job_id'],(int)$c['revision'],time()));
ck($tx(fn(PDO $db)=>cms_calculation_commit_claim($db,$p,$out,time()))==='stale'&&$status($late['job_id'])['completed']===0,'Late remote completion fenced');
$tamper=$submit(str_repeat('5',32),'remote');$c=$claim();
$invalid=static function(...$args)use($transport):array {$r=$transport(...$args);$r['body']=str_replace('-30.0000000000','-31.0000000000',$r['body']);return $r;};
ck(cms_calculation_run_claim($db,$c['job_id'],$c['lease_token'],$invalid)==='denied'&&$status($tamper['job_id'])['completed']===0,'Tampered response cannot commit');
$retry=$submit(str_repeat('6',32),'remote');$c=$claim();
ck(cms_calculation_run_claim($db,$c['job_id'],$c['lease_token'],static fn()=>['ok'=>false,'http'=>0])==='retry'&&$status($retry['job_id'])['completed']===0,'Pure transport failure retains pending items');
cms_query($db,'UPDATE core_scheduled_operations SET available_at=? WHERE job_id=?',[time(),$retry['job_id']]);$c=$claim();
ck(cms_calculation_run_claim($db,$c['job_id'],$c['lease_token'],$transport)==='completed','New lease retries pure work');
$changed=$submit(str_repeat('7',32),'remote');$c=$claim();$p=$tx(fn(PDO $db)=>cms_calculation_prepare_claim($db,$c['job_id'],$c['lease_token'],time()));$out=cms_calculation_execute_claim($db,$p,$transport);
$tx(fn(PDO $db)=>cms_network_write($db,'bind',['revision'=>cms_network_state($db)['revision'],'target'=>'compute','binding'=>'direct']));
denied(fn()=> $tx(fn(PDO $db)=>cms_calculation_commit_claim($db,$p,$out,time())),'Route change before commit');
ck($status($changed['job_id'])['completed']===0,'Changed route cannot finalize');
ck(cms_calculation_run_claim($db,$c['job_id'],$c['lease_token'],$transport)==='denied','Pinned route change denied');
$rotated=$submit(str_repeat('8',32),'remote');$c=$claim();putenv('SKYBRIDGE_COMPUTE_KEY='.str_repeat('c',64));
ck(cms_calculation_run_claim($db,$c['job_id'],$c['lease_token'],$transport)==='denied','Key rotation denies old reservation');
ck($db->query('PRAGMA foreign_key_check')->fetch()===false&&$remote->query('PRAGMA foreign_key_check')->fetch()===false,'Both databases intact');
echo "CALCULATION_REMOTE_FIXTURE=PASS checks=$n\n";
