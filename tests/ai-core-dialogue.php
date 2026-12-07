<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/ai/core-api.php';
$n=0;function ck(bool $ok): void {global $n;if (!$ok) throw new LogicException('AI core dialogue check '.($n+1));++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException|LogicException|JsonException $e){ck(true);return;}throw new RuntimeException('Expected AI tool rejection.');}
$p=cms_module_package('ai-chat');$tasks=$p['capabilities']['ai']['tasks'];$decl=$tasks['private-chat'];$definitions=cms_core_builtin_api_definitions();
$all=cms_ai_task_operation_contracts($decl,$p['api_operations'],$definitions);
$contracts=cms_ai_read_scope($all,[]);
ck(array_keys($all)===['calculation.evidence','content.placement.read','content.placements.catalog','evidence.read','public_addresses.page','scheduler.metadata','search.evidence','structures.catalog']);
ck(array_keys(cms_ai_read_scope($all,['content.placements.catalog','content.placement.read']))===['content.placement.read','content.placements.catalog','public_addresses.page','search.evidence']);
$receipt=['operation'=>'block.geometry.normalize','operation_version'=>1,'job_id'=>str_repeat('a',32),
    'revision'=>2,'position'=>0,'result_sha256'=>str_repeat('b',64)];
$evidence=['operation'=>'calculation.evidence','version'=>1,'input'=>$receipt];
$selected=cms_ai_read_scope($all,['calculation.evidence']);
reject(fn()=>cms_ai_core_nodes(['result'=>$evidence],$contracts));
reject(fn()=>cms_ai_core_nodes(['result'=>$evidence],$selected));
ck(cms_ai_core_nodes(['result'=>$evidence],$selected,$receipt)['result']['input']===$receipt);
foreach(['job_id'=>str_repeat('c',32),'revision'=>3,'position'=>1,'result_sha256'=>str_repeat('c',64)] as $key=>$value)
    reject(fn()=>cms_ai_core_nodes(['result'=>array_replace($evidence,['input'=>array_replace($receipt,[$key=>$value])])],$selected,$receipt));
reject(fn()=>cms_ai_core_nodes(['a'=>$evidence,'b'=>$evidence],$selected,$receipt));
reject(fn()=>cms_ai_core_nodes(['result'=>$evidence+['bindings'=>['position'=>['request'=>'x','field'=>'position']]]],$selected,$receipt));
$moduleContracts=cms_ai_read_scope($all,['evidence.read']);
$moduleRequest=['operation'=>'evidence.read','version'=>1,'input'=>[]];
reject(fn()=>cms_ai_core_nodes(['result'=>$moduleRequest],$contracts));
reject(fn()=>cms_ai_core_nodes(['result'=>$moduleRequest],$moduleContracts));
$unreviewed=['operation'=>'module.avatars.image','operation_version'=>1,
    'input'=>['gender'=>'','birthday'=>''],'result_sha256'=>str_repeat('a',64)];
reject(fn()=>cms_ai_core_nodes(['result'=>$moduleRequest],$moduleContracts,null,$unreviewed));
$coreRef=['operation'=>'workspace.file_text','operation_version'=>1,
    'input'=>['workspace_id'=>str_repeat('a',32),'node_id'=>str_repeat('b',32),'node_revision'=>1,'version'=>1,'sha256'=>str_repeat('c',64)],
    'result_sha256'=>str_repeat('d',64)];
ck(cms_ai_core_nodes(['selected'=>$moduleRequest],$moduleContracts,null,$coreRef)['selected']['input']===cms_selected_evidence_ref($coreRef));
reject(fn()=>cms_ai_core_nodes(['selected'=>array_replace($moduleRequest,['input'=>$coreRef])],$moduleContracts,null,$coreRef));
reject(fn()=>cms_ai_core_nodes(['selected'=>['operation'=>'workspace.file_text','version'=>1,'input'=>$coreRef['input']]],$moduleContracts,null,$coreRef));
$material=['operation'=>'content.placement.read','version'=>1,'input'=>['block_id'=>1,'revision'=>1,'number'=>1,'size'=>20]];
reject(fn()=>cms_ai_core_nodes(['material'=>$material],$contracts));
reject(fn()=>cms_ai_core_nodes(['material'=>$material],cms_ai_read_scope($all,['content.placements.catalog'])));
ck(cms_ai_core_nodes(['material'=>$material],cms_ai_read_scope($all,['content.placement.read']))['material']['operation']==='content.placement.read');
ck(array_keys(cms_ai_read_scope($all,['structures.catalog']))===['public_addresses.page','search.evidence','structures.catalog']);
ck(array_keys(cms_ai_read_scope($all,['scheduler.metadata']))===['public_addresses.page','scheduler.metadata','search.evidence']);
foreach([['structures.catalog','structures.catalog'],['search.evidence'],['scheduler.list'],[1],['x'=>'structures.catalog']] as $bad) reject(fn()=>cms_ai_read_scope($all,$bad));
reject(fn()=>cms_ai_task_operation_contracts(array_replace($decl,['data'=>'public-source']),$p['api_operations'],$definitions));
ck(cms_ai_core_nodes(['site'=>['operation'=>'structures.catalog','version'=>1,'input'=>[]]],cms_ai_read_scope($all,['structures.catalog']))===['site'=>['operation'=>'structures.catalog','input'=>[]]]);
ck(array_keys($contracts)===['public_addresses.page','search.evidence']);
ck(cms_ai_task_operation_contracts($tasks['mixed-chat'],$p['api_operations'],$definitions)===[]);
ck(cms_ai_task_operation_contracts($tasks['guest-chat'],$p['api_operations'],$definitions)===[]);
foreach($contracts as $contract) ck(array_keys($contract)===['version','description','required','fields','result']);
foreach(['calculation.run','calculation.results','calculation.status','calculation.export','selection.query','scheduler.list','types.rules.write','content.publish','module.placement.render','module.sitemap.xml','system.exec'] as $name)
    reject(fn()=>cms_ai_task_operation_contracts(array_replace($decl,['operations'=>[$name=>1]]),[$name=>1],$definitions));
reject(fn()=>cms_ai_task_operation_contracts($decl,[],$definitions));
reject(fn()=>cms_ai_task_operation_contracts(array_replace($decl,['operations'=>['search.evidence'=>2]]),['search.evidence'=>2],$definitions));
$invalid=$definitions;$invalid['search.evidence']['ai_public']=false;
reject(fn()=>cms_ai_task_operation_contracts($decl,$p['api_operations'],$invalid));
$invalid=$definitions;$invalid['search.evidence']['module_owner']='ai-chat';
reject(fn()=>cms_ai_task_operation_contracts($decl,$p['api_operations'],$invalid));
// Licensed AI operations belong to the same module and require explicit
// account delegation, never public or cross-module tool discovery.
$library=cms_module_package('text-library');$lt=$library['capabilities']['ai']['tasks']['library-research'];
$ld=cms_ai_task_definitions($library);$lc=cms_ai_task_operation_contracts($lt,$library['api_operations'],$ld,'text-library');
ck(count($lc)===4&&cms_ai_read_scope($lc,[])===[]);
ck(count(cms_ai_read_scope($lc,array_keys($lt['operations'])))===4);
reject(fn()=>cms_ai_task_operation_contracts($lt,$library['api_operations'],$ld,'ai-chat'));
reject(fn()=>cms_ai_task_operation_contracts(array_replace($lt,['data'=>'private-own']),$library['api_operations'],$ld,'text-library'));
$ld2=$ld;$ld2['module.text-library.research_read']['ai_licensed']=false;
reject(fn()=>cms_ai_task_operation_contracts($lt,$library['api_operations'],$ld2,'text-library'));
$foreign=['data'=>'licensed-source','operations'=>['search.evidence'=>1]];
reject(fn()=>cms_ai_task_operation_contracts($foreign,['search.evidence'=>1],$ld,'text-library'));
$old=$decl;unset($old['operations']);ck(cms_ai_declaration_hash('ai-chat','private-chat',$old)!==cms_ai_declaration_hash('ai-chat','private-chat',$decl));
$node=['operation'=>'search.evidence','version'=>1,'input'=>['question'=>'***']];$requests=['lookup'=>$node];
ck(cms_ai_core_nodes($requests,$contracts)===['lookup'=>['operation'=>'search.evidence','input'=>['question'=>'***']]]);
foreach([array_replace($node,['version'=>2]),array_replace($node,['version'=>'1']),array_replace($node,['operation'=>'structures.catalog']),$node+['actor'=>1],$node+['origin'=>'https://other.test'],array_replace($node,['input'=>['question'=>'x','actor'=>1]]),array_replace($node,['input'=>['question'=>1]])] as $bad)
    reject(fn()=>cms_ai_core_nodes(['lookup'=>$bad],$contracts));
reject(fn()=>cms_ai_core_nodes([],$contracts));
reject(fn()=>cms_ai_core_nodes(['lookup'=>array_replace($node,['input'=>[],'bindings'=>['question'=>['request'=>'lookup','field'=>'sources']]])],$contracts));
$messages=[['role'=>'system','content'=>'fixture contract'],['role'=>'user','content'=>'private user message']];
$planned=json_encode(['requests'=>$requests],JSON_THROW_ON_ERROR);$calls=[];$reads=0;$guardCount=0;$live=true;$responses=[];
$model=static function(array $input) use(&$calls,&$responses): string {$calls[]=$input;return array_shift($responses);};
$guard=static function() use(&$guardCount,&$live): void {++$guardCount;if (!$live) throw new DomainException('Revoked');};
$read=static function(array $input) use(&$reads,$contracts): array {
    ++$reads;$nodes=cms_ai_core_nodes($input,$contracts);
    // Real public dispatcher and graph, without a site database or HTTP.
    $plan=cms_core_api_read_jobs(['fixture'=>$nodes],CmsCoreApiContext::anonymous('https://example.test'));
    if (isset($plan['failed']['fixture'])) throw $plan['failed']['fixture'];
    return ['execution_id'=>str_repeat('a',32),'results'=>$plan['results']['fixture']];
};
$run=static fn()=>cms_ai_core_dialogue($messages,$contracts,$model,$read,$guard);
$responses=['{"answer":"ordinary"}'];ck($run()==='{"answer":"ordinary"}'&&count($calls)===1&&$reads===0);
ck(str_contains($calls[0][0]['content'],'SERVER-SUPPLIED READ OPERATIONS')&&!str_contains($calls[0][0]['content'],'batch_handler'));
$responses=[$planned,'{"answer":"from public evidence"}'];$calls=[];ck($run()==='{"answer":"from public evidence"}'&&count($calls)===2&&$reads===1);
ck($calls[1][1]===$messages[1]&&$calls[1][2]['role']==='assistant'&&$calls[1][2]['content']===$planned);
ck(json_decode($calls[1][3]['content'],true,16,JSON_THROW_ON_ERROR)===['operation_results'=>['lookup'=>['sources'=>[]]]]);
ck(str_contains($calls[1][0]['content'],'READ PLAN COMPLETED'));
foreach(['{"answer":1}','{"answer":"x","requests":{}}','{"requests":[]}','{"requests":{"lookup":{"operation":"content.publish","version":1,"input":{}}}}','{"requests":{"lookup":{"operation":"search.evidence","version":2,"input":{"question":"x"}}}}','{"requests":{"lookup":{"operation":"search.evidence","version":1,"input":{"question":"x","sql":"secret"}}}}','[]','not JSON'] as $bad) {
    $responses=[$bad];$before=$reads;reject($run);ck($reads===$before);
}
$responses=[$planned,$planned];reject($run); // Version-one protocol has one read graph, then final answer.
$live=false;$before=count($calls);reject($run);ck(count($calls)===$before);$live=true;
$before=$reads;$revokeModel=static function() use(&$live,$planned){$live=false;return $planned;};
reject(fn()=>cms_ai_core_dialogue($messages,$contracts,$revokeModel,$read,$guard));ck($reads===$before);$live=true;
$before=count($calls);$responses=[$planned];$revokeRead=static function(array $input) use(&$live,$read){$result=$read($input);$live=false;return $result;};
reject(fn()=>cms_ai_core_dialogue($messages,$contracts,$model,$revokeRead,$guard));ck(count($calls)===$before+1);$live=true;
reject(fn()=>cms_ai_core_tools('ai-chat','private-chat',str_repeat('a',64))); // Caller is outside owner package.
ck($guardCount>0);
echo "PASS: $n AI operation declaration, graph validation, public dispatch, dialogue and revocation checks.\n";
