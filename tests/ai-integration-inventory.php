<?php
// SPDX-License-Identifier: MIT
// Full-distribution source acceptance. No site DB, secrets, inference or
// permission changes. The live provider/browser matrix is a separate gate.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
function ai_inventory_check(bool $ok,string $why): void {
    if(!$ok) throw new LogicException($why);
}
function ai_inventory_reject(callable $run,string $why): void {
    try {$run();} catch(InvalidArgumentException|DomainException $e) {return;}
    throw new LogicException($why);
}
$packages=cms_module_installation_packages();
$services=cms_core_services();
$definitions=cms_core_api_definitions();
$moduleRows=[];$serviceRows=[];$tasks=0;$references=0;$actual=[];
foreach($services as $id=>$label)
    $serviceRows[$id]=['operations'=>0,'ai_eligible'=>0,'ai_declared'=>[]];
foreach($definitions as $op=>$d) {
    $id=$d['service'];
    $serviceRows[$id]??=['operations'=>0,'ai_eligible'=>0,'ai_declared'=>[]];
    ++$serviceRows[$id]['operations'];
    $public=($d['ai_public']??false)===true;
    $account=($d['ai_account']??false)===true;
    $licensed=($d['ai_licensed']??false)===true;
    if(!$public&&!$account&&!$licensed) continue;
    ai_inventory_check((int)$public+(int)$account+(int)$licensed===1&&
        $d['effect']==='read'&&!isset($d['transport']),'Incompatible AI flags: '.$op);
    ai_inventory_check($public?($d['access']==='public'&&!isset($d['module_owner'])):
        ($d['access']==='account'&&($licensed===isset($d['module_owner']))),'AI authority mismatch: '.$op);
    ++$serviceRows[$id]['ai_eligible'];
}
foreach($packages as $id=>$p) {
    $decl=$p['capabilities']['ai']['tasks']??[];
    $row=['tasks'=>[],'uses_ai'=>in_array('ai',$p['uses']??[],true)];
    ai_inventory_check(!$decl||$row['uses_ai'],'AI capability without common AI service: '.$id);
    foreach($decl as $task=>$spec) {
        ++$tasks;
        $defs=cms_ai_task_definitions($p);
        $ops=cms_ai_task_operation_contracts($spec,$p['api_operations']??[],$defs,$id);
        $wanted=$spec['operations']??[];
        ai_inventory_check(array_keys($ops)===array_keys($wanted),'Task contract differs: '.$id.'/'.$task);
        $default=cms_ai_read_scope($ops,[]);
        $delegated=[];
        foreach($ops as $op=>$c) {
            ++$references;$actual[$op]=true;
            $d=$definitions[$op]??throw new LogicException('Missing dispatcher operation: '.$op);
            ai_inventory_check($d['version']===$c['version']&&$d['effect']==='read'&&!isset($d['transport']),
                'Dispatcher/AI contract differs: '.$op);
            ai_inventory_check(!array_diff(array_keys($c),['version','description','fields','required','result','scope']),
                'Internal contract field exposed: '.$op);
            $scoped=($c['scope']??null)==='account';
            ai_inventory_check(isset($default[$op])!==$scoped,'Default scope mismatch: '.$op);
            if($scoped) {
                $delegated[]=$op;
                ai_inventory_check(isset(cms_ai_read_scope($ops,[$op])[$op]),'Single delegated scope unavailable: '.$op);
            } else ai_inventory_reject(fn()=>cms_ai_read_scope($ops,[$op]),'Public op accepted as delegated: '.$op);
            $bad=$spec;$bad['operations'][$op]=$c['version']+1;
            ai_inventory_reject(fn()=>cms_ai_task_operation_contracts($bad,$p['api_operations']??[],$defs,$id),
                'Wrong version accepted: '.$op);
            if(isset($d['module_owner'])) {
                ai_inventory_check($d['module_owner']===$id,'Foreign module export: '.$op);
                ai_inventory_reject(fn()=>cms_ai_task_operation_contracts($spec,$p['api_operations']??[],$defs,'unrelated-package'),
                    'Foreign owner accepted: '.$op);
            }
            $serviceRows[$d['service']]['ai_declared'][]=$id.'/'.$task.'/'.$op;
        }
        ai_inventory_check(array_keys(cms_ai_read_scope($ops,$delegated))===array_keys($ops),
            'Explicit complete delegation differs: '.$id.'/'.$task);
        ai_inventory_reject(fn()=>cms_ai_read_scope($ops,['not.a.reviewed.operation']),
            'Unknown scope accepted: '.$id.'/'.$task);
        $row['tasks'][$task]=['data'=>$spec['data'],'default_reads'=>array_keys($default),
            'explicit_account_reads'=>$delegated];
    }
    $moduleRows[$id]=$row;
}
$chat=$moduleRows['ai-chat']['tasks']['private-chat']??null;
ai_inventory_check($chat!==null,'Private structure dialogue task absent');
$required=['calculation.evidence','content.placement.read','content.placements.catalog','evidence.read','scheduler.metadata','structures.catalog'];
ai_inventory_check($chat['explicit_account_reads']===$required&&
    $chat['default_reads']===['public_addresses.page','search.evidence'],'Private chat access boundary changed; review explicitly');
foreach(['mixed-chat','guest-chat'] as $task) {
    $r=$moduleRows['ai-chat']['tasks'][$task]??null;
    ai_inventory_check($r!==null&&$r['default_reads']===[]&&$r['explicit_account_reads']===[],
        'Guest or mixed dialogue inherited account tools');
}
foreach(cms_core_service_blocks() as $id=>$block)
    ai_inventory_check(($serviceRows[$id]['ai_eligible']??0)===0,'Technical block granted direct AI execution: '.$id);
$evidence=cms_selected_evidence_catalogue($packages);
foreach($evidence as $name=>$r) {
    $core=($r['source']??null)==='core';
    $def=$core?(cms_selected_evidence_core_sources()[$name]??null):($definitions[$name]??null);
    ai_inventory_check($def!==null&&$def['access']==='account'&&$def['effect']==='read'&&
        ($core?!isset($definitions[$name]):isset($def['module_owner']))&&
        !array_intersect_key($def,array_fill_keys(['ai_licensed','ai_public','ai_account'],true)),
        'Reviewed selected source is not a direct AI tool: '.$name);
    ai_inventory_check(!isset($actual[$name]),'Selected module source exposed directly: '.$name);
}
ksort($moduleRows,SORT_STRING);ksort($serviceRows,SORT_STRING);
echo json_encode(['state'=>'source-contracts-only','packages'=>count($packages),'tasks'=>$tasks,
    'unique_declared_operations'=>count($actual),'task_operation_references'=>$references,
    'package_inventory'=>$moduleRows,'service_inventory'=>$serviceRows,'selected_evidence_sources'=>array_keys($evidence),
    'live_provider'=>'NOT_RUN','live_browser'=>'NOT_RUN'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT),PHP_EOL;
echo "AI_INTEGRATION_INVENTORY=PASS\n";
