<?php
// Read plans, security and search fixtures. Loaded by core-public-api.php.
if(PHP_SAPI!=='cli'||!function_exists('api_check')) exit(2);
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
