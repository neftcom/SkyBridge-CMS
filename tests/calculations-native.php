<?php
// Test the real native grant and wire/domain adapters on isolated DDL.
// No live network, initialized production DB or actual Android binary.
if(PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/calculation-fixture.php';
$source=calculation_fixture_source();
require $source.'/system/core/calculations.php';
require_once $source.'/system/core/mobile-api.php';
require_once $source.'/system/core/native-auth.php';
require_once $source.'/system/core/hosts.php';
require_once $source.'/system/install-site.php';
$n=0;function ck($ok,string $label): void {global $n;if(!$ok)throw new LogicException($label);++$n;}
function denied(callable $fn,string $label): void {
    try {$fn();}catch(DomainException|InvalidArgumentException $e){ck(true,$label);return;}
    throw new LogicException('Expected refusal: '.$label);
}
$db=cms_db_connect(':memory:');cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$tx=static fn(callable $fn)=>cms_transaction($db,$fn);
$now=time()-100;$origin='https://native-calc.example.test';$client=CMS_NATIVE_CLIENT;
$GLOBALS['cms_host']=['origin'=>$origin,'primary'=>true];
foreach([1,2] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,?)',[$i,'actor'.$i,'actor'.$i.'@example.test','fixture-password',$now]);
$plan=sps_install_choice(['mode'=>'manual','blocks'=>['geometry']]);
$tx(static fn(PDO $db)=>sps_install_components_inside($db,$plan,$origin));
$grant=static function(int $actor,string $scope)use($tx,$client,$origin,$now):array {
    $r=$tx(fn(PDO $db)=>cms_native_device_start_inside($db,$client,$origin,$scope,$now));
    ck($tx(fn(PDO $db)=>cms_native_device_decide_inside($db,$actor,$origin,$r['user_code'],true,$now+1)),'Explicit device consent');
    return $tx(fn(PDO $db)=>cms_native_device_poll_inside($db,$client,$origin,$r['device_code'],$now+5));
};
$read=$grant(1,'calculations.read');$execute=$grant(1,'calculations.execute');$both=$grant(1,'calculations.execute calculations.read');$other=$grant(2,'calculations.read');
$op='block.geometry.normalize';$target=['operation'=>$op,'operation_version'=>1];
$input=$target+['inputs'=>[['degrees'=>'-30']]];
$request=static function(string $route,array $body,array $token)use($db):array {
    $server=['REQUEST_METHOD'=>$route==='calculations'?'GET':'POST','HTTPS'=>'on','CONTENT_TYPE'=>'application/json',
        'HTTP_AUTHORIZATION'=>'Bearer '.$token['access_token']];
    $parsed=cms_mobile_request(sps_request_target('/api/v1/'.$route),$server,$route==='calculations'?null:json_encode($body,JSON_THROW_ON_ERROR));
    return cms_mobile_native($db,$parsed);
};
ck(cms_mobile_calculations_available($db),'Availability from selected providers');
ck(count($request('calculations',[],$read)['operations'])===3,'Scoped native calculation catalogue');
denied(fn()=> $request('calculate',$input,$read),'Read scope cannot compute');
denied(fn()=> $request('calculations',[],$execute),'Execute scope cannot read catalogue');
$result=$request('calculate',$input,$execute);
putenv('SKYBRIDGE_CALC_SITE_PARALLEL=1');
try {
    cms_calculation_execution_scope($db,1,fn()=> $request('calculate',$input,$execute));
    throw new LogicException('Native bypassed execution slot.');
} catch(CmsCalculationBusy $e) {ck(true,'Native shares synchronous capacity');}
finally {putenv('SKYBRIDGE_CALC_SITE_PARALLEL');}
$local=$tx(fn(PDO $db)=>cms_calculation_run($db,1,$op,1,$input['inputs']));
ck($result===$local,'Native and server use identical typed calculation service');
$submit=$input+['request_key'=>str_repeat('a',32),'execute_at'=>time()+120];
denied(fn()=> $request('runs',$submit,$read),'Read scope cannot submit');
$job=$request('runs',$submit,$both);
ck($job['state']==='queued'&&$request('runs',$submit,$both)===$job,'Scoped native write and idempotent retry');
$owned=$target+['job_id'=>$job['job_id']];
ck($request('runstatus',$owned,$read)===$job,'Owned job visible with read scope');
denied(fn()=> $request('runstatus',$owned,$other),'Foreign account cannot access job');
denied(fn()=> $request('runresults',$owned+['after'=>-1,'size'=>20],$other),'Foreign results denied');
denied(fn()=> $request('runcontrol',$owned+['revision'=>$job['revision'],'action'=>'pause'],$read),'Read cannot control');
$paused=$request('runcontrol',$owned+['revision'=>$job['revision'],'action'=>'pause'],$execute);
ck($paused['state']==='paused','Native pause uses scheduler');
$queued=$request('runcontrol',$owned+['revision'=>$paused['revision'],'action'=>'resume'],$both);
ck($queued['state']==='queued','Native resume uses scheduler');
$cancelled=$request('runcontrol',$owned+['revision'=>$queued['revision'],'action'=>'cancel'],$both);
ck($cancelled['state']==='cancelled'&&$request('runstatus',$owned,$read)===$cancelled,'Native cancellation and owned status');
denied(fn()=> $request('runcontrol',$owned+['revision'=>$cancelled['revision'],'action'=>'purge'],$read),'Read scope cannot purge');
$purged=$request('runcontrol',$owned+['revision'=>$cancelled['revision'],'action'=>'purge'],$execute);
ck($purged['state']==='purged'&&$request('runstatus',$owned,$read)===$purged&&$request('runs',$submit,$both)===$purged,'Native terminal cleanup and idempotent replay');
$ctx=CmsCoreApiContext::native($db,$origin,$both['access_token']);
denied(fn()=>cms_core_api_call('calculation.submit',$submit,$ctx,1),'Native cannot enter browser writer');
denied(fn()=>cms_mobile_calculation_write($db,$ctx,'scheduler.enqueue',[]),'No generic native writer');
denied(fn()=>cms_core_api_call($op,['degrees'=>'1'],$ctx,1),'Raw block API not externally granted');
$tx(fn(PDO $db)=>cms_native_revoke_token_inside($db,$client,$origin,$both['access_token'],time()));
denied(fn()=> $request('runs',$submit,$both),'Revoked grant cannot mutate');
ck($request('runstatus',$owned,$read)===$purged,'Other separately authorized grant remains valid');
ck(is_file(DR.'/data/temp/content-backup.lock'),'Real write barrier belongs to isolated fixture data');
echo "CALCULATION_NATIVE_FIXTURE=PASS checks=$n\n";
