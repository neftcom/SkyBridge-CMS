<?php
// Exercise both shipped serializers with the real shared format helpers.
// The route's content reader is a fixture: no database or network is needed.
if(PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/content-feed-format.php';
require_once dirname(__DIR__).'/modules/feeds/rss.php';
require_once dirname(__DIR__).'/modules/feeds/json.php';
require_once dirname(__DIR__).'/modules/feeds/document.php';
$n=0;
function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function denied(callable $fn): void {
    try {$fn();} catch(UnexpectedValueException|InvalidArgumentException $e) {ck(true,'invalid projection rejected');return;}
    throw new LogicException('Invalid feed projection accepted.');
}
function collect(array $model,string $format): string {
    return implode('',iterator_to_array($format==='rss'?mod_feeds__rss_chunks($model):mod_feeds__json_chunks($model),false));
}
$header=['title'=>'Feed & news','home'=>'https://example.test/','url'=>'https://example.test/feeds/block-7/rss.xml?lang=de','locale'=>'de'];
$a=['url'=>'https://example.test/files/a.pdf','mime_type'=>'application/pdf','size_in_bytes'=>123,'title'=>'A & B'];
$b=['url'=>'https://example.test/files/b.png','mime_type'=>'image/png','size_in_bytes'=>456];
$first=['id'=>'urn:cms:fixture','url'=>'https://example.test/?pi_7=fixture&lang=de#block-7','title'=>'A < B','summary'=>'Short & safe',
    'text'=>"Full\n<script>plain</script>",'language'=>'en','published'=>100,'modified'=>200,'attachments'=>[$a,$a,$b,['url'=>'javascript:alert(1)']]];
$second=array_replace($first,['id'=>'urn:cms:second','title'=>'Empty body','text'=>'','language'=>'de','attachments'=>[]]);
$model=$header+['items'=>[$first,$second]];
$rss=collect($model,'rss');$json=json_decode(collect($model,'json'),true,32,JSON_THROW_ON_ERROR);
ck($json['items'][0]['id']===$first['id']&&str_contains($rss,'<guid isPermaLink="false">'.$first['id'].'</guid>'),'same stable identity');
ck($json['items'][0]['url']===$first['url']&&str_contains($rss,'&amp;lang=de#block-7'),'same address');
ck($json['items'][0]['date_published']===gmdate(DATE_ATOM,100)&&str_contains($rss,'<pubDate>'.gmdate(DATE_RSS,100).'</pubDate>'),'same publication time');
ck($json['items'][0]['date_modified']===gmdate(DATE_ATOM,200)&&str_contains($rss,'<atom:updated>'.gmdate(DATE_ATOM,200).'</atom:updated>'),'same update time');
ck($json['items'][0]['language']==='en'&&str_contains($rss,'<item xml:lang="en">'),'actual item language');
ck($json['items'][0]['content_text']===$first['text']&&$json['items'][0]['summary']===$first['summary'],'full body and summary');
ck(!str_contains($rss,'<script>')&&str_contains($rss,'&amp;lt;script&amp;gt;plain'),'RSS decoded HTML remains escaped');
ck($json['items'][1]['content_text']===$second['summary']&&!isset($json['items'][1]['summary'])&&!isset($json['items'][1]['language'])&&
    str_contains($rss,'<item><title>Empty body</title>')&&str_contains($rss,'<description>Short &amp;amp; safe</description>'),'empty body uses available summary without assigning body language');
ck($json['items'][0]['attachments']===[$a,$b]&&substr_count($rss,'<enclosure ')===1&&substr_count($rss,'<media:content ')===1,'same attachment filter and RSS enclosure rule');
$translatedSummary=array_replace($second,['summary_language'=>'fr']);
$translatedModel=$header+['items'=>[$translatedSummary]];
$translatedJson=json_decode(collect($translatedModel,'json'),true,32,JSON_THROW_ON_ERROR);
ck($translatedJson['items'][0]['language']==='fr'&&$translatedJson['items'][0]['content_text']===$second['summary']&&
    str_contains(collect($translatedModel,'rss'),'<item xml:lang="fr">'),'fallback uses actual summary language in both protocols');
// Field languages may differ after per-field translation fallback.
$mixed=array_replace($first,['title_language'=>'de','summary_language'=>'fr']);
$mixedModel=$header+['items'=>[$mixed]];
$mixedJson=json_decode(collect($mixedModel,'json'),true,32,JSON_THROW_ON_ERROR)['items'][0];
ck($mixedJson['language']==='en'&&$mixedJson['_skybridge_cms']===['title_language'=>'de','summary_language'=>'fr'],'JSON field languages remain distinct');
ck(str_contains(collect($mixedModel,'rss'),'<item xml:lang="en"><title xml:lang="de">'),'RSS title overrides inherited text locale');
$fallback=array_replace($mixed,['text'=>'']);
$fb=$header+['items'=>[$fallback]];
$fbJson=json_decode(collect($fb,'json'),true,32,JSON_THROW_ON_ERROR)['items'][0];
ck($fbJson['language']==='fr'&&$fbJson['_skybridge_cms']===['title_language'=>'de']&&!isset($fbJson['summary']),'empty body uses summary and distinct title locale');
$emptyText=$header+['items'=>[array_replace($mixed,['text'=>'','summary'=>''])]];
$emptyJson=json_decode(collect($emptyText,'json'),true,32,JSON_THROW_ON_ERROR)['items'][0];
ck($emptyJson['language']==='de'&&$emptyJson['content_text']===''&&!isset($emptyJson['_skybridge_cms']),'title-only entry does not claim empty body language');
ck(str_contains(collect($emptyText,'rss'),'<item xml:lang="de"><title>'),'title-only RSS inherits actual title locale');
ck(str_contains($rss,'<description>Feed &amp;amp; news</description>'),'required RSS description fallback');
foreach(['rss','json'] as $format) {
    $generated=$header+['items'=>(static function()use($first,$second){yield $first;yield $second;})()];
    ck(collect($generated,$format)===collect($model,$format),'stream and array agree');
    $empty=collect($header+['items'=>[]],$format);
    ck($format==='rss'?!str_contains($empty,'<item')&&str_ends_with($empty,'</channel></rss>'):json_decode($empty,true)['items']===[],'empty feed');
    foreach([['title'=>''],['locale'=>'EN'],['url'=>'javascript:alert(1)'],['home'=>'https://user@example.test/'],['items'=>false],['description'=>[]]] as $bad)
        denied(fn()=>collect(array_replace($model,$bad),$format));
    foreach([['id'=>''],['url'=>'//example.test/a'],['url'=>'https://user@example.test/a'],['published'=>'100'],['modified'=>null],['language'=>'en_US'],['summary_language'=>'en_US'],['title_language'=>'en_US'],['text'=>[]],['summary'=>"\xff"],['attachments'=>'broken']] as $bad)
        denied(fn()=>collect($header+['items'=>[array_replace($first,$bad)]],$format));
    $seen=0;$lazy=$header+['items'=>(static function()use(&$seen,$first){++$seen;yield $first;++$seen;throw new RuntimeException('fixture interrupted');})()];
    $chunks=$format==='rss'?mod_feeds__rss_chunks($lazy):mod_feeds__json_chunks($lazy);
    $chunks->rewind();ck($seen===0,'header does not materialize items');
    $chunks->next();ck($seen===1,'one row consumed for one item');
    try {$chunks->next();throw new LogicException('Broken source hidden');}
    catch(RuntimeException $e){ck($seen===2&&$e->getMessage()==='fixture interrupted','interrupted stream propagates to core staging guard');}
}
class FeedFixtureDb extends PDO {public function __construct() {}}
function cms_content_locale(): string {return 'de';}
function cms_content_feed_model(PDO $db,int $id,string $format,string $locale,bool $stream=false): ?array {
    ++$GLOBALS['reads'];
    if (!$stream||$locale!=='de'||!in_array($format,['rss','json'],true)) throw new LogicException('Wrong projection request.');
    return $id===7?$GLOBALS['model']:null;
}
$db=new FeedFixtureDb();$reads=0;
denied(fn()=>mod_feeds__document(['id'=>7],$db,'unknown'));
ck($reads===0&&mod_feeds__document(['id'=>7],null,'rss')===['status'=>404,'body'=>'']&&mod_feeds__document(['id'=>'7'],$db,'rss')===['status'=>404,'body'=>''],'invalid route never reads');
ck(mod_feeds__document(['id'=>8],$db,'rss')===['status'=>404,'body'=>'']&&$reads===1,'unavailable projection is not a feed');
foreach(['rss','json'] as $format) {
    $response=mod_feeds__document(['id'=>7],$db,$format);
    ck($response['status']===200&&implode('',iterator_to_array($response['body'],false))===collect($model,$format),'real document adapter uses selected serializer');
}
echo "PASS: $n feed protocol, metadata, stream and route fixture checks.\n";
