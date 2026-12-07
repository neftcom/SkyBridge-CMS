<?php
// SPDX-License-Identifier: MIT
// Native domain/ACL fixture for selected core sources, no external model.
if(PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/calculation-fixture.php';
$source=calculation_fixture_source();define('HTTPS',true);
require $source.'/system/core/api.php';
require_once $source.'/system/core/evidence-sources.php';
require_once $source.'/system/core/workspaces.php';
require_once $source.'/system/core/content-management.php';
require_once $source.'/system/install-site.php';
require_once $source.'/system/ai/core-api.php';
$n=0;function se_check(bool $ok,string $why): void {global $n;if(!$ok)throw new LogicException($why);++$n;}
function se_deny(callable $run,string $why): void {
    try {$run();}catch(DomainException|InvalidArgumentException $e){se_check(true,$why);return;}
    throw new LogicException('Expected refusal: '.$why);
}
$db=cms_db_connect(':memory:');cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
cms_access_initialize($db);
$tx=static fn(callable $fn)=>cms_transaction($db,$fn);
$origin='https://selected.example.test';$GLOBALS['cms_host']=['origin'=>$origin,'primary'=>true];
$tokens=[];
foreach([1,2] as $i) {
    cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,?)',
        [$i,'actor'.$i,'actor'.$i.'@example.test','fixture-password',time()]);
    $tokens[$i]=str_repeat((string)$i,64);
    cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',
        [hash('sha256',$tokens[$i]),$i,$origin,time()+600]);
    cms_query($db,"INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES('site',?,'members')",[$i]);
}
cms_query($db,"INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('site','','member','files.upload')");
cms_query($db,"UPDATE core_group_records SET quota_bytes=4194304 WHERE kind='site' AND group_id='members'");
$plan=sps_install_choice(['mode'=>'manual','blocks'=>['geometry']]);$tx(fn(PDO $db)=>sps_install_components_inside($db,$plan,$origin));
$_COOKIE['__Host-cms_user']=$tokens[1];$ctx=CmsCoreApiContext::session($db,$origin);
$read=static fn(array $ref)=>cms_core_api_call('evidence.read',$ref,$ctx,1);
$body="Fixture selected text.\n<test>Not executable.</test>";
$stream=cms_workspace_text_stream($body);
try {$file=$tx(fn(PDO $db)=>cms_workspace_insert_node_inside($db,1,'',1,'','fixture.txt','file',$stream,'text/plain'));}
finally {fclose($stream);}
$space=$file['workspace_id'];$node=$file['node_id'];
$meta=cms_workspace_metadata($db,1,$space,$node);$input=cms_selected_file_input($meta);
$result=$tx(fn(PDO $db)=>cms_selected_file_read($db,1,$input));
$ref=cms_selected_evidence_receipt('workspace.file_text',1,$input,$result);
se_check($read($ref)===['operation'=>'workspace.file_text','operation_version'=>1,'result'=>['text'=>$body,'version'=>1]],'Exact owned text');
foreach(['workspace_id','node_id','node_revision','sha256','name'] as $k)
    se_check(!isset($result[$k]),'No storage metadata: '.$k);
se_deny(fn()=>cms_core_api_call('workspace.file_text',$input,$ctx,1),'Internal source not a public API');
$bad=$ref;$bad['result_sha256']=str_repeat('0',64);se_deny(fn()=> $read($bad),'Digest mismatch');
$bad=$ref;$bad['input']['node_revision']++;se_deny(fn()=> $read($bad),'Stale node');
$bad=$ref;$bad['input']['path']='/tmp/file';se_deny(fn()=> $read($bad),'No physical path');
$_COOKIE['__Host-cms_user']=$tokens[2];se_deny(fn()=> $read($ref),'Foreign account');
$_COOKIE['__Host-cms_user']=$tokens[1];
$tx(fn(PDO $db)=>cms_workspace_policy_write_inside($db,1,$space,$meta['workspace_revision'],$node,
    ['public_mask'=>0,'registered_mask'=>1,'grants'=>[]]));
$_COOKIE['__Host-cms_user']=$tokens[2];
se_check(cms_workspace_text($db,2,$space,$node)['text']===$body,'Ordinary shared read remains available');
se_deny(fn()=> $read($ref),'Shared read is not owner-only evidence permission');
$_COOKIE['__Host-cms_user']=$tokens[1];
$meta=cms_workspace_metadata($db,1,$space,$node);
$stream=cms_workspace_text_stream('changed');
try {$tx(fn(PDO $db)=>cms_workspace_save_inside($db,1,$space,$meta['workspace_revision'],$node,$meta['revision'],$stream,'text/plain'));}
finally {fclose($stream);}
se_deny(fn()=> $read($ref),'Replaced file cannot reuse old receipt');
$key=cms_content_type_save($db,['type_key'=>'selected-fixture','title'=>'Fixture schema','revision'=>0,'enabled'=>1]);
foreach([['visible','text',true,false],['secret','text',false,false],['old','text',true,true]] as [$field,$kind,$public,$archived]) {
    $post=['type_key'=>$key,'type_revision'=>cms_content_type($db,$key)['revision'],'field_key'=>$field,'title'=>$field,'field_type'=>$kind];
    if($public)$post['public']=1;if($archived)$post['archived']=1;
    cms_content_field_save($db,$post);
}
cms_query($db,"UPDATE core_content_access SET visibility='assigned' WHERE type_key=?",[$key]);
cms_query($db,"INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type',?,'account',?,'administrator')",[$key,1]);
$schema=['type_key'=>$key,'revision'=>(int)cms_content_type($db,$key)['revision']];
$projection=$tx(fn(PDO $db)=>cms_selected_type_read($db,1,$schema));
$schemaRef=cms_selected_evidence_receipt('structures.type_schema',1,$schema,$projection);
se_check($read($schemaRef)['result']===$projection&&array_column($projection['fields'],'key')===['visible'],'Only active public definitions');
$view=cms_core_api_call('content.management',['manage_type'=>$key],$ctx,1);
se_check($view['model']['ai_evidence']['receipt']===$schemaRef,'Constructor uses the same preview');
$_COOKIE['__Host-cms_user']=$tokens[2];se_deny(fn()=> $read($schemaRef),'Other type scope denied');
$_COOKIE['__Host-cms_user']=$tokens[1];
cms_query($db,"DELETE FROM core_scoped_role_assignments WHERE scope_kind='type' AND scope_key=?",[$key]);
se_deny(fn()=> $read($schemaRef),'Revoked settings access');
cms_query($db,"INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type',?,'account',?,'administrator')",[$key,1]);
cms_query($db,'UPDATE core_content_types SET revision=revision+1 WHERE type_key=?',[$key]);
se_deny(fn()=> $read($schemaRef),'Changed type revision');
unset($_COOKIE['__Host-cms_user']);
se_deny(fn()=>cms_core_api_call('evidence.read',$schemaRef,CmsCoreApiContext::anonymous($origin),1),'Anonymous denied');
$pkg=cms_module_package('ai-chat');$task=$pkg['capabilities']['ai']['tasks']['private-chat'];
$all=cms_ai_task_operation_contracts($task,$pkg['api_operations'],cms_ai_task_definitions($pkg),'ai-chat');
$contracts=cms_ai_read_scope($all,['evidence.read']);
$request=['operation'=>'evidence.read','version'=>1,'input'=>[]];
se_check(cms_ai_core_nodes(['selected'=>$request],$contracts,null,$schemaRef)['selected']['input']===cms_selected_evidence_ref($schemaRef),'Gateway binds exact core selection');
se_deny(fn()=>cms_ai_core_nodes(['selected'=>$request],$contracts),'Missing explicit receipt');
se_deny(fn()=>cms_ai_core_nodes(['selected'=>array_replace($request,['input'=>$schemaRef])],$contracts,null,$schemaRef),'Model cannot supply receipt');
se_deny(fn()=>cms_ai_core_nodes(['selected'=>$request,'extra'=>$request],$contracts,null,$schemaRef),'One selected source only');
$catalog=cms_selected_evidence_catalogue(cms_module_discovery()['packages']);
se_check(isset($catalog['workspace.file_text'],$catalog['structures.type_schema'])&&$catalog===cms_ai_evidence_grant_catalogue($task),'Reviewed source catalogue');

require_once $source.'/system/core/scheduler-analysis.php';
require_once $source.'/system/core/spatial-evidence.php';
$_COOKIE['__Host-cms_user']=$tokens[1];
$now=time()-100;
$circle='block.geometry.circle_points';
$first=$tx(fn(PDO $db)=>cms_calculation_submit_inside($db,1,$circle,1,
    [['angles'=>['0','90','180'],'radius'=>'2','center_x'=>'0','center_y'=>'0']],str_repeat('a',32),$now+1,$now));
$claim=$tx(fn(PDO $db)=>cms_scheduler_claim($db,time(),60));
se_check($claim['job_id']===$first['job_id']&&cms_scheduler_run_claim($db,$first['job_id'],$claim['lease_token'])==='completed','Geometry fixture completed');
$page=$tx(fn(PDO $db)=>cms_calculation_results($db,1,$first['job_id'],$circle,1,-1,1));
$first=$page['run'];
$second=$tx(fn(PDO $db)=>cms_calculation_submit_inside($db,1,'block.geometry.normalize',1,
    [['degrees'=>'90']],str_repeat('b',32),time()+600,time()));
$third=$tx(fn(PDO $db)=>cms_calculation_submit_inside($db,1,'block.geometry.normalize',1,
    [['degrees'=>'180']],str_repeat('c',32),time()+601,time()));
$taskRef=static fn(array $job):array=>['job_id'=>$job['job_id'],'revision'=>$job['revision']];
$graph=['tasks'=>array_map($taskRef,[$first,$second,$third]),'dependencies'=>[['before'=>0,'after'=>1],['before'=>1,'after'=>2]]];
$analysis=$tx(fn(PDO $db)=>cms_scheduler_analysis_read($db,1,$graph));
se_check($analysis['topological_order']===[0,1,2]&&$analysis['tasks'][1]['prerequisites_satisfied']&&
    $analysis['tasks'][2]['waiting_for']===[1]&&$analysis['tasks'][0]['recorded_items']===1,'Advisory graph and recorded result count');
se_check(!array_intersect_key($analysis['tasks'][0],array_fill_keys(['job_id','input_json','last_result_json','lease_token','request_key'],true)),'No payload or scheduler identifiers');
$graphRef=cms_selected_evidence_receipt('scheduler.task_analysis',1,$graph,$analysis);
se_check($read($graphRef)['result']===$analysis,'Exact graph broker receipt');
se_deny(fn()=>cms_core_api_call('scheduler.task_analysis',$graph,$ctx,1),'Graph source not public');
$cycle=$graph;$cycle['dependencies'][]=['before'=>2,'after'=>0];
se_deny(fn()=> $tx(fn(PDO $db)=>cms_scheduler_analysis_read($db,1,$cycle)),'Cycle rejected');
$duplicate=$graph;$duplicate['tasks'][1]=$duplicate['tasks'][0];
se_deny(fn()=> $tx(fn(PDO $db)=>cms_scheduler_analysis_read($db,1,$duplicate)),'Duplicate task rejected');
$_COOKIE['__Host-cms_user']=$tokens[2];se_deny(fn()=> $read($graphRef),'Foreign graph rejected');
$_COOKIE['__Host-cms_user']=$tokens[1];
$options=$tx(fn(PDO $db)=>cms_scheduler_analysis_candidates($db,1));
$refs=[];
foreach($options as $option) $refs[$option['receipt']['input']['tasks'][0]['job_id']]=cms_calculation_json($option['receipt']);
$merged=$tx(fn(PDO $db)=>cms_scheduler_analysis_merge($db,1,[$refs[$first['job_id']],$refs[$second['job_id']],$refs[$third['job_id']]],'1>2,2>3'));
se_check($merged===$graphRef,'Same graph from private composer receipts');
se_deny(fn()=> $tx(fn(PDO $db)=>cms_scheduler_analysis_merge($db,1,[$refs[$first['job_id']],$refs[$second['job_id']]],'1>2,2>1')),'Composer cycle');
$metadata=cms_core_api_call('scheduler.metadata',[],$ctx,1)['jobs'];
$legacy=cms_core_api_call('scheduler.list',[],$ctx,1)['jobs'];
se_check($metadata===array_map(static fn(array $row)=>array_diff_key($row,['last_result'=>true]),$legacy),'Metadata projection unchanged');
$calc=['operation'=>$circle,'operation_version'=>1,'job_id'=>$first['job_id'],'revision'=>$first['revision'],
    'position'=>0,'result_sha256'=>$page['items'][0]['sha256']];
$selection=['calculation'=>$calc,'columns'=>['y','x'],'rows'=>[0,2]];
$spatial=$tx(fn(PDO $db)=>cms_selected_spatial_read($db,1,$selection));
$spatialRef=cms_selected_evidence_receipt('calculation.spatial_points',1,$selection,$spatial);
$points=$page['items'][0]['result']['points'];
se_check($spatial['dataset']['rows']===[[$points[0]['y'],$points[0]['x']],[$points[2]['y'],$points[2]['x']]]&&
    $spatial['source_rows']===[0,2]&&$spatial['calculation_sha256']===$calc['result_sha256'],'Exact spatial rows and provenance');
se_check($read($spatialRef)['result']===$spatial,'Spatial broker read');
$bad=$selection;$bad['columns']=['latitude'];
se_deny(fn()=> $tx(fn(PDO $db)=>cms_selected_spatial_read($db,1,$bad)),'No free-form spatial fields');
$bad=$selection;$bad['rows']=[2,0];
se_deny(fn()=> $tx(fn(PDO $db)=>cms_selected_spatial_read($db,1,$bad)),'No reordered source rows');
$_COOKIE['__Host-cms_user']=$tokens[2];se_deny(fn()=> $read($spatialRef),'Foreign spatial receipt');
$_COOKIE['__Host-cms_user']=$tokens[1];

$spatialOptions=$tx(fn(PDO $db)=>cms_spatial_preview_candidates($db,1));
se_check(count($spatialOptions)===1&&$spatialOptions[0]['total']===3&&
    $spatialOptions[0]['dataset']['rows']===array_map(static fn(array $p)=>[$p['x'],$p['y']],$points),'Visible spatial preview');
$previewJson=cms_calculation_json($spatialOptions[0]['receipt']);
$subset=$tx(fn(PDO $db)=>cms_spatial_preview_select($db,1,$previewJson,'3,1'));
$subsetResult=$read($subset)['result'];
se_check($subsetResult['source_rows']===[0,2]&&$subsetResult['dataset']['rows']===[
    [$points[0]['x'],$points[0]['y']],[$points[2]['x'],$points[2]['y']]],'Only selected visible rows in source order');
se_deny(fn()=> $tx(fn(PDO $db)=>cms_spatial_preview_select($db,1,$previewJson,'4')),'Unseen row rejected');
se_deny(fn()=> $tx(fn(PDO $db)=>cms_spatial_preview_select($db,1,$previewJson,'1,1')),'Duplicate row rejected');
$badPreview=$spatialOptions[0]['receipt'];$badPreview['result_sha256']=str_repeat('0',64);
se_deny(fn()=> $tx(fn(PDO $db)=>cms_spatial_preview_select($db,1,cms_calculation_json($badPreview),'')),'Tampered preview rejected');
$_COOKIE['__Host-cms_user']=$tokens[2];
se_check($tx(fn(PDO $db)=>cms_spatial_preview_candidates($db,2))===[],'No foreign preview');
se_deny(fn()=> $tx(fn(PDO $db)=>cms_spatial_preview_select($db,2,$previewJson,'')),'Foreign preview rejected');
$_COOKIE['__Host-cms_user']=$tokens[1];

$tx(fn(PDO $db)=>cms_scheduler_control($db,1,$second['job_id'],$second['revision'],time(),'pause'));
se_deny(fn()=> $read($graphRef),'Changed scheduler revision invalidates graph');
se_deny(fn()=> $tx(fn(PDO $db)=>cms_scheduler_analysis_merge($db,1,[$refs[$second['job_id']]],'')),'Changed composer receipt');
$tx(fn(PDO $db)=>cms_calculation_control_inside($db,1,$first['job_id'],$circle,1,$first['revision'],'purge',time()));
se_deny(fn()=> $read($spatialRef),'Purged spatial receipt');
se_deny(fn()=> $tx(fn(PDO $db)=>cms_spatial_preview_select($db,1,$previewJson,'')),'Purged preview rejected');
echo "CORE_SELECTED_EVIDENCE=PASS checks=$n\n";
