<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/api.php';
$n=0;
function api_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function api_reject(callable $fn): void {try {$fn();} catch(InvalidArgumentException $e) {api_check(true,'rejected');return;}throw new LogicException('Invalid operation accepted.');}
$catalog=cms_core_api_catalog();
api_check(!isset($catalog['search.query']['handler']),'discovery excludes executable handler');
api_check(cms_core_api_requirements(['search'],['search.evidence'=>1])===['search.evidence'=>1],'compatible required operation');
foreach([['search.evidence'=>2],['search.evidence'=>'1'],['system.exec'=>1],['search.query'],null] as $required) api_reject(fn()=>cms_core_api_requirements(['search'],$required));
api_reject(fn()=>cms_core_api_requirements([],['search.evidence'=>1]));
api_check(array_keys($catalog)===['search.query','search.evidence','structures.catalog','content.management','types.rules.write','public_addresses.page','selection.query','placements.submission.write','content.placements.catalog','content.placement.read','content.placement.render','module.placement.render','navigation.group.render','scheduler.enqueue','scheduler.list','scheduler.metadata','scheduler.cancel','scheduler.pause','scheduler.resume','content.archive','content.publish','events.observe','calculation.catalog','calculation.run','calculation.status','calculation.results','calculation.submit','calculation.control','calculation.export','project.groups.mine','project.group.admin','project.group.create','project.group.metadata','project.role.save','project.role.delete','project.member.invite','project.member.reply','project.member.roles','project.member.remove','project.owner.offer','project.owner.reply','project.group.archive','project.group.restore','project.member.invite_login','project.member.leave','project.owner.cancel','project.group.detach','workspace.root','workspace.children','workspace.node.read','workspace.file.text','workspace.policy.read','workspace.folder.create','workspace.file.create_text','workspace.file.save_text','workspace.copy.destinations','workspace.node.copy','workspace.node.move','workspace.node.delete','workspace.node.restore','workspace.node.purge','workspace.policy.write','workspace.destinations','workspace.policy.audience','workspace.policy.grant','workspace.policy.grant_login','block.geometry.normalize','block.geometry.separation','block.geometry.circle_points','module.avatars.image','module.sitemap.xml','module.sitemap.links','module.sitemap.observations','module.sitemap.summary','module.text-library.browse','module.text-library.research_search','module.text-library.research_sections','module.text-library.research_read','module.text-library.research_catalog'],'canonical operation catalog');
foreach($catalog as $operation=>$contract) api_check(isset(cms_core_services()[$contract['service']])&&in_array($contract['access'],['public','viewer','account','owner'],true)&&in_array($contract['effect'],['read','write'],true)&&count($contract['result'])>0,'registered typed service');
foreach(['structures.catalog','content.management','scheduler.list','scheduler.metadata'] as $name) {
    try {cms_core_api_call($name,[]);throw new LogicException('Anonymous account operation accepted.');}
    catch(DomainException $e) {api_check(true,'account operation denies anonymous');}
}
api_reject(fn()=>cms_core_api_call('content.management',['manage_block'=>'1']));
api_reject(fn()=>cms_core_api_call('structures.catalog',['actor'=>1]));
api_reject(fn()=>cms_core_api_call('scheduler.metadata',['actor'=>1]));
api_check(!isset($catalog['scheduler.metadata']['result']['jobs']['$list']['last_result'])&&$catalog['scheduler.metadata']['ai_account']===true,'safe job metadata excludes results');
api_check(!cms_core_api_type([['title'=>'x','url'=>'https://example.test/','mask'=>1,'secret'=>'hidden']],$catalog['structures.catalog']['result']['structures']),'structure result rejects undeclared fields');
$material=['block_id'=>1,'revision'=>2,'number'=>1,'size'=>20];
api_check(cms_core_api_input('content.placement.read',$material)===$material,'typed placement read');
api_check($catalog['content.placement.read']['ai_account']===true&&$catalog['content.placements.catalog']['batch']===true,'declared account scope and shared catalog batch');
foreach(['actor'=>1,'config'=>[],'sql'=>'SELECT 1','origin'=>'https://other.test','moderating'=>true] as $key=>$value)
    api_reject(fn()=>cms_core_api_input('content.placement.read',$material+[$key=>$value]));
foreach(['content.placements.catalog'=>['number'=>1,'size'=>20],'content.placement.read'=>$material] as $name=>$input) {
    try {cms_core_api_call($name,$input);throw new LogicException('Anonymous material read accepted.');}
    catch(DomainException $e) {api_check(true,'material operation denies anonymous');}
}
$render=['block_id'=>1,'revision'=>2];
api_check(cms_core_api_input('content.placement.render',$render)===$render&&$catalog['content.placement.render']['transport']==='page_render','typed internal render operation');
api_reject(fn()=>cms_core_api_requirements(['content'],['content.placement.render'=>1]));
foreach([$render+['actor'=>1],$render+['config'=>[]],array_replace($render,['revision'=>0])] as $bad) api_reject(fn()=>cms_core_api_input('content.placement.render',$bad));
try {cms_core_api_call('content.placement.render',$render);throw new LogicException('Browser model exposed outside page context.');}
catch(DomainException $e) {api_check(true,'render-only operation denies ordinary API context');}
api_check(cms_core_api_input('module.placement.render',$render)===$render&&$catalog['module.placement.render']['transport']==='page_render','typed private module render');
api_reject(fn()=>cms_core_api_requirements(['modules'],['module.placement.render'=>1]));
api_reject(fn()=>cms_core_api_input('module.placement.render',$render+['module_id'=>'ai-chat']));
try {cms_core_api_call('module.placement.render',$render);throw new LogicException('Private model exposed outside page context.');}
catch(DomainException $e) {api_check(true,'private module render denies ordinary API context');}
$nav=['group'=>'gorizont'];
api_check(cms_core_api_input('navigation.group.render',$nav)===$nav&&$catalog['navigation.group.render']['transport']==='page_render','typed navigation render');
api_reject(fn()=>cms_core_api_requirements(['navigation'],['navigation.group.render'=>1]));
api_reject(fn()=>cms_core_api_input('navigation.group.render',$nav+['actor'=>1]));
api_reject(fn()=>cms_core_api_input('navigation.group.render',$nav+['theme'=>'other']));
try {cms_core_api_call('navigation.group.render',$nav);throw new LogicException('Navigation browser model exposed outside page context.');}
catch(DomainException $e) {api_check(true,'navigation render denies ordinary API context');}
$archive=['type_key'=>'forum','entry_id'=>'c-'.str_repeat('a',32),'revision'=>1];
api_check(cms_core_api_input('content.archive',$archive)===$archive&&$catalog['content.archive']['transport']==='background_db'&&!isset($catalog['content.archive']['authorize']),'registered private background operation');
api_reject(fn()=>cms_core_api_requirements(['content'],['content.archive'=>1]));
api_check(cms_core_api_requirements(['scheduler'],['scheduler.enqueue'=>1,'scheduler.list'=>1,'scheduler.cancel'=>1])===['scheduler.enqueue'=>1,'scheduler.list'=>1,'scheduler.cancel'=>1],'scheduler dependency contract');
try {cms_core_api_call('content.archive',$archive);throw new LogicException('Direct background write accepted.');}
catch(DomainException $e) {api_check(true,'direct background write denied');}
api_reject(fn()=>cms_core_api_read_many('content.archive',[$archive]));
api_check(cms_core_api_input('content.publish',$archive)===$archive&&$catalog['content.publish']['transport']==='background_db'&&!isset($catalog['content.publish']['authorize']),'private typed publication operation');
api_reject(fn()=>cms_core_api_requirements(['content'],['content.publish'=>1]));
api_reject(fn()=>cms_core_api_read_many('content.publish',[$archive]));
api_reject(fn()=>cms_core_api_input('content.publish',$archive+['actor'=>1]));
try {cms_core_api_call('content.publish',$archive);throw new LogicException('Direct publication accepted.');}
catch(DomainException $e) {api_check(true,'direct background publication denied');}
$enqueue=['operation'=>'content.archive','input'=>$archive,'execute_at'=>time()+60,'request_key'=>str_repeat('b',32)];
api_check(cms_core_api_input('scheduler.enqueue',$enqueue)===$enqueue,'typed enqueue envelope');
api_reject(fn()=>cms_core_api_input('scheduler.enqueue',$enqueue+['actor'=>1]));
$control=['job_id'=>str_repeat('c',32),'revision'=>1];
foreach(['scheduler.pause','scheduler.resume'] as $name) {
    api_check(cms_core_api_input($name,$control)===$control,'typed control');
    api_check(cms_core_api_requirements(['scheduler'],[$name=>1])===[$name=>1],'control dependency');
    api_reject(fn()=>cms_core_api_input($name,$control+['actor'=>1]));
    try {cms_core_api_call($name,$control);throw new LogicException('Anonymous control accepted.');}
    catch(DomainException $e) {api_check(true,'anonymous control denied');}
}
$avatar=['gender'=>'male','birthday'=>''];
api_check(cms_core_api_input('module.avatars.image',$avatar)===$avatar&&$catalog['module.avatars.image']['module_owner']==='avatars'&&$catalog['module.avatars.image']['batch']===true,'module operation in unified catalog');
api_reject(fn()=>cms_core_api_input('module.avatars.image',$avatar+['account_id'=>1]));
api_reject(fn()=>cms_core_api_input('module.avatars.image',['gender'=>1,'birthday'=>'']));
api_reject(fn()=>cms_core_api_call('module.avatars.image',$avatar,null,2));
api_check(cms_core_api_type([['title'=>'a'],['title'=>'b']],['$list'=>['title'=>'string']]),'typed list of records');
api_check(!cms_core_api_type([['title'=>'a','secret'=>'x']],['$list'=>['title'=>'string']]),'nested undeclared result denied');
api_check(!cms_core_api_type(['key'=>['title'=>'a']],['$list'=>['title'=>'string']]),'list cannot be associative');
$observe=['kind'=>'public.catalog.changed'];
api_check(cms_core_api_input('events.observe',$observe)===$observe&&$catalog['events.observe']['repeatable']===true,'repeatable internal projection');
api_reject(fn()=>cms_core_api_requirements(['events'],['events.observe'=>1]));
api_reject(fn()=>cms_core_api_read_many('events.observe',[$observe]));
try {cms_core_api_call('events.observe',$observe);throw new LogicException('Direct observation accepted.');}
catch(DomainException $e) {api_check(true,'background transport required');}
api_check(cms_core_api_input('scheduler.enqueue',$enqueue+['repeat_seconds'=>60])===$enqueue+['repeat_seconds'=>60],'typed recurrence option');
foreach([0,-1,'60',true] as $bad) api_reject(fn()=>cms_core_api_input('scheduler.enqueue',$enqueue+['repeat_seconds'=>$bad]));
$rules=['comments'=>1,'moderated'=>0,'allow_create'=>1,'submit_moderated'=>0];
$write=['type_key'=>'test','revision'=>1,'rules'=>$rules];
api_check(cms_core_api_input('types.rules.write',$write)===$write,'typed rule replacement');
api_check(cms_core_api_requirements(['content_types'],['types.rules.write'=>1])===['types.rules.write'=>1],'write dependency declares compatibility only');
foreach([array_replace($write,['revision'=>0]),array_replace($write,['revision'=>'1']),array_replace($write,['rules'=>$rules+['actor'=>1]]),array_replace($write,['rules'=>array_diff_key($rules,['comments'=>1])]),array_replace($write,['rules'=>array_replace($rules,['comments'=>'1'])]),$write+['actor'=>1],$write+['accept_entries'=>1]] as $bad) api_reject(fn()=>cms_core_api_input('types.rules.write',$bad));
$placement=['block_id'=>17,'revision'=>4,'accept_entries'=>1];
api_check(cms_core_api_input('placements.submission.write',$placement)===$placement,'typed placement write');
foreach([array_replace($placement,['block_id'=>0]),array_replace($placement,['revision'=>-1]),array_replace($placement,['accept_entries'=>true]),array_replace($placement,['accept_entries'=>2]),$placement+['type_key'=>'test']] as $bad) api_reject(fn()=>cms_core_api_input('placements.submission.write',$bad));
foreach(['types.rules.write'=>$write,'placements.submission.write'=>$placement] as $name=>$args) {
    try {cms_core_api_call($name,$args);throw new LogicException('Anonymous write accepted.');}
    catch(DomainException $e) {api_check(true,'anonymous write denied');}
}
api_check($catalog['public_addresses.page']['batch']===true&&!isset($catalog['public_addresses.page']['batch_handler']),'batch handler not exposed');
api_check($catalog['module.sitemap.xml']['module_owner']==='sitemap'&&$catalog['module.sitemap.xml']['access']==='public','Sitemap protocol belongs to an optional provider');
api_check($catalog['module.sitemap.observations']['access']==='owner'&&$catalog['module.sitemap.summary']['access']==='owner','private diagnostic observation contracts');
api_check(!isset($catalog['sitemap.page'])&&!isset(cms_core_services()['sitemap']),'retired sitemap service is not an alias');
api_check(cms_core_api_requirements(['public_addresses'],['public_addresses.page'=>1])===['public_addresses.page'=>1],'independent common address service');
api_check(cms_core_api_read_many('search.query',[['q'=>'***'],['q'=>'***']])===[cms_core_api_call('search.query',['q'=>'***']),cms_core_api_call('search.query',['q'=>'***'])],'shared dispatcher preserves input order');
api_reject(fn()=>cms_core_api_read_many('types.rules.write',[$write]));
api_reject(fn()=>cms_core_api_read_many('search.query',[]));
api_reject(fn()=>cms_core_api_read_many('search.query',[null]));
api_check($catalog['search.query']['batch']===true&&!isset($catalog['search.query']['batch_handler'])&&$catalog['search.evidence']['batch']===true&&$catalog['structures.catalog']['coalesce']===true,'declared batching and coalescing');
$searchInputs=[['q'=>'***','size'=>12],['q'=>'???','size'=>24,'p'=>9],['q'=>'***','size'=>1,'match'=>'any']];
$searchBatch=cms_core_api_read_many('search.query',$searchInputs);
foreach($searchInputs as $i=>$input) api_check($searchBatch[$i]===cms_core_api_call('search.query',$input),'search batch preserves independent metadata');
api_reject(fn()=>cms_core_api_read_many('search.query',[['q'=>'***'],['q'=>'***','sort'=>'invalid']]));
$plan=cms_core_api_read_plan(['structures.catalog'=>[[]],'search.query'=>[['q'=>'***']],'search.evidence'=>[['question'=>'***']]],CmsCoreApiContext::anonymous('https://example.test'));
api_check(isset($plan['failed']['structures.catalog'])&&$plan['failed']['structures.catalog'] instanceof DomainException&&count($plan['results'])===2,'denied account group does not suppress public groups');
api_check($plan['results']['search.query'][0]['total']===0&&$plan['results']['search.evidence']===[['sources'=>[]]],'read plan result routing');
foreach([[],['search.query'=>[]],['search.query'=>[['q'=>'***'],['actor'=>1]]],['types.rules.write'=>[$write]],['system.exec'=>[[]]]] as $bad) api_reject(fn()=>cms_core_api_read_plan($bad));

require_once dirname(__DIR__).'/system/core/blocks.php';
$provider=['data_requests'=>['page.render'=>['public_addresses.page']],'requests'=>static fn()=>['slice'=>['operation'=>'public_addresses.page','input'=>['number'=>1,'size'=>20]]]];
api_check(cms_block_data_requests($provider,[],(object)[])===($provider['requests'])(),'typed declared render demand');
// Both stages use the actual registry and dispatcher, not a fixture handler.
$dependent=['first'=>['operation'=>'search.query','input'=>['q'=>'***']],
    'next'=>['operation'=>'search.query','input'=>['q'=>'???','size'=>12],
        'bindings'=>['p'=>['request'=>'first','field'=>'number']]]];
$provider=['data_requests'=>['page.render'=>['search.query']],'requests'=>static fn()=>$dependent];
api_check(cms_block_data_requests($provider,[],(object)[])===$dependent,'module declares typed local dependency');
$jobs=cms_core_api_read_jobs([1=>$dependent,2=>['denied'=>['operation'=>'structures.catalog','input'=>[]]]],
    CmsCoreApiContext::anonymous('https://example.test'));
api_check(!$jobs['results'][1]['first']['items']&&$jobs['results'][1]['next']===cms_core_api_call('search.query',['q'=>'???','size'=>12,'p'=>1]),
    'actual dispatcher resolves dependency');
api_check(isset($jobs['failed'][2])&&!isset($jobs['results'][2]),'denied graph job does not suppress independent graph');
api_reject(fn()=>cms_core_api_read_jobs([1=>$dependent,2=>['bad'=>['operation'=>'search.query','input'=>['q'=>'***'],'bindings'=>['p'=>['request'=>'missing','field'=>'number']]]]]));
$provider=['data_requests'=>['page.render'=>['public_addresses.page']],'requests'=>static fn()=>['slice'=>['operation'=>'public_addresses.page','input'=>['number'=>1,'size'=>20]]]];
foreach([
    ['slice'=>['operation'=>'search.query','input'=>['q'=>'***']]],
    ['slice'=>['operation'=>'public_addresses.page','input'=>['number'=>1,'size'=>20,'sql'=>'SELECT 1']]],
    ['slice'=>['operation'=>'public_addresses.page','input'=>['number'=>1,'size'=>20],'handler'=>'phpinfo']],
    ['../slice'=>['operation'=>'public_addresses.page','input'=>['number'=>1,'size'=>20]]]
] as $bad) api_reject(fn()=>cms_block_data_requests(array_replace($provider,['requests'=>static fn()=>$bad]),[],(object)[]));
$own=['data_requests'=>['page.render'=>['module.placement.render']]];
api_check(cms_block_data_requests($own,['id'=>7,'revision'=>3],(object)[])===['placement'=>['operation'=>'module.placement.render','input'=>['block_id'=>7,'revision'=>3]]],'kernel binds own placement');
api_reject(fn()=>cms_block_data_requests($own+['requests'=>static fn()=>['foreign'=>['operation'=>'module.placement.render','input'=>['block_id'=>8,'revision'=>1]]]],['id'=>7,'revision'=>3],(object)[]));
api_reject(fn()=>cms_block_data_requests(['data_requests'=>['page.render'=>['module.placement.render','search.query']],'requests'=>static fn()=>['placement'=>['operation'=>'search.query','input'=>['q'=>'***']]]],['id'=>7,'revision'=>3],(object)[]));
api_reject(fn()=>cms_core_api_read_many('public_addresses.page',[['number'=>1,'size'=>0]]));
$token=str_repeat('a',64);$origin='https://example.test';$csrf=cms_security_user_csrf($token,$origin);
$server=['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>$origin,'HTTP_SEC_FETCH_SITE'=>'same-origin'];
api_check(cms_security_user_post($server,true,$origin,$token,$csrf),'valid browser write proof');
foreach([array_replace($server,['REQUEST_METHOD'=>'GET']),array_replace($server,['HTTP_ORIGIN'=>'https://other.test']),array_replace($server,['HTTP_SEC_FETCH_SITE'=>'same-site'])] as $bad) api_check(!cms_security_user_post($bad,true,$origin,$token,$csrf),'invalid browser transport');
api_check(!cms_security_user_post($server,false,$origin,$token,$csrf),'insecure transport');
api_check(!cms_security_user_post($server,true,$origin,$token,'invalid'),'invalid CSRF');
api_check(!cms_security_user_post($server,true,$origin,[],$csrf),'invalid cookie');
api_check(cms_core_api_input('search.query',['q'=>'test','size'=>12])===['q'=>'test','size'=>12],'typed query');
foreach([['actor'=>1],['sql'=>'SELECT *'],['callback'=>'phpinfo'],['origin'=>'https://other.test'],['size'=>'12'],['q'=>[]]] as $bad) api_reject(fn()=>cms_core_api_call('search.query',array_replace(['q'=>'test'],$bad)));
api_reject(fn()=>cms_core_api_call('system.exec',[]));
api_reject(fn()=>cms_core_api_call('search.evidence',[]));
api_reject(fn()=>cms_core_api_call('search.evidence',['question'=>'test','items'=>[]]));
$origin='https://example.test';
$rows=[['kind'=>'page','url'=>'/services','title'=>'Геомеханические расчеты','text'=>'Геомеханические расчеты и моделирование массива.'],
    ['kind'=>'page','url'=>'/services','title'=>'Расчеты','text'=>'lower rank'],['kind'=>'page','url'=>'/data/private','title'=>'Геомеханические расчеты','text'=>'secret'],
    ['kind'=>'page','url'=>'/%2576id/settings.php','title'=>'Геомеханические расчеты','text'=>'secret'],['kind'=>'page','url'=>'//other.test/x','title'=>'Геомеханические расчеты','text'=>'secret']];
$result=cms_search_evidence_rank($rows,'геомеханические расчеты',$origin);
api_check(count($result)===1&&$result[0]['url']===$origin.'/services'&&$result[0]['hits']===2,'Cyrillic, duplicate and private route filtering');
api_check(cms_search_evidence_terms('Геомеханические расчеты')===['геомеханические'=>'геомеханическ','расчеты'=>'расче'],'same stemming as previous assistant');
foreach(['/data/private','/vid/modules.php','//example.org/a','/foo/%2e%2e/data/private','/%76id/settings.php','/%2576id/settings.php','/foo/%252fdata'] as $path) api_check(cms_search_evidence_url($path,$origin)==='','invalid path');
api_check(cms_search_evidence_url('/files/a.pdf?lang=en',$origin)===$origin.'/files/a.pdf?lang=en','public link');
api_reject(fn()=>cms_search_evidence_rank($rows,'test','http://example.test'));
api_reject(fn()=>cms_search_evidence_rank($rows,str_repeat('я',1201),$origin));
api_check(cms_search_evidence_rank($rows,'***',$origin)===[],'empty terms');
$rows=[];for($i=0;$i<9;$i++) $rows[]=['kind'=>'page','url'=>'/p'.$i,'title'=>'test','text'=>str_repeat('я',1200)];
api_check(count(cms_search_evidence_rank($rows,'test',$origin))===5,'preserve ranked evidence projection');
api_check(count(cms_search_evidence_rank($rows,'test',$origin,20))===9,'modules select evidence result count');
api_reject(fn()=>cms_search_evidence_rank($rows,'test',$origin,0));
$visits=0;$stream=static function() use($rows,&$visits): iterable {foreach($rows as $row){++$visits;yield $row;}};
$inputs=[['question'=>'test','limit'=>2],['question'=>'test','limit'=>20],['question'=>'no-match','limit'=>3],['question'=>'***']];
$evidence=cms_search_evidence_rank_many($stream(),$inputs,$origin);
api_check($visits===count($rows),'different questions traverse sources once');
foreach($inputs as $i=>$input) api_check($evidence[$i]['sources']===cms_search_evidence_rank($rows,$input['question'],$origin,$input['limit']??5),'batched evidence equals scalar');
$visits=0;api_reject(fn()=>cms_search_evidence_rank_many($stream(),[['question'=>'test'],['question'=>'test','limit'=>0]],$origin));
api_check($visits===0,'invalid later evidence request rejected before reading');

$empty=cms_core_api_call('search.query',['q'=>'***','size'=>250]);
api_check($empty['items']===[]&&$empty['total']===0&&$empty['number']===1&&$empty['pages']===1&&$empty['terms']===[]&&isset($empty['labels']['all']),'execute shared query with typed metadata');
api_check(cms_core_api_call('search.evidence',['question'=>'***','limit'=>20],CmsCoreApiContext::anonymous($origin))===['sources'=>[]],'execute shared evidence operation');
api_reject(fn()=>cms_core_api_call('search.query',['q'=>'***','size'=>0]));
api_reject(fn()=>cms_core_api_call('search.evidence',['question'=>'***','limit'=>0],CmsCoreApiContext::anonymous($origin)));
echo "PASS: $n shared public API and evidence checks.\n";
