<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/news-digest/source-catalog.php';
require dirname(__DIR__).'/modules/news-digest/source-revisions.php';
$n=0;
function revision_check($ok,$label) {global $n;if (!$ok) throw new LogicException($label);++$n;}
$source='https://example.test/feed';
$entry=['url'=>'https://example.test/record','source'=>$source,'title'=>'Title','kind'=>'rss','excerpt'=>'Old text','source_text'=>'Old text','date'=>'2026-11-25'];
$old=$entry+['added'=>1,'review'=>['matches'=>[]],'draft'=>['title'=>'Old title'],'published'=>[],'dismissed'=>true,'note'=>'Editor note'];
revision_check(sps_digest_source_refresh($old,$entry,100)===$old,'unchanged input');
$changed=array_replace($entry,['title'=>'Corrected title','excerpt'=>'New text','source_text'=>'New text']);
$next=sps_digest_source_refresh($old,$changed,100);
revision_check($next['title']==='Corrected title' && $next['source_text']==='New text','source replaced');
revision_check($next['url']===$old['url'] && $next['added']===1 && $next['note']==='Editor note' && $next['dismissed']===true,'editorial state preserved');
revision_check($next['review']===null && !isset($next['draft']),'stale AI removed');
revision_check($next['previous_source_revision']===sps_digest_source_revision($old) && $next['source_changed_at']===100,'revision trace');
revision_check(sps_digest_source_refresh($next,$changed,101)===$next,'repeat is idempotent');
foreach ([['published'=>['topic']],['editor_confirmed'=>true],['kind'=>'manual-text'],['kind'=>'telegram-news']] as $state) {
    $locked=array_replace($old,$state);
    revision_check(sps_digest_source_refresh($locked,$changed,100)===$locked,'protected record');
}
revision_check(sps_digest_source_refresh($old,array_replace($changed,['source'=>'https://different.test/feed']),100)===$old,'different source not overwritten');
revision_check(sps_digest_source_refresh($old,array_replace($changed,['kind'=>'crossref','retrieval'=>'crossref']),100)===$old,'fallback not downgrade');
revision_check(sps_digest_source_refresh($old,array_replace($changed,['retrieval'=>'pravo-rss']),100)===$old,'official RSS fallback not downgrade');
revision_check(sps_digest_source_refresh($old,array_replace($changed,['source_text'=>'']),100)===$old,'missing body not overwrite');
$fallback=array_replace($old,['kind'=>'crossref','retrieval'=>'crossref']);
revision_check(sps_digest_source_refresh($fallback,$changed,100)['kind']==='rss','primary may enrich fallback');
revision_check(sps_digest_source_refresh($old,array_replace($changed,['date'=>'']),100)['date']===$old['date'],'missing date preserved');
revision_check(sps_digest_event_key('https://www.nelin.ru/webinars/constr%26mech/?utm_source=x')==='https://nelin.ru/webinars/constr%26mech','stable webinar key');
revision_check(sps_digest_event_key('https://nelin.ru/webinars/constr&mech#part')==='https://nelin.ru/webinars/constr%26mech','encoded alias');
$event=['url'=>'https://nelin.ru/webinars/fixture','source'=>'https://nelin.ru/','title'=>'Webinar','kind'=>'event','date'=>'','event_date'=>'2026-12-04','excerpt'=>'Event description','source_text'=>'Event description','retrieval'=>'json-ld'];
revision_check(!sps_digest_event_inactive($event,'2026-11-26'),'future event');
revision_check(sps_digest_event_inactive($event,'2026-12-05'),'past event');
$cancelled=sps_digest_source_refresh($event,array_replace($event,['event_status'=>'cancelled','event_date'=>'']),100);
revision_check(sps_digest_event_inactive($cancelled,'2026-11-26') && $cancelled['event_date']===$event['event_date'],'explicit cancellation');
$plain=$event;unset($plain['retrieval']);
revision_check(sps_digest_source_refresh($cancelled,$plain,101)===$cancelled,'plain card cannot undo cancellation');
$unknown=$event;
revision_check(sps_digest_source_refresh($cancelled,$unknown,101)===$cancelled,'missing status cannot undo cancellation');
$rescheduled=sps_digest_source_refresh($cancelled,array_replace($event,['event_status'=>'scheduled','event_date'=>'2026-12-12']),102);
revision_check(!sps_digest_event_inactive($rescheduled,'2026-11-26') && $rescheduled['event_date']==='2026-12-12','explicit reschedule');
$postponed=sps_digest_source_refresh($event,array_replace($event,['event_status'=>'postponed']),100);
revision_check(sps_digest_event_inactive($postponed,'2026-11-26'),'postponed event excluded');
revision_check(!sps_digest_event_inactive(['kind'=>'rss','event_status'=>'cancelled'],'2026-11-26'),'news unaffected');
echo "PASS: $n source revision and event lifecycle checks.\n";
