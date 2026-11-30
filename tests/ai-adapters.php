<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require DR.'/system/ai/client.php';
require DR.'/system/admin-session.php';
$n=0;function ck($ok,string $why): void {global $n;if (!$ok) throw new LogicException($why);++$n;}
function reject(callable $fn,string $why): void {try {$fn();}catch(RuntimeException|InvalidArgumentException|DomainException $e){ck(true,$why);return;}throw new LogicException('Expected rejection: '.$why);}
foreach(['SPS_NEWS_AI_URL','SPS_NEWS_AI_MODEL','SPS_NEWS_AI_KEY'] as $name) putenv($name);
$empty=['schema'=>'sps.ai.connections','profiles'=>[],'active'=>'none'];
$verify=static fn($c)=>sps_ai_check($c,static function($c,$url,$payload=null) {ck(cms_ai_transport_url($c,$url)&&$payload===null,'only model list during verification');return ['data'=>[['id'=>$c['model']]]];});
$edit=static fn($s,$a,$p)=>sps_ai_profile_edit($s,$a,$p,$verify);
ck(sps_ai_profile_state($empty)===['profiles'=>[],'active'=>'none'],'one empty catalog');
reject(fn()=>sps_ai_profile_state(['model'=>'deepseek-flash','key'=>'fixture','enabled'=>true]),'obsolete internal record rejected without overwrite');
reject(fn()=>sps_ai_profile_state(array_replace($empty,['active'=>'legacy'])),'retired profile identity rejected');
$s=$edit($empty,'profile-add',['provider'=>'deepseek','model'=>'deepseek-flash','api_key'=>'fixture-deepseek']);$id=$s['active'];
$c=sps_ai_active_connection($s);ck($c['ready']&&$c['options']===['reasoning'=>'off'],'one verified DeepSeek profile');
$messages=[['role'=>'user','content'=>'JSON fixture']];
ck(cms_ai_payload($c,$messages)===['model'=>'deepseek-flash','messages'=>$messages,'response_format'=>['type'=>'json_object'],'thinking'=>['type'=>'disabled']],'explicit default mode');
foreach(['low','high','max'] as $effort){
    $changed=$edit($s,'profile-options',['connection_id'=>$id,'options'=>['reasoning'=>$effort]]);$p=sps_ai_active_connection($changed);
    $payload=cms_ai_payload($p,$messages);ck($payload['thinking']===['type'=>'enabled']&&$payload['reasoning_effort']===$effort,'model option mapped');
    ck(sps_ai_fingerprint($p)!==sps_ai_fingerprint($c),'settings bind approval');
}
foreach([['reasoning'=>'arbitrary'],['reasoning'=>null],['temperature'=>1],['url'=>'https://evil.org'],['tools'=>[]]] as $options)
    reject(fn()=>$edit($s,'profile-options',['connection_id'=>$id,'options'=>$options]),'reject arbitrary model options');
$changed=$edit($s,'profile-options',['connection_id'=>$id,'options'=>['reasoning'=>'high']]);
$decl=['data'=>'editorial','description'=>'test'];$g=['profile'=>$id,'declaration'=>cms_ai_declaration_hash('site-editor','article-format',$decl),'destination'=>sps_ai_fingerprint($c),'generation'=>str_repeat('a',32)];
ck(cms_ai_binding('site-editor','article-format',$decl,$g,sps_ai_profile_state($s)['profiles'],true)!==null,'approved original');
ck(cms_ai_binding('site-editor','article-format',$decl,$g,sps_ai_profile_state($changed)['profiles'],true)===null,'settings change revokes old grant');
$bad=static function(){throw new RuntimeException('provider rejected');};
reject(fn()=>sps_ai_profile_edit($s,'profile-options',['connection_id'=>$id,'options'=>['reasoning'=>'high']],$bad),'verification failure');
ck(sps_ai_active_connection($s)['options']===['reasoning'=>'off'],'original remains unchanged');
$s=$edit($s,'profile-add',['provider'=>'openai','model'=>'fixture-openai','api_key'=>'fixture-openai-key']);$other=array_key_last($s['profiles']);$o=sps_ai_profile_state($s)['profiles'][$other];
ck($s['active']===$id&&$o['ready']&&$o['options']===[],'independent generic profile');
ck(!isset(cms_ai_payload($o,$messages)['thinking']),'DeepSeek extension not sent to OpenAI');
reject(fn()=>$edit($s,'profile-options',['connection_id'=>$other,'options'=>['reasoning'=>'max']]),'unsupported option rejected');
ck(cms_ai_task_supported($c,'web-search')&&cms_ai_task_supported($c,'web-fetch')&&!cms_ai_task_supported($o,'web-search'),'capability scoped per adapter');
$tasks=['site-editor'=>['article-format'=>$decl,'web-search'=>$decl,'web-fetch'=>$decl]];
$bulk=cms_ai_primary_grants($tasks,sps_ai_profile_state($s)['profiles'],$other);
ck(array_keys($bulk['site-editor'])===['article-format'],'unsupported tools not granted');
ck(count(cms_ai_primary_grants($tasks,sps_ai_profile_state($s)['profiles'],$id)['site-editor'])===3,'DeepSeek retains both explicit tools');
foreach(['https://api.deepseek.com.evil.org/chat/completions','https://api.deepseek.com/v1/tools/search?x=1','https://api.openai.com/v1/chat/completions','http://api.deepseek.com/chat/completions'] as $url)
    ck(!cms_ai_transport_url($c,$url),'no arbitrary endpoint');
ck(!cms_ai_transport_url($o,'https://api.deepseek.com/v1/tools/search'),'no cross-provider credentials');
$disabled=$edit($s,'profile-toggle',['connection_id'=>$id,'enabled'=>'0']);ck(!sps_ai_active_connection($disabled)['ready']&&sps_ai_active_connection($disabled)['key']===$c['key'],'no automatic fallback');
$removed=$edit($s,'profile-remove',['connection_id'=>$id]);ck($removed['active']==='none'&&!sps_ai_active_connection($removed)['ready'],'remove stops execution');
putenv('SPS_NEWS_AI_URL=http://127.0.0.1:1234/v1/chat/completions');putenv('SPS_NEWS_AI_MODEL=fixture-local');
$host=sps_ai_profile_state($s)['profiles']['host'];ck($host['configured']&&!$host['ready']&&$host['key']===''&&$host['provider']==='compatible','host no local credential fallback');
putenv('SPS_NEWS_AI_KEY=fixture-host-secret');$with=$edit($s,'profile-test',['connection_id'=>'host']);
ck(!str_contains(json_encode($with),'fixture-host-secret')&&sps_ai_profile_state($with)['profiles']['host']['ready'],'host secret not persisted');
reject(fn()=>$edit($with,'profile-replace',['connection_id'=>'host','api_key'=>'fixture-replace']),'host secret cannot be replaced in admin');
reject(fn()=>$edit($with,'profile-remove',['connection_id'=>'host']),'host configuration cannot be removed through local editor');
putenv('SPS_NEWS_AI_KEY=fixture-host-changed');ck(!sps_ai_profile_state($with)['profiles']['host']['ready'],'host rotation invalidates verification');
putenv('SPS_NEWS_AI_URL=http://remote.invalid/v1/chat/completions');ck(!sps_ai_profile_state($with)['profiles']['host']['configured'],'insecure remote hosting endpoint rejected');
foreach(['SPS_NEWS_AI_URL','SPS_NEWS_AI_MODEL','SPS_NEWS_AI_KEY'] as $name) putenv($name);
ck(!sps_ai_profile_state($with)['profiles']['host']['ready'],'host removed from environment stops calls');
$profiles=sps_ai_profile_state($s);$status='admin';$h='cms_h';$secureInput=true;$_SESSION=['csrf'=>str_repeat('f',64)];
ob_start();require DR.'/system/core/site-editor/profiles-panel.php';$html=ob_get_clean();
ck(substr_count($html,'name="options[reasoning]"')===1&&substr_count($html,'value="profile-add"')===1,'one generic form, one eligible advanced editor');
ck(!str_contains($html,'fixture-deepseek')&&!str_contains($html,'fixture-openai-key')&&!str_contains($html,'value="legacy"'),'no credentials or old special connection');
require __DIR__.'/convert-ai-record.php';
$old=['model'=>'deepseek-v4-pro','key'=>'fixture-original','enabled'=>true,'active'=>'legacy','profiles'=>[$other=>['provider'=>'openai','model'=>'fixture-openai','key'=>'fixture-secondary','enabled'=>false]],'master_enabled'=>true];
$new=cms_ai_convert_development_record($old);$converted=sps_ai_profile_state($new);
ck(count($converted['profiles'])===2&&$converted['profiles'][$converted['active']]['key']==='fixture-original','offline conversion retains both credentials');
ck(!$new['master_enabled']&&!$new['grants']&&!$converted['profiles'][$other]['ready']&&!sps_ai_active_connection($new)['ready'],'conversion requires fresh verification and permission');
reject(fn()=>cms_ai_convert_development_record($new),'conversion cannot replay on current format');
echo "PASS: $n provider adapters, model options, permissions, routing, host isolation and common UI checks (mock transport).\n";
