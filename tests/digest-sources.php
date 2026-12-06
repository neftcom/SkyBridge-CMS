<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/sps-digest-'.bin2hex(random_bytes(8)));
require_once $source.'/system/storage/paths.php';
require_once $source.'/modules/news-digest/actions.php';
require_once $source.'/modules/news-digest/telegram-input.php';
require_once $source.'/modules/news-digest/content-import.php';
function check($ok,$label) {if (!$ok) throw new LogicException($label);}
function clean($path) {if (!is_dir($path) || is_link($path)) return;foreach(new FilesystemIterator($path,FilesystemIterator::SKIP_DOTS) as $f){if($f->isDir()&&!$f->isLink())clean($f->getPathname());else unlink($f->getPathname());}rmdir($path);}
mkdir(DR,0700);register_shutdown_function(static fn()=>clean(DR));
$feed='https://example.test/feed';
sps_digest_settings(['sources'=>"json ".$feed."\ntelegram @engineering\ntelegram-group -1001234567890\ntelegram-editor 12345",
    'topics'=>[['id'=>'engineering','name'=>'Инженерия','criteria'=>'Методы расчетов']]]);
$entry=['url'=>'https://example.test/article','title'=>'Новый расчет крепи ствола','content_text'=>'Инженерные испытания крепи ствола','date_published'=>'2026-11-24T10:00:00Z'];
$payload=json_encode(['items'=>[$entry]],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
sps_digest_save_policy(['sections'=>array_keys(sps_digest_sections_labels()),'include_words'=>'','exclude_words'=>'']);
$beforeProbe=sps_digest_read();
$probe=sps_digest_probe_source($feed,fn()=>$payload);
check($probe['found']===1 && $probe['source']===$feed && sps_digest_read()===$beforeProbe,'probe does not import or modify the queue');
check(sps_digest_refresh($feed,fn()=>$payload)===1,'JSON import');
$catalog=sps_digest_dir().'/catalog.dat';$previous=sps_digest_read();
check(sps_digest_refresh($feed,fn()=>$payload)===0,'deduplication');
$after=sps_digest_read();check($after['items']===$previous['items']&&$after['source_observations'][$feed]['added']===0,'duplicate import retains items and records the new check');
$known=sps_digest_read();
$late=json_encode(['items'=>[array_replace($entry,['url'=>'https://example.test/late'])]]);
try {
    sps_digest_scan_source($feed,10,static function() use($late) {
        sps_digest_change(static function(&$state) {$state['sources']=[];});
        return $late;
    });
    throw new LogicException('removed source imported');
} catch (RuntimeException $expected) {check(!isset(sps_digest_read()['items'][hash('sha256','https://example.test/late')]),'removed source response rejected');}
sps_digest_change(static function(&$state) use($known) {$state=$known;});
try {
    sps_digest_scan_source($feed,10,static function() use($late,$feed) {
        sps_digest_change(static function(&$state) use($feed) {$state['source_types'][$feed]='rss';});
        return $late;
    });
    throw new LogicException('changed parser imported');
} catch (RuntimeException $expected) {check(!isset(sps_digest_read()['items'][hash('sha256','https://example.test/late')]),'changed source type rejected');}
sps_digest_change(static function(&$state) use($known) {$state=$known;});$known=sps_digest_read();
foreach (['sources'=>"\xff",'topics'=>'bad','telegram_ai_permissions'=>"\xff"] as $key=>$badValue) {
    try {sps_digest_settings(array_replace(['sources'=>'json '.$feed],[$key=>$badValue]));throw new LogicException('Malformed setting accepted');}
    catch (InvalidArgumentException $expected) {check(sps_digest_read()===$known,'malformed settings leave catalog intact');}
}
try {sps_digest_settings(['sources'=>'json '.$feed."\nrss ".$feed]);throw new LogicException('ambiguous source accepted');}
catch (InvalidArgumentException $expected) {check(sps_digest_read()===$known,'conflicting source types rejected');}

$channel=['type'=>'channel','username'=>'Engineering','id'=>-1001111111111];
$forward=['message'=>['chat'=>['type'=>'supergroup','id'=>-1001234567890],'from'=>['id'=>12345,'is_bot'=>false],
    'forward_origin'=>['type'=>'channel','chat'=>$channel,'message_id'=>7,'date'=>1795525200],
    'text'=>'This must never be retained or sent to AI.']];
check(sps_digest_telegram_update($forward)===1,'authorized forward');
check(sps_digest_telegram_update($forward)===0,'forward deduplication');
$bad=$forward;$bad['message']['from']['id']=1;$bad['message']['forward_origin']['message_id']=8;
check(sps_digest_telegram_update($bad)===0,'unauthorized sender');
$bad=$forward;$bad['message']['chat']['id']=-1002222222222;$bad['message']['forward_origin']['message_id']=8;
check(sps_digest_telegram_update($bad)===0,'unauthorized group');
$bad=$forward;unset($bad['message']['forward_origin']);check(sps_digest_telegram_update($bad)===0,'normal group message rejected');
$tg=sps_digest_read()['items'][hash('sha256','https://t.me/engineering/7')];
check(!isset($tg['source_text']) && !str_contains(json_encode($tg),'must never') && !sps_digest_ai_allowed($tg),'reference only');
check(sps_digest_telegram_authorized(str_repeat('a',32),str_repeat('a',32))&&!sps_digest_telegram_authorized('',''),'webhook authentication');
$mock=static function($m) {check(!str_contains($m[1]['content'],'t.me'),'AI cannot see Telegram references');return '{"summary":"Описание","matches":[{"topic":"engineering","score":90,"reason":"Расчет крепи ствола","evidence":"Новый расчет крепи ствола"}]}';};
check(sps_digest_score_next($mock)===$entry['title'] && sps_digest_score_next($mock)===null,'score only independent source');
$draft=static fn()=>'{"title":"Расчет","summary":"Испытания","paragraphs":["Описаны испытания."],"phrase":"расчет","seo_title":"Расчет","description":"Испытания"}';
check(sps_digest_draft_next($draft)===$entry['title'] && sps_digest_draft_next($draft)===null,'draft only independent source');
$scored=sps_digest_read();$entryId=hash('sha256',$entry['url']);
$modified=$scored;$modified['topics']['engineering']['criteria']='Другие критерии';
check(!sps_digest_draft_current($scored['items'][$entryId],$modified),'draft not current after changed criteria');
check(sps_digest_draft_current($scored['items'][$entryId],$scored),'same criteria preserve draft');
$type=cms_content_type(cms_db(),'news');
$receipt=sps_digest_transfer_to_core($entryId,sps_digest_candidate_revision($scored['items'][$entryId]),'news',$type['revision']);
check(cms_content_entry(cms_db(),$receipt['entry_id'])['state']==='draft','transferred, not published');
try {sps_digest_ready_candidate($entryId,$scored);throw new LogicException('Transferred candidate offered again');}
catch (RuntimeException $expected) {check(true,'receipt closes candidate');}
check(isset(sps_digest_receipts()[$entryId]),'receipt in common store');
// Simulate moderation while the model is processing the same material.
$race=array_replace($entry,['url'=>'https://example.test/race','title'=>'Отдельная проверка крепи','content_text'=>'Другой источник. Новый расчет крепи ствола']);
sps_digest_import_result(sps_digest_json(json_encode(['items'=>[$race]]),$feed));
$raceId=hash('sha256',$race['url']);
try {
    sps_digest_score_next(static function($messages) use($raceId,$mock) {
        sps_digest_moderate($raceId,'dismiss');return $mock($messages);
    },$raceId);
    throw new LogicException('Dismissed result reported as saved');
} catch (RuntimeException $expected) {
    $rejected=sps_digest_read()['items'][$raceId];
    check($rejected['dismissed'] && $rejected['review']===null,'dismissal during score preserves moderation');
}
sps_digest_moderate($raceId,'return');
check(sps_digest_score_next($mock,$raceId)===$race['title'],'returned candidate can be scored');
try {
    sps_digest_draft_next(static function() use($raceId,$draft) {
        sps_digest_moderate($raceId,'dismiss');return $draft();
    },$raceId);
    throw new LogicException('Dismissed draft reported as saved');
} catch (RuntimeException $expected) {
    $rejected=sps_digest_read()['items'][$raceId];
    check($rejected['dismissed'] && empty($rejected['draft']),'dismissal during drafting preserves moderation');
}
// Exact source/context authorization enables the same scoring and draft pipeline.
// Use dynamically dated permission, independent of the test machine's clock.
$grant='-1001111111111 | -1001234567890 | '.gmdate('Y-m-d',time()+86400).' | fixture: affirmative source and context authorization';
$settings=['sources'=>"json ".$feed."\ntelegram @engineering\ntelegram-group -1001234567890\ntelegram-editor 12345",
    'topics'=>[['id'=>'engineering','name'=>'Инженерия','criteria'=>'Методы расчетов']],
    'telegram_ai_permissions'=>$grant];
try {sps_digest_settings($settings);throw new LogicException('Unconfirmed authorization accepted');}
catch (InvalidArgumentException $e) {check(str_contains($e->getMessage(),'Подтвердите'),'confirmation required');}
sps_digest_settings($settings+['telegram_ai_confirmed'=>'1']);
$tgId=hash('sha256','https://t.me/engineering/7');
check(!sps_digest_ai_allowed(sps_digest_read()['items'][$tgId]),'reference requires reforward');
$forward['message']['text']='Инженерные испытания. Результат опубликован.';
check(sps_digest_telegram_update($forward)===1,'reference upgraded from authorized reforward');
check(sps_digest_telegram_update($forward)===0,'authorized duplicate ignored');
$tg=sps_digest_read()['items'][$tgId];
check($tg['kind']==='telegram-news' && sps_digest_ai_allowed($tg) && $tg['source_text']===$forward['message']['text'],'authorized source text');
$tgScore=static function($m) {
    check(str_contains($m[1]['content'],'Инженерные испытания') || str_contains($m[1]['content'],'\u0418\u043d\u0436\u0435\u043d\u0435\u0440\u043d\u044b\u0435'),'authorized excerpt only');
    return '{"summary":"Испытания","matches":[{"topic":"engineering","score":92,"reason":"Инженерные испытания","evidence":"Инженерные испытания"}]}';
};
check(sps_digest_score_next($tgScore)===$tg['title'],'same scoring for Telegram');
check(sps_digest_draft_next($draft)===$tg['title'],'same draft preparation for Telegram');
check(sps_digest_draft_current(sps_digest_read()['items'][$tgId]),'draft ready for moderator');
$old=sps_digest_read()['items'][$tgId];
$bad=$forward;$bad['message']['forward_origin']['chat']['id']=-1009999999999;$bad['message']['forward_origin']['message_id']=9;
check(sps_digest_telegram_update($bad)===1,'unapproved channel yields reference');
check(!sps_digest_ai_allowed(sps_digest_read()['items'][hash('sha256','https://t.me/engineering/9')]),'approval cannot be reused by another channel');
$settings['telegram_ai_permissions']='';sps_digest_settings($settings);
$revoked=sps_digest_read()['items'][$tgId];
check($revoked['kind']==='telegram-reference' && !isset($revoked['source_text'],$revoked['draft']) &&
    !sps_digest_ai_allowed($old) && !sps_digest_draft_current($old),'revocation blocks stale draft and purges source');
check(cms_content_entry(cms_db(),$receipt['entry_id'])['state']==='draft','no automatic publication');
// A journal article found via RSS and later via Crossref retains its ID,
// editorial state and original text. Alias enrichment must not add a row.
$journal='https://www.mdpi.com/rss/journal/geotechnics';
$rss=['url'=>'https://www.mdpi.com/2673-7094/6/4/100/htm','source'=>$journal,'title'=>'Shaft lining test','date'=>'2026-11-25','kind'=>'rss','excerpt'=>'Original text','source_text'=>'Original text'];
$first=sps_digest_import_result([$rss]);
check($first['added']===1,'journal fixture created');
$id=$first['ids'][0];
$alternative=array_replace($rss,['url'=>'https://www.mdpi.com/2673-7094/6/4/100','kind'=>'crossref','doi'=>'10.3390/geotechnics6040100','retrieval'=>'crossref','source_text'=>'Alternative text']);
$second=sps_digest_import_result([$alternative]);
check($second['added']===0 && $second['ids']===[$id],'publisher alias retains ID');
$third=sps_digest_import_result([array_replace($alternative,['url'=>'https://doi.org/10.3390/geotechnics6040100'])]);
check($third['added']===0 && $third['ids']===[$id],'DOI alias retains ID');
$stored=sps_digest_read()['items'][$id];
check($stored['source_text']==='Original text' && $stored['doi']==='10.3390/geotechnics6040100','source preserved and identity enriched');
$law=['url'=>'https://publication.pravo.gov.ru/File/Pdf?eoNumber=0001202611250001','source'=>'https://publication.pravo.gov.ru/documents/block/foiv090','title'=>'Правила изысканий','date'=>'2026-11-25','kind'=>'page','excerpt'=>'Требования','source_text'=>'Требования'];
$first=sps_digest_import_result([$law]);
$second=sps_digest_import_result([array_replace($law,['url'=>'https://publication.pravo.gov.ru/document/0001202611250001','kind'=>'rss'])]);
check($first['added']===1 && $second['added']===0 && $first['ids']===$second['ids'],'legal document aliases preserve queue ID');
$doc=['url'=>'https://example.test/revision','source'=>$feed,'title'=>'Initial publication','date'=>'2026-11-25','kind'=>'json','excerpt'=>'Initial text','source_text'=>'Initial text'];
$first=sps_digest_import_result([$doc]);$docId=$first['ids'][0];
sps_digest_change(static function(&$state) use($docId) {$state['items'][$docId]['review']=['fixture'=>true];$state['items'][$docId]['draft']=['fixture'=>true];});
$before=sps_digest_read()['items'][$docId];
$unchanged=sps_digest_import_result([$doc]);
check($unchanged['updated']===0 && sps_digest_read()['items'][$docId]===$before,'unchanged source does not invalidate AI');
$changed=sps_digest_import_result([array_replace($doc,['title'=>'Corrected publication','excerpt'=>'Corrected text','source_text'=>'Corrected text'])]);
$after=sps_digest_read()['items'][$docId];
check($changed['updated']===1 && $changed['ids']===[$docId] && $after['review']===null && !isset($after['draft']),'source update invalidates old AI, keeps ID');
$event=['url'=>'https://nelin.ru/webinars/fixture','source'=>'https://nelin.ru/','title'=>'Event fixture','date'=>'','event_date'=>'2099-12-01','kind'=>'event','excerpt'=>'Fixture','source_text'=>'Fixture','retrieval'=>'json-ld'];
$first=sps_digest_import_result([$event]);$eventId=$first['ids'][0];
$cancel=sps_digest_import_result([array_replace($event,['url'=>'https://www.nelin.ru/webinars/fixture/','event_status'=>'cancelled','event_date'=>''])]);
check($cancel['updated']===1 && $cancel['inactive']===1 && $cancel['ids']===[] && !sps_digest_source_ready(sps_digest_read()['items'][$eventId],sps_digest_read()),'cancellation updates same event and hides candidate');
$reschedule=sps_digest_import_result([array_replace($event,['event_status'=>'scheduled','event_date'=>'2099-12-02'])]);
check($reschedule['ids']===[$eventId] && sps_digest_read()['items'][$eventId]['event_date']==='2099-12-02'&&sps_digest_source_ready(sps_digest_read()['items'][$eventId],sps_digest_read()),'rescheduling restores candidate');
// A claimed but unconfirmed model attempt is not automatically repeated.
$attemptCalls=0;
$unknown=static function() use(&$attemptCalls) {check(!cms_db()->inTransaction(),'digest transport outside transaction');++$attemptCalls;throw new RuntimeException('Unknown provider result');};
try {sps_digest_score_next($unknown,$docId);throw new LogicException('Unknown digest result accepted');}
catch(RuntimeException $e) {}
$pointer=sps_digest_read()['items'][$docId]['ai_attempts']['selection'];
check(cms_external_attempt_phase(cms_db(),'news-digest.selection',$docId,$pointer['attempt'])==='claimed','unknown remains claimed');
check(sps_digest_score_next($unknown,$docId)===null&&$attemptCalls===1,'same input never replayed');
sps_digest_ai_retry($docId,'selection',$pointer['attempt']);
check(cms_external_attempt_phase(cms_db(),'news-digest.selection',$docId,$pointer['attempt'])==='abandoned','explicit retry abandons old attempt');
try {sps_digest_ai_retry($docId,'selection',$pointer['attempt']);throw new LogicException('Stale retry accepted');}catch(DomainException $e) {}
check(sps_digest_score_next($mock,$docId)==='Corrected publication','new attempt can complete');
check(!isset(sps_digest_read()['items'][$docId]['ai_attempts']['selection']),'successful result removes pointer');
echo "OK: JSON, deduplication, authorized forwarded references, scoped permissions, shared AI pipeline, revocation, explicit retry and draft gate.\n";
