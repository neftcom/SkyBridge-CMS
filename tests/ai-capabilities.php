<?php
if (PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/system/ai/vision.php';
$n=0;
function cap_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function cap_reject(callable $fn): void {try {$fn();} catch(InvalidArgumentException|DomainException|RuntimeException|JsonException $e) {cap_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
function cap_connection(string $provider,string $model): array {
    return ['provider'=>$provider,'url'=>sps_ai_profile_providers()[$provider]['url'],'model'=>$model,
        'key'=>'fixture-secret','ready'=>true,'verified'=>true];
}
$open=cap_connection('openai','gpt-4.1');$claude=cap_connection('claude','claude-sonnet-4-6');
$deep=cap_connection('deepseek','deepseek-flash');$unknown=cap_connection('openai','unknown-vision-model');
$custom=array_replace($open,['provider'=>'compatible','url'=>'https://api.openrouter.ai/v1/chat/completions']);
$base=['data'=>'editorial','description'=>'Review selected document image'];$decl=$base+['capability'=>'vision-json'];
cap_check(cms_ai_declaration(['api'=>1,'tasks'=>['review-image'=>$decl]])['tasks']['review-image']===$decl,'explicit capability retained');
cap_check(cms_ai_task_capability('legacy',$base)==='json-text'&&cms_ai_task_capability('web-search',$base)==='web-search','legacy tasks unchanged');
foreach(['vision-json','json-text','ocr','files','asr','tts','embeddings','image-generation'] as $cap)
    cap_check(cms_ai_task_capability('review-image',['capability'=>$cap])===$cap,'known declaration');
foreach([null,[],true,'unknown','web-search'] as $bad) cap_reject(fn()=>cms_ai_task_capability('review-image',['capability'=>$bad]));
cap_reject(fn()=>cms_ai_task_capability('web-search',['capability'=>'json-text']));
cap_check(cms_ai_task_capability('ocr')==='ocr'&&!cms_ai_task_supported($open,'ocr'),'reserved task names cannot fall through to text');
cap_reject(fn()=>cms_ai_task_capability('ocr',['capability'=>'json-text']));
cap_reject(fn()=>cms_ai_declaration(['api'=>1,'tasks'=>['review-image'=>array_replace($decl,['data'=>'private-own','operations'=>['search.query'=>1]])]]));
foreach([$open,$claude,cap_connection('openai','gpt-4.1-mini'),cap_connection('claude','claude-opus-5-5')] as $c)
    cap_check(cms_ai_task_supported($c,'review-image',$decl),'reviewed model capability');
foreach([$unknown,$custom,$deep,array_replace($open,['model'=>'GPT-4.1']),array_replace($open,['url'=>$claude['url']])] as $c)
    cap_check(!cms_ai_task_supported($c,'review-image',$decl),'no guessed capability');
foreach(['ocr','files','asr','tts','embeddings','image-generation'] as $cap)
    cap_check(!cms_ai_capability_supported($open,$cap),'unimplemented adapter unavailable');
cap_check(cms_ai_capability_supported($deep,'web-search')&&!cms_ai_capability_supported($open,'web-search'),'web capability isolated');
$profile='ai-'.str_repeat('a',24);$connections=[$profile=>$open];
$grant=['profile'=>$profile,'declaration'=>cms_ai_declaration_hash('fixture','review-image',$decl),'destination'=>sps_ai_fingerprint($open),'generation'=>str_repeat('a',32)];
$binding=cms_ai_binding('fixture','review-image',$decl,$grant,$connections,true);
cap_check($binding['capability']==='vision-json'&&cms_ai_binding_for_capability($binding,'json-text')===null,'entrypoint cannot bypass capability');
cap_check(cms_ai_binding('fixture','review-image',$base,$grant,$connections,true)===null,'changed task requires approval');
cap_check(cms_ai_binding('fixture','review-image',$decl,$grant,[$profile=>$unknown],true)===null,'changed model suspends grant');
$grants=cms_ai_primary_grants(['fixture'=>['review-image'=>$decl,'ocr-page'=>$base+['capability'=>'ocr'],'text'=>$base]],$connections,$profile);
cap_check(array_keys($grants['fixture'])===['review-image','text'],'bulk grant excludes unsupported functions');
$bytes=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC',true);
$payload=cms_ai_vision_payload($open,'Read image',$bytes);
cap_check($payload['messages'][1]['content'][0]['image_url']['url']==='data:image/png;base64,'.base64_encode($bytes)&&$payload['response_format']['type']==='json_object','OpenAI native image format');
$payload2=cms_ai_vision_payload($claude,'Read image',$bytes);
cap_check($payload2['messages'][0]['content'][0]['source']===['type'=>'base64','media_type'=>'image/png','data'=>base64_encode($bytes)]&&!isset($payload2['response_format']),'Claude native image format');
foreach(['','https://example.test/image.png','%PDF-1.7',str_repeat('a',3145729)] as $bad) cap_reject(fn()=>cms_ai_vision_payload($open,'Read',$bad));
cap_reject(fn()=>cms_ai_vision_payload($unknown,'Read',$bytes));cap_reject(fn()=>cms_ai_vision_payload($open,'',$bytes));
cap_reject(fn()=>cms_ai_payload($open,[['role'=>'user','content'=>$payload['messages'][1]['content']]]));
cap_reject(fn()=>cms_ai_payload($open,[['role'=>'user','content'=>'x','tools'=>[]]]));
$stamp=$binding['stamp'];$calls=0;$guards=0;
$resolve=static fn()=>$binding;
$guard=static function()use(&$guards):void {++$guards;};
$send=static function($c,$url,$payload)use(&$calls,$open) {++$calls;cap_check($c===$open&&$url===$open['url']&&$payload['model']===$open['model'],'existing transport');return ['choices'=>[['finish_reason'=>'stop','message'=>['content'=>'{"text":"fixture"}']]]];};
cap_check(cms_ai_vision_exchange('Read',$bytes,$stamp,$resolve,$send,$guard)===['text'=>'fixture']&&$calls===1&&$guards===2,'validated result with live source guard');
foreach([null,array_replace($binding,['capability'=>'json-text']),array_replace($binding,['connection'=>$unknown])] as $bad)
    cap_reject(fn()=>cms_ai_vision_exchange('Read',$bytes,$stamp,static fn()=>$bad,$send,$guard));
cap_reject(fn()=>cms_ai_vision_exchange('Read',$bytes,str_repeat('f',64),$resolve,$send,$guard));
cap_reject(fn()=>cms_ai_vision_exchange('Read',$bytes,$stamp,$resolve,$send,static function(){throw new DomainException('Revoked source');}));
cap_check($calls===1,'no network call without capability, stamp and source consent');
$phase=0;$revoked=static function()use(&$phase,$binding){return ++$phase===1?$binding:null;};
cap_reject(fn()=>cms_ai_vision_exchange('Read',$bytes,$stamp,$revoked,$send,$guard));cap_check($calls===2,'revoked result discarded without replay');
foreach(['[]','not JSON','{"text":'] as $bad) {
    $sent=0;$malformed=static function()use(&$sent,$bad){++$sent;return ['choices'=>[['finish_reason'=>'stop','message'=>['content'=>$bad]]]];};
    cap_reject(fn()=>cms_ai_vision_exchange('Read',$bytes,$stamp,$resolve,$malformed,$guard));cap_check($sent===1,'invalid response not retried');
}
$sent=0;$badfinish=static function()use(&$sent){++$sent;return ['choices'=>[['finish_reason'=>'length','message'=>['content'=>'{}']]]];};
cap_reject(fn()=>cms_ai_vision_exchange('Read',$bytes,$stamp,$resolve,$badfinish,$guard));cap_check($sent===1,'truncated response not retried');
// Provider usage metadata is not model content or proof of a charge.
$usageRaw=['usage'=>['prompt_tokens'=>10,'completion_tokens'=>5,'total_tokens'=>15,
    'prompt_tokens_details'=>['cached_tokens'=>4],'completion_tokens_details'=>['reasoning_tokens'=>2],'secret'=>'fixture']];
$reported=cms_ai_usage_report($usageRaw,'openai');
cap_check($reported===['schema'=>1,'protocol'=>'openai','state'=>'reported','counts'=>['input_tokens'=>10,'output_tokens'=>5,
    'cached_input_tokens'=>4,'cache_creation_input_tokens'=>null,'reasoning_tokens'=>2,'total_tokens'=>15]],'OpenAI report preserves included counters');
cap_check(cms_ai_usage_report_validate($reported)===$reported,'canonical usage contract');
$anthropic=cms_ai_usage_report(['usage'=>['input_tokens'=>10,'output_tokens'=>5,'cache_read_input_tokens'=>4,'cache_creation_input_tokens'=>3]],'anthropic');
cap_check($anthropic['counts']===['input_tokens'=>10,'output_tokens'=>5,'cached_input_tokens'=>4,'cache_creation_input_tokens'=>3,
    'reasoning_tokens'=>null,'total_tokens'=>null],'Anthropic cache counts separate, no fabricated total');
$unknown=cms_ai_usage_report(['usage'=>['prompt_tokens'=>'5','completion_tokens'=>-1,'total_tokens'=>false]],'openai');
cap_check($unknown['state']==='unknown'&&count(array_filter($unknown['counts'],static fn($v)=>$v!==null))===0,'malformed usage is unknown, not zero');
$partial=cms_ai_usage_report(['usage'=>['prompt_tokens'=>0,'completion_tokens_details'=>'bad']],'openai');
cap_check($partial['state']==='partial'&&$partial['counts']['input_tokens']===0&&$partial['counts']['output_tokens']===null,'explicit zero and missing output distinguished');
cap_reject(fn()=>cms_ai_usage_report_validate(array_replace($reported,['state'=>'unknown'])));
cap_reject(fn()=>cms_ai_usage_report_validate(array_replace($reported,['counts'=>array_replace($reported['counts'],['secret'=>'fixture'])])));
$observed=[];$observe=static function(array $report)use(&$observed):void {$observed[]=$report;};
$usageSend=static fn()=>['choices'=>[['finish_reason'=>'stop','message'=>['content'=>'{"text":"fixture"}']]]]+$usageRaw;
cap_check(cms_ai_vision_exchange('Read',$bytes,$stamp,$resolve,$usageSend,$guard,$observe)===['text'=>'fixture']&&$observed===[$reported],'observe response usage once before result acceptance');
$badUsageSend=static fn()=>['choices'=>[['finish_reason'=>'length','message'=>['content'=>'{}']]]]+$usageRaw;
cap_reject(fn()=>cms_ai_vision_exchange('Read',$bytes,$stamp,$resolve,$badUsageSend,$guard,$observe));
cap_check($observed===[$reported,$reported],'usage observed even when result is rejected');
foreach(CMS_LOCALE_IDS as $locale) foreach(['ai_capabilities','ai_capabilities_help','ai_adapter_available'] as $key)
    cap_check(cms_t($key,$locale)!==$key&&cms_t($key,$locale)!=='','localized UI');
echo "PASS: $n common AI capability, vision adapter, grant and consent checks (mock transport).\n";
