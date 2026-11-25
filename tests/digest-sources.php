<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/sps-digest-'.bin2hex(random_bytes(8)));
require_once $source.'/system/storage/paths.php';
require_once $source.'/modules/news-digest/actions.php';
require_once $source.'/modules/news-digest/telegram-input.php';
function check($ok,$label) {if (!$ok) throw new LogicException($label);}
function clean($path) {if (!is_dir($path) || is_link($path)) return;foreach(new FilesystemIterator($path,FilesystemIterator::SKIP_DOTS) as $f){if($f->isDir()&&!$f->isLink())clean($f->getPathname());else unlink($f->getPathname());}rmdir($path);}
mkdir(DR,0700);register_shutdown_function(static fn()=>clean(DR));
foreach (['digest','digest-draft'] as $profile) {
    [$def,$dir,$file]=sps_ai_prompt_paths($profile);
    if (!is_dir($dir)) mkdir($dir,0700,true);
    copy($source.'/data/modules/news-digest/prompts/'.$profile.'.txt',$file);
}
$feed='https://example.test/feed';
sps_digest_settings(['sources'=>"json ".$feed."\ntelegram @engineering\ntelegram-group -1001234567890\ntelegram-editor 12345",
    'topics'=>[['id'=>'engineering','name'=>'Инженерия','criteria'=>'Методы расчетов']]]);
$entry=['url'=>'https://example.test/article','title'=>'Новый расчет','content_text'=>'Испытания','date_published'=>'2026-11-24T10:00:00Z'];
$payload=json_encode(['items'=>[$entry]],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
check(sps_digest_refresh($feed,fn()=>$payload)===1,'JSON import');
check(sps_digest_refresh($feed,fn()=>$payload)===0,'deduplication');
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
$mock=static function($m) {check(!str_contains($m[1]['content'],'t.me'),'AI cannot see Telegram references');return '{"summary":"Описание","matches":[{"topic":"engineering","score":90,"reason":"Расчеты"}]}';};
check(sps_digest_score_next($mock)===$entry['title'] && sps_digest_score_next($mock)===null,'score only independent source');
$draft=static fn()=>'{"title":"Расчет","summary":"Испытания","paragraphs":["Описаны испытания."],"phrase":"расчет","seo_title":"Расчет","description":"Испытания"}';
check(sps_digest_draft_next($draft)===$entry['title'] && sps_digest_draft_next($draft)===null,'draft only independent source');
check(!sps_digest_catalogs(sps_digest_read()),'no automatic publication');
echo "OK: JSON, deduplication, authorized forwarded references, privacy, AI isolation and draft gate.\n";
