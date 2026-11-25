<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/news-digest/feeds.php';
require_once dirname(__DIR__).'/modules/news-digest/source-read.php';
$n=0;
function adapter_check($ok,$label) {global $n;if (!$ok) throw new LogicException($label);++$n;}
function adapter_reject(callable $fn) {
    try {$fn();} catch (RuntimeException|JsonException $e) {return;}
    throw new LogicException('Invalid response accepted');
}
$geo='https://www.mdpi.com/rss/journal/geotechnics';
$buildings='https://www.mdpi.com/rss/journal/buildings';
adapter_check(sps_digest_journal_issn($geo)==='2673-7094','geo ISSN');
adapter_check(sps_digest_journal_issn($buildings)==='2075-5309','buildings ISSN');
$url=sps_digest_journal_fallback($geo,'auto',10);
adapter_check(parse_url($url,PHP_URL_HOST)==='api.crossref.org' && str_contains($url,'/2673-7094/works?'),'exact journal endpoint');
parse_str(parse_url($url,PHP_URL_QUERY),$params);
adapter_check($params['rows']==='10' && $params['sort']==='published' && $params['filter']==='type:journal-article','explicit search scope');
adapter_check(sps_digest_journal_fallback($geo,'page',10)===null && sps_digest_journal_fallback('https://example.test/rss','rss',10)===null,'no arbitrary fallback');
$item=['type'=>'journal-article','ISSN'=>['2673-7094'],'DOI'=>'10.3390/geotechnics6040100',
    'title'=>['Numerical Modelling of Shaft Lining'],'abstract'=>'<jats:p>Observed shaft lining deformation.</jats:p>',
    'published-online'=>['date-parts'=>[[2026,11,25]]],
    'resource'=>['primary'=>['URL'=>'https://www.mdpi.com/2673-7094/6/4/100']]];
$wrap=static fn($items)=>json_encode(['status'=>'ok','message-type'=>'work-list','message'=>['items'=>$items]],JSON_THROW_ON_ERROR);
$parsed=sps_digest_crossref_parse($wrap([$item]),$geo);
$r=$parsed[0];
adapter_check(count($parsed)===1 && $r['url']===$item['resource']['primary']['URL'],'publisher link');
adapter_check($r['date']==='2026-11-25' && $r['source']===$geo,'original journal and date');
adapter_check($r['source_text']==='Observed shaft lining deformation.' && $r['retrieval']==='crossref','metadata only');
adapter_check(sps_digest_journal_keys($r)===['mdpi:2673-7094/6/4/100','doi:10.3390/geotechnics6040100'],'identity keys');
adapter_check(sps_digest_mdpi_article_key('https://mdpi.com/2673-7094/6/4/100/htm?x=y')==='mdpi:2673-7094/6/4/100','old publisher alias');
adapter_check(sps_digest_mdpi_article_key('https://evil.test/2673-7094/6/4/100')==='','reject foreign host');
$partial=$item;unset($partial['abstract'],$partial['resource']);$partial['published-online']['date-parts']=[[2026,11]];
$r=sps_digest_crossref_parse($wrap([$partial]),$geo)[0];
adapter_check($r['url']==='https://doi.org/10.3390/geotechnics6040100' && $r['date']==='' && $r['source_text']==='','no invented data');
$bad=$item;$bad['ISSN']=['2075-5309'];
adapter_reject(fn()=>sps_digest_crossref_parse($wrap([$bad]),$geo));++$n;
adapter_reject(fn()=>sps_digest_crossref_parse('{"status":"error"}',$geo));++$n;
adapter_check(sps_digest_crossref_parse($wrap([]),$geo)===[],'valid empty result');
$visited=[];
$result=sps_digest_read_source($geo,'rss',10,static function($request) use(&$visited,$geo,$wrap,$item) {
    $visited[]=$request;
    if ($request===$geo) throw new RuntimeException('HTTP 403');
    return $wrap([$item]);
});
adapter_check($visited===[$geo,$url] && $result['fallback']==='Crossref','fallback only after primary failure');
adapter_check($result['errors']===[] && count($result['warnings'])===1 && count($result['lists'][0])===1,'primary failure retained');
adapter_reject(fn()=>sps_digest_read_source($geo,'rss',10,static fn()=>throw new RuntimeException('offline')));++$n;
$event=['@type'=>'Event','url'=>'/webinars/shaft_test','name'=>'Инженерные расчеты крепи','startDate'=>'2026-12-03T10:00:00+03:00','description'=>'Разбор расчета крепи.'];
$events=sps_digest_event_metadata(json_encode(['@graph'=>[$event]],JSON_THROW_ON_ERROR),'https://nelin.ru/','https://nelin.ru/');
adapter_check(count($events)===1 && reset($events)['event_date']==='2026-12-03','structured event');
foreach ([
    array_replace($event,['url'=>'https://evil.test/webinars/shaft_test']),
    array_replace($event,['url'=>'/products/test']),
    array_replace($event,['startDate'=>'3 декабря'])
] as $bad) adapter_check(sps_digest_event_metadata(json_encode($bad),'https://nelin.ru/','https://nelin.ru/')===[],'unsafe or unverified event skipped');
$cancelled=sps_digest_event_metadata(json_encode(array_replace($event,['eventStatus'=>'https://schema.org/EventCancelled','startDate'=>''])), 'https://nelin.ru/','https://nelin.ru/');
adapter_check(count($cancelled)===1 && reset($cancelled)['event_status']==='cancelled','explicit cancellation retained for existing event');
adapter_check(sps_digest_event_url_allowed('https://nelin.ru/webinars/constr%26mech','https://nelin.ru/'),'encoded webinar slug');
adapter_check(sps_digest_event_metadata('{bad','https://nelin.ru/','https://nelin.ru/')===[],'invalid metadata');
if (class_exists('DOMDocument')) {
    $html='<html><body><a href="/webinars/shaft_test"><h3>Инженерные расчеты крепи</h3><time datetime="2026-12-03">3 декабря</time></a></body></html>';
    $items=sps_digest_page_parse($html,'https://nelin.ru/','https://nelin.ru/',true);
    adapter_check(count($items)===1 && $items[0]['event_date']==='2026-12-03','visible standalone webinar card');
    $html='<html><head><script type="application/ld+json">'.json_encode($event).'</script></head><body></body></html>';
    adapter_check(count(sps_digest_page_parse($html,'https://nelin.ru/','https://nelin.ru/',true))===1,'JSON-LD extracted before scripts removed');
} else echo "SKIP: DOM integration (extension unavailable).\n";
echo "PASS: $n adapter checks.\n";
