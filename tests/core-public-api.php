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
$expected=json_decode(file_get_contents(__DIR__.'/fixtures/core-api-catalog.json'),true,32,JSON_THROW_ON_ERROR);
api_check(array_is_list($expected)&&count($expected)===count(array_unique($expected)),'Independent catalog fixture has unique names');
$actual=array_keys($catalog);
api_check($actual===$expected,'canonical operation catalog; missing='.implode(',',array_diff($expected,$actual)).
    '; unexpected='.implode(',',array_diff($actual,$expected)));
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
api_check($catalog['evidence.read']['ai_account']===true&&$catalog['evidence.read']['access']==='account'&&$catalog['evidence.read']['effect']==='read','Selected module projection broker');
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
require __DIR__.'/core-public-api-reads.php';
