<?php
// Run inside the existing native document Vision attempt fixture.
$usage=cms_ai_usage_report(['usage'=>['prompt_tokens'=>200,'completion_tokens'=>30,'total_tokens'=>230]],'openai');
$usageSubject=static fn(array $t)=>cms_external_receipt_subject(CMS_DOCUMENT_VISION_ATTEMPT,$scope($t),$t['source']['page']);
$usageOpen=static fn(array $t,int $actor=1)=>cms_ai_usage_observation_open($db,$actor,$usageSubject($t));
$withUsage=static function($prompt,$image,$stamp,$guard,$observe)use($reply,$usage,&$calls,$db) {
    ++$calls;va_check(!$db->inTransaction(),'provider usage observation follows response outside result transaction');
    $observe($usage);return $reply;
};
$t=$prepare();va_check($usageOpen($t)===null,'no response evidence before dispatch');
va_reject(fn()=>$run($t,$withUsage,'0'));va_check($usageOpen($t)===null,'no observation without consent');
$r=$run($t,$withUsage);$observation=$usageOpen($t);
va_check($observation['usage']===$usage&&$observation['subject']===$usageSubject($t)&&$phase($t)==='completed','private usage is independent of page retention');
va_reject(fn()=>$usageOpen($t,2));va_uncertain(fn()=>$run($t,$withUsage));
va_check($usageOpen($t)===$observation,'replay never overwrites observation');
va_check(!str_contains(json_encode($observation),$t['token'])&&!str_contains(json_encode($observation),$access['stamp'])&&
    !str_contains(json_encode($observation),'PRIVATE_FIXTURE_TRANSCRIPT'),'no image, prompt, transcript or grant in usage record');
$t=$prepare();$noClaim=$scope($t);
va_reject(fn()=>cms_ai_usage_observe($db,CMS_DOCUMENT_VISION_ATTEMPT,$noClaim,1,1,$usage,$now));
va_check($usageOpen($t)===null,'unclaimed attempt cannot write usage');
$badWithUsage=static function($prompt,$image,$stamp,$guard,$observe)use($usage,&$calls) {
    ++$calls;$observe($usage);return ['blocks'=>[['type'=>'html','text'=>'bad','uncertain'=>false]]];
};
va_uncertain(fn()=>$run($t,$badWithUsage));va_check($phase($t)==='claimed'&&$usageOpen($t)['usage']===$usage,'rejected result preserves observed consumption');
$t=$prepare();$live=$access;$resolve=static function()use(&$live){return $live;};
$revokedWithUsage=static function($prompt,$image,$stamp,$guard,$observe)use(&$live,$reply,$usage,&$calls) {
    ++$calls;$live=null;$observe($usage);return $reply;
};
va_uncertain(fn()=>$run($t,$revokedWithUsage,'1',$resolve));va_check($phase($t)==='claimed'&&$usageOpen($t)['usage']===$usage,'revocation does not erase provider report');
$t=$prepare();$db->exec("CREATE TEMP TRIGGER fixture_fail_usage_result BEFORE INSERT ON core_operation_events WHEN NEW.kind='external.completed' BEGIN SELECT RAISE(ABORT,'fixture result rollback'); END");
va_uncertain(fn()=>$run($t,$withUsage));$db->exec('DROP TRIGGER fixture_fail_usage_result');
va_check($phase($t)==='claimed'&&$usageOpen($t)['usage']===$usage,'result commit failure preserves earlier response observation');
$t=$prepare();$db->exec("CREATE TEMP TRIGGER fixture_fail_usage_write BEFORE INSERT ON core_records WHEN NEW.space='private' AND NEW.record_key LIKE 'service-data/ai-usage/%' BEGIN SELECT RAISE(ABORT,'fixture usage rollback'); END");
va_uncertain(fn()=>$run($t,$withUsage));$db->exec('DROP TRIGGER fixture_fail_usage_write');
$sentBefore=$calls;va_uncertain(fn()=>$run($t,$withUsage));
va_check($phase($t)==='claimed'&&$usageOpen($t)===null&&$calls===$sentBefore,'usage write failure never replays transport');
$t=$prepare();va_uncertain(fn()=>$run($t,$timed));va_check($usageOpen($t)===null&&$phase($t)==='claimed','timeout remains unknown, not zero usage');
