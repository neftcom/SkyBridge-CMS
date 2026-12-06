<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/content-feed-format.php';
class Module {
    public static bool $feeds=true;
    public static function enabled($id): bool {return $id==='feeds'&&self::$feeds;}
}
$n=0;
function feed_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Feed check '.($n+1));++$n;}
feed_check(cms_content_feed_config([])===['feed_format'=>'off','feed_size'=>20,'feed_text'=>'summary','feed_attachments'=>0,'feed_title'=>'','feed_description'=>'','feed_order'=>'placement','feed_sources'=>'']);
foreach (['off'=>[],'rss'=>['rss'],'json'=>['json'],'both'=>['rss','json']] as $mode=>$formats)
    feed_check(cms_content_feed_formats(['feed_format'=>$mode])===$formats);
foreach ([['feed_format'=>'bad'],['feed_size'=>0],['feed_size'=>201],['feed_size'=>true],['feed_size'=>[]],['feed_text'=>'html'],['feed_attachments'=>true],['feed_order'=>'bad'],['feed_sources'=>'1 OR 1=1'],['feed_sources'=>[]],['feed_sources'=>'0'],['feed_sources'=>'01'],['feed_sources'=>"1\0"],['feed_title'=>[]],['feed_description'=>str_repeat('x',16385)]] as $bad) {
    try {cms_content_feed_config($bad);throw new LogicException('Invalid feed accepted');}
    catch(InvalidArgumentException $expected) {feed_check(true);}
}
foreach([0,1,'0','1'] as $local) foreach(['auto','deny'] as $global)
    feed_check(cms_content_feed_attachments_enabled(['feed_attachments'=>$local],['feed_attachments'=>$global])===((string)$local==='1'&&$global!=='deny'));
feed_check(!cms_content_feed_attachments_enabled([],[])&&!cms_content_feed_attachments_enabled(['feed_attachments'=>true],[]));
feed_check(cms_content_feed_route('/feeds/block-123/rss.xml')===[123,'rss']);
feed_check(cms_content_feed_route('/feeds/block-123/feed.json')===[123,'json']);
foreach (['/feeds/block-0/rss.xml','/feeds/block-01/rss.xml','/feeds/block-999999999999999999999999/rss.xml','/feeds/block-1/../rss.xml','/feeds/block-1/rss.xml/','/feeds/block-1/rss.xml?lang=en'] as $bad)
    feed_check(cms_content_feed_route($bad)===null);
feed_check(cms_content_feed_path(7,'json','de')==='/feeds/block-7/feed.json?lang=de');
foreach(['pt-br','zh-hant-tw','fil'] as $lang) feed_check(cms_content_feed_path(7,'rss',$lang)==='/feeds/block-7/rss.xml?lang='.$lang);
foreach(['../de','en-','en_US','EN','en&x=1'] as $bad) {try {cms_content_feed_path(7,'rss',$bad);throw new LogicException('Invalid feed language accepted');} catch(InvalidArgumentException $e){feed_check(true);}}
$m=['title'=>'A & B','home'=>'https://example.test/','url'=>'https://example.test/feeds/block-7/rss.xml?lang=en','locale'=>'en','items'=>[
    ['id'=>'urn:cms:fixture','title'=>'A < B','summary'=>'<script> & "text"','url'=>'https://example.test/?pi_7=fixture&lang=en','published'=>100,'modified'=>200]
]];
$json=json_decode(cms_content_feed_render($m,'json'),true,32,JSON_THROW_ON_ERROR);
feed_check($json['version']==='https://jsonfeed.org/version/1.1'&&$json['items'][0]['content_text']===$m['items'][0]['summary']);
$rss=cms_content_feed_render($m,'rss');
feed_check(str_contains($rss,'A &amp; B')&&str_contains($rss,'A &lt; B'));
feed_check(str_contains($rss,'&amp;lt;script&amp;gt; &amp;amp; &amp;quot;text&amp;quot;')&&!str_contains($rss,'<script>'));
feed_check(str_contains($rss,'&amp;lang=en')&&str_contains($rss,'isPermaLink="false"'));
feed_check(!str_contains(cms_content_feed_render(array_replace($m,['items'=>[]]),'rss'),'<item>'));
feed_check(cms_content_feed_source_ids("12, 8\n12\t3")===[12,8,3]);
feed_check(cms_content_feed_config(['feed_sources'=>'2 1 2'])['feed_sources']==="2\n1");
feed_check(cms_html_plain_text('<p>First &amp; second</p><p>&lt;script&gt; text</p><script>hidden</script>')==="First & second\n<script> text");
feed_check(cms_html_plain_text('<table><tr><td>A</td><td>B</td></tr></table>')==="A\tB");
$custom=cms_content_feed_config(['feed_title'=>' Title ','feed_description'=>'Description & <text>']);
feed_check($custom['feed_title']==='Title'&&$custom['feed_description']==='Description & <text>');
$described=$m+['description'=>$custom['feed_description']];
feed_check(json_decode(cms_content_feed_render($described,'json'),true)['description']==='Description & <text>');
feed_check(str_contains(cms_content_feed_render($described,'rss'),'<description>Description &amp;amp; &amp;lt;text&amp;gt;</description>'));
$a=['url'=>'https://example.test/files/a.pdf','mime_type'=>'application/pdf','size_in_bytes'=>123,'title'=>'A & B'];
$b=['url'=>'https://example.test/files/b.png','mime_type'=>'image/png','size_in_bytes'=>456];
$bad=['url'=>'javascript:alert(1)','mime_type'=>'text/html','size_in_bytes'=>0];
$m['items'][0]+= ['text'=>"Full\n<script>plain</script>",'language'=>'en','attachments'=>[$a,$a,$b,$bad]];
$json=json_decode(cms_content_feed_render($m,'json'),true,32,JSON_THROW_ON_ERROR);
feed_check($json['items'][0]['content_text']===$m['items'][0]['text']&&$json['items'][0]['summary']===$m['items'][0]['summary']);
feed_check($json['items'][0]['attachments']===[$a,$b]);
$rss=cms_content_feed_render($m,'rss');
feed_check(substr_count($rss,'<enclosure ' )===1&&substr_count($rss,'<media:content ' )===1);
feed_check(str_contains($rss,'length="123"')&&str_contains($rss,'fileSize="456"')&&!str_contains($rss,'javascript:'));
feed_check(str_contains($rss,'&amp;lt;script&amp;gt;plain')&&!str_contains($rss,'<script>'));
foreach([array_replace($a,['url'=>'https://user@host.test/files/a.pdf']),array_replace($a,['url'=>'https://host.test/private/a.pdf']),array_replace($a,['size_in_bytes'=>-1]),array_replace($a,['mime_type'=>'image/png" bad="'])] as $invalid)
    feed_check(!cms_content_feed_attachment_valid($invalid));
$generated=$m;$generated['items']=(static function()use($m){yield from $m['items'];})();
feed_check(cms_content_feed_render($generated,'json')===cms_content_feed_render($m,'json'));
feed_check(cms_content_feed_provider('rss')==='feeds'&&cms_content_feed_provider('json')==='feeds');
$cfg=['feed_format'=>'both'];
Module::$feeds=false;
feed_check(cms_content_feed_formats($cfg)===[]&&cms_content_feed_selection($cfg)===['rss','json']);
feed_check(!cms_content_feed_controls($cfg,[])['rss']['effective']&&!cms_content_feed_controls($cfg,[])['json']['effective']);
foreach(['rss','json'] as $format) {
    try {cms_content_feed_render($m,$format);throw new LogicException('Disabled provider rendered');}
    catch(InvalidArgumentException $expected) {feed_check(true);}
}
Module::$feeds=true;
feed_check(cms_content_feed_formats($cfg)===['rss','json']);
echo "PASS: $n content feed format checks.\n";
