<?php
if(PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/system/core/mobile-api-format.php';
$n=0;
function ck(bool $b,string $label): void {global $n;if(!$b)throw new RuntimeException($label);++$n;}
function denied(callable $fn,int $status,string $reason): void {
    try {$fn();}catch(CmsMobileHttpError $e){ck($e->status===$status&&$e->reason===$reason,'expected '.$reason);return;}
    throw new RuntimeException('Unexpected success: '.$reason);
}
function reject_contract(callable $fn): void {try {$fn();}catch(LogicException $e){ck(true,'contract refused');return;}throw new RuntimeException('Changed contract accepted');}
$https=['REQUEST_METHOD'=>'GET','HTTPS'=>'on','SERVER_PORT'=>'443'];
$req=static fn(string $path,array $server=[])=>cms_mobile_request(sps_request_target($path)??throw new LogicException('Invalid test path'),$server+$https);
ck(cms_mobile_namespace('/api')&&cms_mobile_namespace('/api/v1/search')&&cms_mobile_namespace('/API/x')&&cms_mobile_namespace('/%61pi/v1/search'),'reserved namespace');
foreach(['/apix','/search','/apiary','/article/api'] as $path)ck(!cms_mobile_namespace($path),'ordinary page unaffected');
$r=$req('/api/v1/addresses');ck($r['operation']==='public_addresses.page'&&$r['version']===1&&$r['input']===['number'=>1,'size'=>20]&&$r['lang']===null,'default pagination');
$r=$req('/api/v1/search?q=%D0%BA%D0%BD%D0%B8%D0%B3%D0%B0+%D1%82%D0%B5%D0%BA%D1%81%D1%82&p=2&size=50&lang=ru&operation_version=1');
ck($r['input']===['q'=>'книга текст','p'=>2,'size'=>50]&&$r['lang']==='ru','strict UTF8 and integers');
ck($req('/api/v1/search?q=a%26b')['input']['q']==='a&b','encoded ampersand stays a value');
ck($req('/api/v1/capabilities',['REQUEST_METHOD'=>'HEAD'])['name']==='capabilities','HEAD allowed');
foreach(['/api','/api/v2/search','/API/v1/search','/api/v1/search/','/api/v1/unknown','/%61pi/v1/search','/api/v1/scheduler','/api/v1/calculate/','/api/v1/runs/anything'] as $path)denied(fn()=>$req($path),404,'route_not_found');
foreach(['POST','PUT','PATCH','DELETE','OPTIONS'] as $method)denied(fn()=>$req('/api/v1/capabilities',['REQUEST_METHOD'=>$method]),405,'method_not_allowed');
denied(fn()=>$req('/api/v1/capabilities',['HTTPS'=>'off','SERVER_PORT'=>'80']),403,'https_required');
foreach(['HTTP_AUTHORIZATION','REDIRECT_HTTP_AUTHORIZATION','PHP_AUTH_USER','PHP_AUTH_PW'] as $header)denied(fn()=>$req('/api/v1/capabilities',[$header=>'fixture-secret']),403,'authorization_not_allowed');
foreach(['q=x&q=y','q=x&%71=y','q[]=x','q%5B%5D=x','q=x&','q','q=%xx','q=%FF','q=%00','q=x&size=1&size=2'] as $q)denied(fn()=>$req('/api/v1/search?'.$q),400,'invalid_query');
foreach(['','actor=1','q=x&actor=1','q=x&token=secret','q=x&operation=project.groups.mine','q=x&p=0','q=x&p=-1','q=x&p=01','q=x&p=999999999999999999999999999','q=x&sort=sql','q=x&match=other','q=x&kind=../bad','q='.str_repeat('x',481),'q=a+b+c+d+e+f+g+h+i'] as $q)denied(fn()=>$req('/api/v1/search?'.$q),400,'invalid_argument');
denied(fn()=>$req('/api/v1/search?q=x&size=51'),400,'invalid_page_size');
denied(fn()=>$req('/api/v1/addresses?size=51'),400,'invalid_page_size');
denied(fn()=>$req('/api/v1/capabilities?lang=RU'),400,'invalid_language');
denied(fn()=>$req('/api/v1/capabilities?operation_version=2'),409,'operation_version_unavailable');
denied(fn()=>$req('/api/v1/search?q='.str_repeat('a',4097)),400,'invalid_query');
$defs=['public_addresses.page'=>['version'=>1,'effect'=>'read','access'=>'public','fields'=>['number'=>'positive','size'=>'positive'],'required'=>['number','size']],
'search.query'=>['version'=>1,'effect'=>'read','access'=>'viewer','fields'=>['q'=>'string','kind'=>'string','match'=>'string','sort'=>'string','p'=>'integer','size'=>'integer'],'required'=>['q']],
'private.write'=>['version'=>1,'effect'=>'write','access'=>'owner','fields'=>[],'required'=>[]]];
$c=cms_mobile_contract($defs);
ck(count($c)===3&&array_column($c,'path')===['/api/v1/capabilities','/api/v1/addresses','/api/v1/search'],'allowlist independent of internal registry');
ck($c[2]['result']['items']['$list']['pdf_text']==='boolean'&&$c[2]['auth']==='anonymous','typed wire schema');
foreach([['access'=>'owner'],['effect'=>'write'],['version'=>2],['transport'=>'page_render'],['module_owner'=>'secret'],['required'=>['q','account']],['fields'=>['q'=>'array']]] as $bad)reject_contract(fn()=>cms_mobile_contract(array_replace($defs,['search.query'=>array_replace($defs['search.query'],$bad)])));
$e=cms_mobile_envelope(str_repeat('a',32),$r,['items'=>[]],null);
ck($e['ok']===true&&$e['operation']==='search.query'&&$e['api_version']===1,'success envelope');
$e=cms_mobile_envelope(str_repeat('b',32),null,null,'route_not_found');
ck($e===['api_version'=>1,'request_id'=>str_repeat('b',32),'ok'=>false,'error'=>['code'=>'route_not_found']],'safe error envelope');

$nativePost=['REQUEST_METHOD'=>'POST','CONTENT_TYPE'=>'application/x-www-form-urlencoded']+$https;
$device=static fn(string $body,array $server=[])=>cms_mobile_request(sps_request_target('/api/v1/device'),$server+$nativePost,$body);
$valid='client_id=skybridge-android&scope=structures.read+account.read';
ck($device($valid)['input']['scope']==='account.read structures.read','canonical consent scope');
foreach(['client_id=unknown','client_id=skybridge-android&scope=owner','client_id=skybridge-android&scope=account.read+account.read','client_id=skybridge-android&password=secret'] as $bad)
    denied(fn()=>$device($bad),400,'invalid_argument');
denied(fn()=>$device($valid,['HTTP_ORIGIN'=>'https://example.test']),403,'native_transport_required');
denied(fn()=>$device($valid,['CONTENT_TYPE'=>'application/json']),415,'unsupported_media_type');
denied(fn()=>$device($valid,['HTTP_AUTHORIZATION'=>'Bearer invalid']),403,'authorization_not_allowed');
denied(fn()=>$req('/api/v1/device'),405,'method_not_allowed');
foreach(['session','structures'] as $name) {
    denied(fn()=>$req('/api/v1/'.$name),401,'invalid_token');
    denied(fn()=>$req('/api/v1/'.$name,['PHP_AUTH_USER'=>'fixture']),401,'invalid_token');
}
$access='sba_'.str_repeat('a',64);
ck($req('/api/v1/session',['HTTP_AUTHORIZATION'=>'Bearer '.$access])['bearer']===$access,'separate native bearer');
denied(fn()=>$req('/api/v1/session?actor=2',['HTTP_AUTHORIZATION'=>'Bearer '.$access]),400,'invalid_argument');
denied(fn()=>$req('/api/v1/session',['HTTP_AUTHORIZATION'=>'Bearer '.$access,'REDIRECT_HTTP_AUTHORIZATION'=>'Bearer other']),401,'invalid_token');
$tokenRequest=static fn(string $body)=>cms_mobile_request(sps_request_target('/api/v1/token'),$nativePost,$body);
ck($tokenRequest('client_id=skybridge-android&grant_type=refresh_token&refresh_token=fixture')['input']['grant_type']==='refresh_token','strict refresh input');
denied(fn()=>$tokenRequest('client_id=skybridge-android&grant_type=refresh_token&refresh_token=x&device_code=y'),400,'invalid_argument');
denied(fn()=>$tokenRequest('client_id=skybridge-android&grant_type=password&password=x'),400,'invalid_argument');
$defs['structures.catalog']=['version'=>1,'access'=>'account','effect'=>'read','fields'=>[],'required'=>[],'result'=>['structures'=>['$list'=>['title'=>'string','url'=>'string','mask'=>'integer']]]];
$defs+=cms_calculation_api_definitions();
$native=cms_mobile_contract($defs,true);
ck(count($native)===14&&$native[7]['scope']==='structures.read'&&$native[8]['scope']==='calculations.read'&&$native[9]['scope']==='calculations.execute','explicit native allowlist');
reject_contract(fn()=>cms_mobile_contract(array_replace($defs,['structures.catalog'=>array_replace($defs['structures.catalog'],['access'=>'public'])]),true));

$bearer=['HTTP_AUTHORIZATION'=>'Bearer '.$access];
ck($req('/api/v1/calculations',$bearer)['operation']==='calculation.catalog','Native calculation catalogue');
denied(fn()=>$req('/api/v1/calculations'),401,'invalid_token');
denied(fn()=>$req('/api/v1/calculate',$bearer),405,'method_not_allowed');
$calcPost=['REQUEST_METHOD'=>'POST','CONTENT_TYPE'=>'application/json']+$bearer+$https;
$calculate=static fn(?string $body,array $server=[])=>cms_mobile_request(sps_request_target('/api/v1/calculate'),$server+$calcPost,$body);
$validCalc='{"operation":"block.geometry.normalize","operation_version":1,"inputs":[{"degrees":"-30"}]}';
ck($calculate($validCalc)['input']['inputs']===[['degrees'=>'-30']],'Exact typed JSON body');
foreach([
    '[]','{}','{"operation":','{"operation":"block.geometry.normalize","operation_version":"1","inputs":[]}',
    '{"operation":"structures.catalog","operation_version":1,"inputs":[]}',
    '{"operation":"block.geometry.normalize","operation_version":1,"inputs":[],"actor":1}',
    '{"operation":"block.geometry.normalize","operation":"block.geometry.separation","operation_version":1,"inputs":[]}',
    '{"operation":"block.geometry.normalize","operation_version":1,"inputs":[{"degrees":"1","degr\u0065es":"2"}]}',
    '{"operation":"block.geometry.normalize","operation_version":1,"inputs":{"x":{"degrees":"1"}}}'
] as $bad) denied(fn()=>$calculate($bad),400,'invalid_argument');
ck(cms_mobile_json_object('{"x":"quote \" and braces {[]}", "y":[{"a":1},{"a":2}]}')===['x'=>'quote " and braces {[]}','y'=>[['a'=>1],['a'=>2]]],'Nested JSON lexical validation');
denied(fn()=>$calculate($validCalc,['HTTP_ORIGIN'=>'https://example.test']),403,'native_transport_required');
denied(fn()=>$calculate($validCalc,['CONTENT_TYPE'=>'application/x-www-form-urlencoded']),415,'unsupported_media_type');
denied(fn()=>$calculate($validCalc,['HTTP_AUTHORIZATION'=>'Bearer invalid']),401,'invalid_token');
denied(fn()=>$calculate(str_repeat(' ',CMS_MOBILE_CALCULATION_BODY_BYTES+1)),400,'invalid_argument');
ck(cms_mobile_body_limit('/api/v1/runs')===CMS_MOBILE_CALCULATION_BODY_BYTES&&cms_mobile_body_limit('/api/v1/token')===4096,'Separate request budgets');
reject_contract(fn()=>cms_mobile_contract(array_replace($defs,['calculation.submit'=>array_replace($defs['calculation.submit'],['access'=>'owner'])]),true));
reject_contract(fn()=>cms_mobile_contract(array_replace($defs,['calculation.run'=>array_replace($defs['calculation.run'],['transport'=>'background_db'])]),true));
$remoteBody='{"operation":"block.geometry.normalize","operation_version":1,"inputs":[{"degrees":"-30"}],"request_key":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","execute_at":1800000000,"executor":"remote"}';
$runReq=cms_mobile_request(sps_request_target('/api/v1/runs'),$calcPost,$remoteBody);
ck($runReq['input']['executor']==='remote','Explicit remote execution choice');
denied(fn()=>cms_mobile_request(sps_request_target('/api/v1/runs'),$calcPost,str_replace('"remote"','"https://other.example.test"',$remoteBody)),400,'invalid_argument');
denied(fn()=>$req('/api/v1/computestep',$bearer),404,'route_not_found');
echo "PASS: $n mobile HTTP format, route isolation and version checks.\n";


