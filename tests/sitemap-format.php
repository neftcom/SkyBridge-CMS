<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/sitemap/format.php';
$count=0;
function sitemap_check(bool $ok): void {global $count;if (!$ok) throw new LogicException('Sitemap test '.($count+1).' failed.');++$count;}
$origin='https://example.test';$index=$origin.'/sitemap.xml?lang=fr';
$rows=[];
for($i=1;$i<=5;++$i) $rows[]=['url'=>$origin.'/p'.$i.'?a=1&b=2','modified'=>1700000000];
$summary=cms_sitemap_summary($rows,$index,2);
sitemap_check($summary['total']===5&&$summary['parts']===3&&$summary['included']===0&&$summary['kind']==='sitemapindex');
sitemap_check($summary['xml']===(class_exists('DOMDocument')?'ok':'unavailable'));
$doc=cms_sitemap_document($rows,$index,2,2);
sitemap_check($doc['total']===null&&$doc['included']===2&&$doc['kind']==='urlset');
$xml=cms_sitemap_render($rows,$index,null,2);
sitemap_check($summary['bytes']===strlen($xml));
sitemap_check(str_contains($xml,'<sitemapindex ')&&substr_count($xml,'<sitemap>')===3);
sitemap_check(str_contains($xml,'?lang=fr&amp;part=3'));
foreach([1=>2,2=>2,3=>1] as $part=>$n) {
    $xml=cms_sitemap_render($rows,$index,$part,2);
    sitemap_check(substr_count($xml,'<url>')===$n&&str_contains($xml,'<urlset '));
    sitemap_check(str_contains($xml,'/p'.(($part-1)*2+1).'?a=1&amp;b=2'));
}
sitemap_check(cms_sitemap_render($rows,$index,4,2)===null);
sitemap_check(str_contains(cms_sitemap_render(array_slice($rows,0,2),$index,null,2),'<urlset '));
sitemap_check(str_contains(cms_sitemap_render([],$index,null,2),'</urlset>'));
sitemap_check(cms_sitemap_render([],$index,2,2)===null);
sitemap_check(str_contains(cms_sitemap_render($rows,$index,1,2),'<lastmod>2023-11-14T22:13:20+00:00</lastmod>'));
foreach(['https://other.test/x',$origin.'/bad#frag',$origin.'/x y'] as $url) {
    try {cms_sitemap_render([['url'=>$url]],$index);throw new LogicException('Invalid URL accepted');}
    catch(RuntimeException $e){sitemap_check(true);}
}
foreach(['pt-br','zh-hant-tw','fil'] as $language)
    sitemap_check(str_contains(cms_sitemap_render($rows,$origin.'/sitemap.xml?lang='.$language,null,2),'?lang='.$language.'&amp;part=3'));
foreach(['en-US','en-','../en','en&part=1','x','en_uk'] as $bad) {
    try {cms_sitemap_render($rows,$origin.'/sitemap.xml?lang='.$bad);throw new LogicException('Invalid locale accepted');}
    catch(InvalidArgumentException $e){sitemap_check(true);}
}
$visits=0;$source=static function() use($rows,&$visits): iterable {foreach($rows as $row) {++$visits;yield $row;}};
$inputs=[['number'=>1,'size'=>2],['number'=>2,'size'=>2],['number'=>999,'size'=>2],['number'=>2,'size'=>3],['number'=>1,'size'=>2]];
$slices=cms_iterable_pages($source(),$inputs);
sitemap_check($visits===5&&count($slices)===5);
sitemap_check($slices[0]===['items'=>array_slice($rows,0,2),'number'=>1,'pages'=>3]);
sitemap_check($slices[1]===['items'=>array_slice($rows,2,2),'number'=>2,'pages'=>3]);
sitemap_check($slices[2]===['items'=>array_slice($rows,4),'number'=>3,'pages'=>3]);
sitemap_check($slices[3]===['items'=>array_slice($rows,3),'number'=>2,'pages'=>2]);
sitemap_check($slices[0]===$slices[4]);
sitemap_check(cms_iterable_pages([], [['number'=>9,'size'=>2]])===[['items'=>[],'number'=>1,'pages'=>1]]);
try {cms_iterable_pages($source(),[['number'=>1,'size'=>0]]);throw new LogicException('Invalid size accepted');}catch(InvalidArgumentException $e){sitemap_check(true);}
sitemap_check(cms_xml_escape('a&b<"')==='a&amp;b&lt;&quot;');
$visits=0;
$batch=cms_sitemap_documents($source(),$index,[null,2,2,1,99,null],2);
sitemap_check($visits===5&&count($batch)===6&&$batch[0]===$batch[5]&&$batch[1]===$batch[2]&&$batch[4]['body']===null);
foreach([null,2,2,1,99,null] as $i=>$part) sitemap_check($batch[$i]===cms_sitemap_document($rows,$index,$part,2));
$visits=0;$batch=cms_sitemap_documents($source(),$index,[1,1],2);
sitemap_check($visits===2&&$batch[0]===$batch[1]&&$batch[0]['included']===2);
$visits=0;$batch=cms_sitemap_documents($source(),$index,[2,1],2);
sitemap_check($visits===4&&$batch[0]['included']===2&&$batch[1]['included']===2);
$empty=cms_sitemap_documents([],$index,[null,1,2],2);
sitemap_check($empty[0]['body']===$empty[1]['body']&&$empty[2]['body']===null&&$empty[0]['total']===0);
foreach([[0],[-1],['1'],[[]]] as $bad) {
    try {cms_sitemap_documents($rows,$index,$bad,2);throw new LogicException('Invalid part accepted');}
    catch(InvalidArgumentException $e){sitemap_check(true);}
}
// Common pagination retains its original result shape; optional total is
// the number of visited rows, not just the requested slice.
$total=-1;$rows=(static function(): iterable {foreach(range(1,7) as $n) yield $n;})();
$pages=cms_iterable_pages($rows,[['number'=>99,'size'=>3],['number'=>1,'size'=>2]],$total);
sitemap_check($total===7&&$pages===[['items'=>[7],'number'=>3,'pages'=>3],['items'=>[1,2],'number'=>1,'pages'=>4]]);
sitemap_check(cms_iterable_pages([], [['number'=>9,'size'=>2]],$total)===[['items'=>[],'number'=>1,'pages'=>1]]&&$total===0);
echo "PASS: $count sitemap XML, common pagination and escaping checks.\n";
