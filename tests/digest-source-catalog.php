<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/news-digest/source-catalog.php';
$n=0;function scan_check($ok,$msg) {global $n;if (!$ok) throw new LogicException($msg);++$n;}
$next=['sources'=>['https://example.org/rss','https://protect.gost.ru/'],
    'source_types'=>['https://example.org/rss'=>'json','https://protect.gost.ru/'=>'page'],
    'topics'=>['custom'=>['name'=>'Topic','criteria'=>'Criteria']],
    'items'=>['existing'=>['title'=>'Saved']],'telegram_channels'=>['@custom']];
$removed=array_replace($next,['sources'=>['https://example.org/rss']]);
scan_check(!function_exists('sps_digest_upgrade_sources') && !function_exists('sps_digest_added_sources'),'no corporate source injection');
scan_check(sps_digest_policy([])['include']===[] && sps_digest_policy([])['exclude']===[],'neutral default keywords');
scan_check(sps_digest_source_identity('https://example.org/feed/')==='https://example.org/feed','source identity');
scan_check(sps_digest_source_identity('http://publication.pravo.gov.ru/documents/block/foiv090')!==
    sps_digest_source_identity('https://publication.pravo.gov.ru/documents/block/foiv090'),'no former deployment rewrite');
scan_check($next['sources']===['https://example.org/rss','https://protect.gost.ru/'],'only configured sources');
scan_check(count(sps_digest_listing_pages('https://protect.gost.ru/'))===4,'standards listing paths');
scan_check(sps_digest_listing_pages('https://example.org/feed')===['https://example.org/feed'],'generic source');
foreach (['5','10','20','50','100','all'] as $v) scan_check(sps_digest_scan_limit($v)===($v==='all'?null:(int)$v),'valid limit');
foreach ([null,[],0,'-1','101','abc'] as $v) {try {sps_digest_scan_limit($v);throw new LogicException('accepted invalid limit');}catch(InvalidArgumentException $e){++$n;}}
$items=[];for($i=1;$i<=12;$i++)$items[]=['url'=>'https://example.org/'.$i,'date'=>sprintf('2026-11-%02d',$i)];
$items[]=$items[0];$result=sps_digest_scan_select($items,10);
scan_check($result['found']===12 && count($result['entries'])===10 && $result['order']==='date','unique date selection');
scan_check($result['entries'][0]['url']==='https://example.org/12','latest first');
scan_check(count(sps_digest_scan_select($items,null)['entries'])===12,'all returned records');
$items[0]['date']='';$result=sps_digest_scan_select($items,5);
scan_check($result['order']==='source' && $result['entries'][0]['url']==='https://example.org/1','undated retains source order');
scan_check(sps_digest_merge_listings([[1,2,3],[4,5],[6]])===[1,4,6,2,5,3],'all sublists represented');
sps_digest_require_source($next,'https://example.org/rss','json');scan_check(true,'matching source snapshot');
foreach ([$removed,array_replace($next,['source_types'=>[]]),array_replace($next,['sources'=>[]])] as $candidate) {
    try {sps_digest_require_source($candidate,'https://protect.gost.ru/','page');throw new LogicException('stale source accepted');}
    catch (RuntimeException $expected) {scan_check(true,'stale source rejected');}
}
sps_digest_require_source(['sources'=>['https://example.org/rss']],'https://example.org/rss','auto');scan_check(true,'legacy auto source');
echo "PASS: $n neutral source settings, scope and selection checks.\n";
