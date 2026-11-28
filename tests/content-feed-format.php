<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/content-feed-format.php';
$n=0;
function feed_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Feed check '.($n+1));++$n;}
feed_check(cms_content_feed_config([])===['feed_format'=>'off','feed_size'=>20]);
foreach (['off'=>[],'rss'=>['rss'],'json'=>['json'],'both'=>['rss','json']] as $mode=>$formats)
    feed_check(cms_content_feed_formats(['feed_format'=>$mode])===$formats);
foreach ([['feed_format'=>'bad'],['feed_size'=>0],['feed_size'=>201],['feed_size'=>true],['feed_size'=>[]]] as $bad) {
    try {cms_content_feed_config($bad);throw new LogicException('Invalid feed accepted');}
    catch(InvalidArgumentException $expected) {feed_check(true);}
}
feed_check(cms_content_feed_route('/feeds/block-123/rss.xml')===[123,'rss']);
feed_check(cms_content_feed_route('/feeds/block-123/feed.json')===[123,'json']);
foreach (['/feeds/block-0/rss.xml','/feeds/block-01/rss.xml','/feeds/block-999999999999999999999999/rss.xml','/feeds/block-1/../rss.xml','/feeds/block-1/rss.xml/','/feeds/block-1/rss.xml?lang=en'] as $bad)
    feed_check(cms_content_feed_route($bad)===null);
feed_check(cms_content_feed_path(7,'json','de')==='/feeds/block-7/feed.json?lang=de');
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
echo "PASS: $n content feed format checks.\n";
