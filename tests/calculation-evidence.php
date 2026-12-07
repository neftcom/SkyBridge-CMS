<?php
// SPDX-License-Identifier: MIT
// Native PDO fixture, no real site, external model, keys or network.
if(PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/calculation-fixture.php';
$source=calculation_fixture_source();define('HTTPS',true);
require $source.'/system/core/calculation-evidence.php';
require_once $source.'/system/install-site.php';
$n=0;function ev_check(bool $ok,string $why): void {global $n;if(!$ok)throw new LogicException($why);++$n;}
function ev_deny(callable $fn,string $why): void {
    try {$fn();}catch(DomainException|InvalidArgumentException $e){ev_check(true,$why);return;}
    throw new LogicException('Expected denial: '.$why);
}
$db=cms_db_connect(':memory:');cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$tx=static fn(callable $fn)=>cms_transaction($db,$fn);
$now=time()-100;$origin='https://evidence.example.test';$GLOBALS['cms_host']=['origin'=>$origin,'primary'=>true];
foreach([1,2] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,?)',
    [$i,'actor'.$i,'actor'.$i.'@example.test','fixture-password',$now]);
$plan=sps_install_choice(['mode'=>'manual','blocks'=>['geometry']]);$tx(fn(PDO $db)=>sps_install_components_inside($db,$plan,$origin));
$op='block.geometry.normalize';$job=$tx(fn(PDO $db)=>cms_calculation_submit_inside($db,1,$op,1,
    [['degrees'=>'-30'],['degrees'=>'180']],str_repeat('a',32),$now+1,$now));
$id=$job['job_id'];$ref=['operation'=>$op,'operation_version'=>1,'job_id'=>$id,'revision'=>$job['revision'],
    'position'=>0,'result_sha256'=>str_repeat('b',64)];
$read=static fn(int $actor,array $ref)=>$tx(fn(PDO $db)=>cms_calculation_evidence($db,$actor,$ref));
ev_deny(fn()=> $read(1,$ref),'Queued result denied');
$claim=$tx(fn(PDO $db)=>cms_scheduler_claim($db,time(),60));
ev_check(cms_scheduler_run_claim($db,$id,$claim['lease_token'])==='completed','Complete run');
$page=$tx(fn(PDO $db)=>cms_calculation_results($db,1,$id,$op,1,-1,2));$ref['revision']=$page['run']['revision'];
$ref['result_sha256']=$page['items'][0]['sha256'];
$out=$read(1,$ref);
ev_check($out['result']===$page['items'][0]['result']&&$out['units']==='degrees'&&$out['result_sha256']===$ref['result_sha256'],
    'Exact saved value and historical conventions');
ev_check(!array_intersect_key($out,array_fill_keys(['input','input_json','input_sha256','job_id','actor_id','provenance'],true)),
    'No original input or private run metadata');
ev_deny(fn()=> $read(2,$ref),'Foreign account denied');
foreach(['revision'=>1,'position'=>1,'result_sha256'=>str_repeat('0',64),'operation_version'=>2,'job_id'=>str_repeat('0',32)] as $k=>$v)
    ev_deny(fn()=> $read(1,array_replace($ref,[$k=>$v])),'Changed '.$k);
$secret=str_repeat('a',64);
cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',
    [hash('sha256',$secret),1,$origin,time()+600]);
$_COOKIE['__Host-cms_user']=$secret;
$ctx=CmsCoreApiContext::session($db,$origin);
ev_check(cms_core_api_call('calculation.evidence',$ref,$ctx,1)===$out,'Same typed account API');
ev_deny(fn()=>cms_core_api_call('calculation.evidence',$ref,CmsCoreApiContext::anonymous($origin),1),'Anonymous API denied');
cms_query($db,'UPDATE core_calculation_items SET result_sha256=? WHERE job_id=? AND position=0',[str_repeat('0',64),$id]);
ev_deny(fn()=> $read(1,$ref),'Corrupted digest denied');
cms_query($db,'UPDATE core_calculation_items SET result_sha256=? WHERE job_id=? AND position=0',[$ref['result_sha256'],$id]);
$purged=$tx(fn(PDO $db)=>cms_calculation_control_inside($db,1,$id,$op,1,$ref['revision'],'purge',time()));
ev_deny(fn()=> $read(1,array_replace($ref,['revision'=>$purged['revision']])),'Purged result denied');
echo "CALCULATION_EVIDENCE_FIXTURE=PASS checks=$n\n";
