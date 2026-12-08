<?php
// SPDX-License-Identifier: MIT
// Real module permissions, private archive and typed core dispatch; no live AI.
if(PHP_SAPI!=='cli') exit(2);
require __DIR__.'/astro-calculations-account.php';
require_once DR.'/system/ai/core-api.php';
$n=0;function evidence_check(bool $ok,string $why): void {global $n;if(!$ok)throw new LogicException($why);++$n;}
function evidence_deny(callable $run,string $why): void {
    try {$run();}catch(DomainException|InvalidArgumentException $e){evidence_check(true,$why);return;}
    throw new LogicException('Expected refusal: '.$why);
}
$state=static fn(bool $on)=>cms_query($db,"UPDATE core_records SET payload=? WHERE space='core' AND record_key='module-state.dat'",
    [json_encode(['astro-calculations'=>$on],JSON_THROW_ON_ERROR)]);
$state(true);$_COOKIE['__Host-cms_user']=$tokens[1];
$operation='module.astro-calculations.chart_evidence';
$facts=mod_astro_calculations__interpretation_facts($a);$projected=['facts'=>$facts];
$ref=['operation'=>$operation,'operation_version'=>1,'input'=>['chart_id'=>$one['id'],'revision'=>$one['revision']],
    'result_sha256'=>cms_calculation_digest($projected)];
$read=static fn(array $r)=>cms_core_api_call('evidence.read',$r,$context,1);
$out=$read($ref);
evidence_check($out===['operation'=>$operation,'operation_version'=>1,'result'=>$projected],'Exact projection from own chart');
$encoded=json_encode($out,JSON_THROW_ON_ERROR);
foreach(['local_time','latitude','longitude','chart_id','account_id','snapshot_sha256',$one['id'],'Fixture <script>','2024-10-27'] as $private)
    evidence_check(!str_contains($encoded,$private),'No private field '.$private);
$bad=$ref;$bad['input']['chart_id']=$two['id'];evidence_deny(fn()=> $read($bad),'Cannot read another chart');
$bad=$ref;$bad['input']['revision']++;evidence_deny(fn()=> $read($bad),'Stale revision');
$bad=$ref;$bad['result_sha256']=str_repeat('0',64);evidence_deny(fn()=> $read($bad),'Incorrect digest');
$bad=$ref;$bad['operation']='module.astro-calculations.interpretation_facts';evidence_deny(fn()=> $read($bad),'Unmarked export rejected');
$bad=$ref;$bad['input']['actor_id']=1;evidence_deny(fn()=> $read($bad),'Forged actor');
$bad=$ref;$bad['operation_version']=2;evidence_deny(fn()=> $read($bad),'Wrong version');
$_COOKIE['__Host-cms_user']=$tokens[2];evidence_deny(fn()=> $read($ref),'Other account cannot reuse receipt');
unset($_COOKIE['__Host-cms_user']);evidence_deny(fn()=> $read($ref),'Anonymous cannot read');
$_COOKIE['__Host-cms_user']=$tokens[1];
$state(false);evidence_deny(fn()=> $read($ref),'Disabled provider');$state(true);
cms_query($db,'DELETE FROM core_account_individual_permissions WHERE account_id=1 AND permission=?',['module.astro-calculations.interact']);
evidence_deny(fn()=> $read($ref),'Revoked permission');
cms_query($db,'INSERT INTO core_account_individual_permissions(account_id,permission) VALUES(1,?)',['module.astro-calculations.interact']);
$pkg=cms_module_package('ai-chat');$task=$pkg['capabilities']['ai']['tasks']['private-chat'];
$all=cms_ai_task_operation_contracts($task,$pkg['api_operations'],cms_ai_task_definitions($pkg),'ai-chat');
$contracts=cms_ai_read_scope($all,['evidence.read']);
$node=['operation'=>'evidence.read','version'=>1,'input'=>[]];
evidence_check(cms_ai_core_nodes(['selected'=>$node],$contracts,null,$ref)['selected']['input']===cms_selected_evidence_ref($ref),
    'Server inserts selected receipt');
evidence_deny(fn()=>cms_ai_core_nodes(['selected'=>$node],$contracts),'Missing explicit selection');
evidence_deny(fn()=>cms_ai_core_nodes(['selected'=>$node],cms_ai_read_scope($all,[]),null,$ref),'Missing consent');
evidence_deny(fn()=>cms_ai_core_nodes(['selected'=>array_replace($node,['input'=>$ref])],$contracts,null,$ref),'Model cannot supply selector');
evidence_deny(fn()=>cms_ai_core_nodes(['selected'=>$node,'again'=>$node],$contracts,null,$ref),'No repeated evidence');
evidence_deny(fn()=>cms_ai_core_nodes(['selected'=>$node+['bindings'=>['input'=>['request'=>'x','field'=>'result']]]],$contracts,null,$ref),'No selector binding');
$calls=[];$answer=cms_ai_core_dialogue([['role'=>'system','content'=>'fixture'],['role'=>'user','content'=>'Explain the selected facts']],
    $contracts,static function(array $messages)use(&$calls,$node):string {
        $calls[]=$messages;
        return count($calls)===1?json_encode(['requests'=>['selected'=>$node]],JSON_THROW_ON_ERROR):'{"answer":"Fixture explanation"}';
    },static function(array $requests)use($contracts,$ref,$context):array {
        $nodes=cms_ai_core_nodes($requests,$contracts,null,$ref);
        $run=cms_core_api_read_jobs(['fixture'=>$nodes],$context);
        return ['results'=>$run['results']['fixture']];
    },static function():void {},null,$ref);
evidence_check($answer==='{"answer":"Fixture explanation"}'&&count($calls)===2,'Provider-neutral dialogue');
foreach([$one['id'],$ref['result_sha256'],'chart_id'] as $private)
    evidence_check(!str_contains(json_encode($calls,JSON_THROW_ON_ERROR),$private),'Receipt remains server-side');
evidence_check(str_contains($calls[1][count($calls[1])-1]['content'],'operation_results'),'Projected result delivered');
$packages=cms_module_discovery()['packages'];$catalog=cms_selected_evidence_catalogue($packages);
evidence_check(isset($catalog[$operation])&&cms_ai_evidence_grant_catalogue($task)===$catalog,'Owner approval catalogue');
$packages['astro-calculations']['version']='0.1.0-dev.999';
evidence_check(cms_selected_evidence_catalogue($packages)!==$catalog,'Package version changes reviewed catalogue');
evidence_deny(fn()=>cms_module_api_assert_caller('evidence.read',DR.'/modules/ai-chat/actions.php'),'Direct module bypass denied');
foreach(['positions','aspects'] as $kind) {
    $visual=mod_astro_calculations__visual_evidence($facts,$kind);
    $visualRef=['operation'=>'module.astro-calculations.chart_visual_evidence','operation_version'=>1,
        'input'=>['chart_id'=>$one['id'],'revision'=>$one['revision'],'kind'=>$kind],
        'result_sha256'=>cms_calculation_digest($visual)];
    $v=$read($visualRef)['result'];
    evidence_check($v===$visual&&count($v['dataset']['rows'])===count($facts[$kind]),'Same selected visual dataset via broker');
    evidence_check($v['dataset_sha256']===hash('sha256',cms_visualizer_dataset_bytes($v['dataset'])),'Exact neutral data receipt');
    evidence_check(array_column($v['dataset']['columns'],'id')===($kind==='positions'?
        ['body','sign','house','retrograde','nakshatra','pada','navamsa']:['a','b','aspect','orb','phase']),
        'Reviewed exact display columns');
    $rawVisual=json_encode($v,JSON_THROW_ON_ERROR);
    foreach(['latitude','longitude','local_time','chart_id','snapshot_sha256',$one['id']] as $private)
        evidence_check(!str_contains($rawVisual,$private),'No hidden field in visual projection: '.$private);
    $forged=$visualRef;$forged['input']['chart_id']=$two['id'];evidence_deny(fn()=> $read($forged),'Foreign visual data');
    $forged=$visualRef;$forged['input']['kind']=$kind==='positions'?'aspects':'positions';evidence_deny(fn()=> $read($forged),'Receipt cannot select another table');
    $forged=$visualRef;$forged['input']['kind']='raw-chart';evidence_deny(fn()=> $read($forged),'Unreviewed source table rejected');
    evidence_check(cms_ai_core_nodes(['selected'=>$node],$contracts,null,$visualRef)['selected']['input']===cms_selected_evidence_ref($visualRef),'Same selected-source AI gateway');
}
echo "ASTRO_AI_SELECTED_EVIDENCE=PASS checks=$n\n";
