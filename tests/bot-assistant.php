<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/sps-bot-test-'.bin2hex(random_bytes(8)));
mkdir(DR.'/data',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $entry) {$entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());}
    rmdir(DR);
});
foreach(['SPS_TELEGRAM_BOT_TOKEN','SPS_MAX_BOT_TOKEN','SPS_DIGEST_TELEGRAM_BOT_TOKEN','SPS_DIGEST_TELEGRAM_SECRET','SPS_SITE_URL'] as $name) putenv($name);
require_once $source.'/modules/telegram/assistant-connection.php';
require_once $source.'/modules/news-digest/bot-connection.php';
require_once $source.'/modules/telegram/assistant.php';
$n=0;
function check_bot($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function rejected(callable $fn,string $label): void {try {$fn();} catch (InvalidArgumentException|RuntimeException $e) {check_bot(true,$label);return;}throw new LogicException('Expected rejection: '.$label);}
check_bot(sps_bot_token('telegram')==='','empty initial token');
putenv('SPS_TELEGRAM_BOT_TOKEN=1:legacy');
check_bot(sps_bot_token('telegram')==='1:legacy','optional environment fallback');
sps_bot_save_token('telegram','2:fixture',static fn($token)=>check_bot($token==='2:fixture','verify candidate'));
check_bot(sps_bot_token('telegram')==='2:fixture','local preference');
rejected(static fn()=>sps_bot_save_token('telegram','3:bad',static function(){throw new RuntimeException('provider rejected');}),'reject invalid provider response');
check_bot(sps_bot_token('telegram')==='2:fixture','previous token preserved');
sps_bot_save_token('max','test-key',static fn($token)=>null);
check_bot(sps_bot_token('max')==='test-key','separate MAX token');
check_bot(!file_exists(sps_data_path('private/messengers/connection.json')),'no retired filesystem credential copy');
check_bot((fileperms(cms_db_path())&0777)===0600,'private database mode');
check_bot((int)cms_query(cms_db(),"SELECT count(*) FROM core_records WHERE space='private' AND record_key='messengers/connection.json'")->fetchColumn()===1,'one core credential record');
check_bot((fileperms(DR.'/data/private/messengers')&0777)===0700,'directory mode');
rejected(static fn()=>sps_digest_bot_control('connect','2:other','https://example.test',static function(){throw new LogicException('API must not be called');}),'different Telegram bot IDs');
$hooks=[];$calls=0;
$api=static function($token,$method,$params) use(&$hooks,&$calls) {
    ++$calls;
    switch($method) {
        case 'getMe': return ['ok'=>true,'result'=>['is_bot'=>true,'username'=>'test_bot']];
        case 'getWebhookInfo': return ['ok'=>true,'result'=>['url'=>$hooks[$token]['url'] ?? '', 'pending_update_count'=>0]];
        case 'setWebhook':
            check_bot(strlen($params['secret_token'])>=32 && $params['drop_pending_updates']===false,'webhook secret and no discarded updates');
            $hooks[$token]=$params;return ['ok'=>true,'result'=>true];
        case 'deleteWebhook': unset($hooks[$token]);return ['ok'=>true,'result'=>true];
        default: throw new LogicException('Unexpected method');
    }
};
$origin='https://example.test';
$r=sps_digest_bot_control('connect','4:digest',$origin,$api);
check_bot($r['connected'],'digest connected');
$d=sps_bot_digest_config();check_bot(sps_bot_digest_authorized($d['secret'])&&!sps_bot_digest_authorized('wrong'),'digest secret verified');
check_bot($hooks['4:digest']['allowed_updates']===['channel_post','edited_channel_post','message'],'digest update types');
$cfgPost=['assistant_origin'=>$origin,'assistant_daily'=>'2','assistant_per_chat'=>'1','assistant_ai'=>'1'];
$r=sps_assistant_connection('connect',$cfgPost,$api);
check_bot($r['connected'],'assistant connected');
$cfg=sps_bot_assistant_config();
check_bot($cfg['ai'] && $cfg['daily']===2 && $cfg['per_chat']===1,'config saved');
check_bot($hooks['2:fixture']['allowed_updates']===['message'],'private messages only subscription');
check_bot(sps_bot_assistant_authorized($cfg['secret'])&&!sps_bot_assistant_authorized($d['secret']),'independent webhook secrets');
rejected(static fn()=>sps_bot_save_token('telegram','5:new',static fn()=>null),'active bot cannot be replaced');
rejected(static fn()=>sps_bot_remove_token('telegram',static fn()=>null),'active assistant cannot lose token');
$hooks['2:fixture']['url']='https://other.example.test/hook';
rejected(static fn()=>sps_assistant_connection('disconnect',[],$api),'foreign webhook preserved');
check_bot($hooks['2:fixture']['url']==='https://other.example.test/hook','foreign webhook unchanged');
$hooks['2:fixture']['url']=$origin.'/modules/telegram/assistant-hook.php';
$make=static fn($id,$chat,$text,$type='private')=>['update_id'=>$id,'message'=>['chat'=>['id'=>$chat,'type'=>$type],'from'=>['id'=>$chat,'is_bot'=>false,'username'=>'example_user'],'text'=>$text]];
check_bot(sps_assistant_message($make(1,11,'/start','group'))===null,'group ignored');
$now=1800000000;
$m=sps_assistant_message($make(1,11,'геомеханика'));
check_bot(sps_assistant_claim($m,$cfg,$now)['mode']==='search','no implicit consent');
$consent=sps_assistant_message($make(2,11,'/ai'));
check_bot(sps_assistant_claim($consent,$cfg,$now+3)['mode']==='ai','explicit consent');
check_bot(sps_assistant_consent_current($consent,$cfg,$now+3),'consent current');
$q=sps_assistant_message($make(3,11,'геомеханика'));
$c=sps_assistant_claim($q,$cfg,$now+6);
check_bot($c['mode']==='question','AI quota reservation');
check_bot(sps_assistant_claim($q,$cfg,$now+7)['mode']==='ignore','duplicate update');
check_bot(sps_assistant_claim(sps_assistant_message($make(4,11,'геомеханика')),$cfg,$now+9)['mode']==='quota','per-person quota');
check_bot(sps_assistant_claim(sps_assistant_message($make(5,11,'/stop')),$cfg,$now+12)['mode']==='stop','revoke consent');
check_bot(!sps_assistant_consent_current($q,$cfg,$now+12),'revocation persisted');
check_bot(sps_assistant_claim(sps_assistant_message($make(6,11,'геомеханика')),$cfg,$now+15)['mode']==='search','no AI after revocation');
check_bot(cms_search_evidence_url('/files/a.pdf',$origin)===$origin.'/files/a.pdf','public link');
foreach (['/data/private/token','/vid/modules.php','//example.org/a','/foo/%2e%2e/data/private','/%76id/settings.php'] as $path)
    check_bot(cms_search_evidence_url($path,$origin)==='','non-public link rejected');
check_bot(sps_assistant_private_text('email test@example.test') && sps_assistant_private_text('+7 (999) 123-45-67'),'contact detection');
$items=static fn()=>[
    ['url'=>'/services','title'=>'Геомеханические расчеты','text'=>'Геомеханические расчеты и моделирование массива.','kind'=>'page'],
    ['url'=>'/data/private','title'=>'Геомеханические расчеты','text'=>'Секрет','kind'=>'page']];
$results=cms_search_evidence_rank($items(),'геомеханические расчеты',$origin);
check_bot(count($results)===1 && $results[0]['url']===$origin.'/services','only eligible public link');
$model=static fn($messages)=>json_encode(['supported'=>true,'answer'=>'Компания выполняет геомеханические расчеты.','sources'=>[['id'=>0,'evidence'=>'Геомеханические расчеты']]],JSON_UNESCAPED_UNICODE);
check_bot(sps_assistant_ai_answer('Расчеты',$results,$model)['sources']===[0],'evidence and source validated');
$falseModel=static fn()=>json_encode(['supported'=>true,'answer'=>'Ответ','sources'=>[['id'=>0,'evidence'=>'Нет такой информации']]],JSON_UNESCAPED_UNICODE);
check_bot(sps_assistant_ai_answer('Расчеты',$results,$falseModel)===null,'fabricated evidence rejected');
$badModel=static fn()=>json_encode(['supported'=>true,'answer'=>'https://example.org','sources'=>[['id'=>0,'evidence'=>'Геомеханические расчеты']]],JSON_UNESCAPED_UNICODE);
check_bot(sps_assistant_ai_answer('Расчеты',$results,$badModel)===null,'model cannot generate links');
$reply=sps_assistant_answer(['query'=>'геомеханические расчеты'],['mode'=>'search'],$cfg,$items,static function(){throw new LogicException('No model call');});
check_bot(str_contains($reply,$origin.'/services'),'search without AI');
$reply=sps_assistant_answer(['query'=>'геомеханические расчеты','language'=>'ru'],['mode'=>'question'],$cfg,$items,$model);
check_bot(str_contains($reply,'Справочный ответ ИИ') && str_contains($reply,$origin.'/services'),'grounded reply');
$reply=sps_assistant_answer(['query'=>'email test@example.test'],['mode'=>'question'],$cfg,static function(){throw new LogicException('No search');},static function(){throw new LogicException('No model');});
check_bot(str_contains($reply,'/contact'),'contact information not passed to model');
// Every supported language has a complete visitor message set; raw keys
// and private contacts never reach the AI or the visitor response.
foreach(CMS_LOCALE_IDS as $lang) {
    $help=sps_assistant_help($origin,$lang);
    check_bot(str_contains($help,'/search')&&str_contains($help,'/contact')&&str_contains($help,'/stop')&&str_contains($help,$origin),'localized command help');
    $reply=sps_assistant_answer(['query'=>'','language'=>$lang],['mode'=>'search'],$cfg);
    check_bot($reply===cms_mt('telegram','reply_invalid_query','',$lang)&&$reply!=='reply_invalid_query','localized validation');
    $reply=sps_assistant_answer(['query'=>'email test@example.test','language'=>$lang],['mode'=>'question'],$cfg,static function(){throw new LogicException('No search');},static function(){throw new LogicException('No model');});
    check_bot($reply===cms_mt('telegram','reply_private_query','',$lang)&&str_contains($reply,'/contact'),'localized private-text refusal');
    check_bot(sps_assistant_links($results,[],$lang)==="\n\n".cms_mt('telegram','reply_sources','',$lang)."\n• ".$results[0]['title']."\n".$results[0]['url'],'localized sources');
}
check_bot(sps_assistant_locale('de-DE')==='de'&&sps_assistant_locale('en-US')==='en','client language normalization');
$contact=static fn($m,$o,$receipt)=>$m['query']==='Текст обращения'?'Принято':'Ошибка';
check_bot(sps_assistant_answer(['query'=>'Текст обращения'],['mode'=>'contact','receipt'=>'fixture'],$cfg,null,null,$contact)==='Принято','explicit contact handoff');
$subject=cms_external_receipt_subject('telegram.assistant',$c['receipt'],$c['attempt']);
$events=static fn()=>cms_query(cms_db(),'SELECT kind FROM core_operation_events WHERE subject=? ORDER BY event_id',[$subject])->fetchAll(PDO::FETCH_COLUMN);
check_bot($events()===['external.started'],'reservation recorded');
sps_assistant_finish($c['receipt'],str_repeat('0',32),'sent');
check_bot($events()===['external.started'],'wrong attempt cannot complete');
sps_assistant_finish($c['receipt'],$c['attempt'],'sent');
sps_assistant_finish($c['receipt'],$c['attempt'],'failed');
check_bot($events()===['external.started','external.completed'],'terminal receipt immutable');
// Exercise the real dispatcher with a fixture transport and real journal.
$liveNow=time();$dispatchMessage=sps_assistant_message($make(10001,21,'/help'));
$dispatch=sps_assistant_claim($dispatchMessage,$cfg,$liveNow);
$dispatchSubject=cms_external_receipt_subject('telegram.assistant',$dispatch['receipt'],$dispatch['attempt']);
$dispatchPhases=static fn()=>cms_query(cms_db(),'SELECT kind FROM core_operation_events WHERE subject=? ORDER BY event_id',[$dispatchSubject])->fetchAll(PDO::FETCH_COLUMN);
$sendCalls=0;$answerCalls=0;
$answer=static function() use(&$answerCalls): string {check_bot(!cms_db()->inTransaction(),'answer outside transaction');++$answerCalls;return 'Fixture answer';};
$send=static function(array $params,string $token) use(&$sendCalls,$dispatchPhases): array {
    check_bot(!cms_db()->inTransaction()&&$dispatchPhases()===['external.started','external.claimed'],'exclusive claim before send');
    check_bot($params['chat_id']==='21'&&$params['text']==='Fixture answer','same message');
    ++$sendCalls;return ['ok'=>true,'result'=>['message_id'=>123]];
};
sps_assistant_run_reserved($dispatchMessage,$dispatch,$cfg,$answer,$send);
check_bot($dispatchPhases()===['external.started','external.claimed','external.completed'],'shared completion');
try {sps_assistant_run_reserved($dispatchMessage,$dispatch,$cfg,$answer,$send);throw new LogicException('Duplicate dispatch accepted');}
catch(DomainException $e) {check_bot($sendCalls===1&&$answerCalls===1,'duplicate cannot call provider');}
$unknownMessage=sps_assistant_message($make(10002,22,'/help'));
$unknown=sps_assistant_claim($unknownMessage,$cfg,$liveNow);
$unknownSubject=cms_external_receipt_subject('telegram.assistant',$unknown['receipt'],$unknown['attempt']);
$unknownSend=static function() use(&$sendCalls) {++$sendCalls;throw new RuntimeException('Unknown delivery');};
try {sps_assistant_run_reserved($unknownMessage,$unknown,$cfg,$answer,$unknownSend);throw new LogicException('Unknown delivery accepted');}
catch(RuntimeException $e) {}
$unknownPhases=cms_query(cms_db(),'SELECT kind FROM core_operation_events WHERE subject=? ORDER BY event_id',[$unknownSubject])->fetchAll(PDO::FETCH_COLUMN);
check_bot($unknownPhases===['external.started','external.claimed'],'ambiguous delivery remains reserved');
check_bot(sps_assistant_claim($unknownMessage,$cfg,$liveNow)['mode']==='ignore','webhook replay ignored');
try {sps_assistant_run_reserved($unknownMessage,$unknown,$cfg,$answer,$unknownSend);throw new LogicException('Uncertain delivery repeated');}
catch(DomainException $e) {check_bot($sendCalls===2,'uncertain delivery not repeated');}
$state=sps_assistant_state_read(cms_db());
check_bot(!str_contains(json_encode($state,JSON_UNESCAPED_UNICODE),'геомеханика'),'questions not persisted');
$oldMessage=sps_assistant_message($make(10003,23,'/help'));
$old=sps_assistant_claim($oldMessage,$cfg,$liveNow+3);
$future=$liveNow+8*86400;
sps_assistant_recover($future);
check_bot(cms_external_attempt_phase(cms_db(),'telegram.assistant',$old['receipt'],$old['attempt'])==='expired','only unclaimed reservations expire');
check_bot(cms_external_attempt_phase(cms_db(),'telegram.assistant',$unknown['receipt'],$unknown['attempt'])==='abandoned','claimed uncertain attempt abandoned, never classified unsent');

sps_assistant_connection('disconnect',[],$api);
check_bot(!sps_bot_assistant_config()['accept']&&!sps_bot_assistant_authorized($cfg['secret']),'disconnect revokes local secret');
sps_digest_bot_control('disable-local','',null,$api);
check_bot(!sps_bot_digest_authorized($d['secret']),'local emergency disable');
sps_bot_remove_token('telegram',static fn()=>null);
check_bot(sps_bot_token('telegram')==='','removal masks environment fallback');
echo "PASS: $n messenger and assistant checks.\n";
