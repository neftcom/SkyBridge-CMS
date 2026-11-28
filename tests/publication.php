<?php
// Offline checks in an isolated copy of the site's fixture data.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/sps-test-'.bin2hex(random_bytes(8)));
define('JSON_FLAGS', JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
function treeCopy($from,$to) {
    if (is_dir($from)) {
        mkdir($to,0700,true);
        foreach (array_diff(scandir($from),['.','..']) as $f) treeCopy($from.'/'.$f,$to.'/'.$f);
    } else copy($from,$to);
}
function cleanTree($dir) {
    foreach (array_diff(scandir($dir),['.','..']) as $f) {
        $p=$dir.'/'.$f; is_dir($p)?cleanTree($p):unlink($p);
    }
    rmdir($dir);
}
function check($truth,$msg) { if (!$truth) throw new RuntimeException($msg); }
mkdir(DR,0700);
register_shutdown_function(static function () { cleanTree(DR); });
treeCopy($source.'/data/pages', DR.'/data/pages');
foreach (['modules','logs','temp','history','navigation'] as $folder) mkdir(DR.'/data/'.$folder);
mkdir(DR.'/modules');
foreach (['newstape','jobs','scientific','events','experts','gratitude','mod.sitemap','site-editor','news-digest'] as $mod)
    treeCopy($source.'/data/modules/'.$mod,DR.'/data/modules/'.$mod);
require $source.'/system/function.dat';
require $source.'/system/record-fields.php';
require $source.'/system/classes/System.dat';
require $source.'/system/classes/Page.dat';
require $source.'/system/classes/Module.dat';
// Exercise the same registered public hooks as the installed site.
foreach (Module::registry() as $module=>$definition) if (in_array('integration_page',$definition['hooks'],true)) {
    $dir=DR.'/modules/'.$module;
    if (!is_dir($dir)) mkdir($dir,0700,true);
    $handler=DR.'/'.Module::hookFile($module,'integration_page');
    if (!is_dir(dirname($handler))) mkdir(dirname($handler),0700,true);
    file_put_contents($handler,'<?php return "";');
}
require $source.'/modules/telegram/client.php';
require $source.'/modules/newstape/storage.php';
require $source.'/modules/newstape/attachments.php';
$Config=(object)['indexPage'=>'index','header'=>'Test','slogan'=>''];
putenv('SPS_SITE_URL=https://example.test');
function urls() {
    $xml=simplexml_load_string(sps_sitemap_xml());
    $xml->registerXPathNamespace('s','http://www.sitemaps.org/schemas/sitemap/0.9');
    return array_map('strval',$xml->xpath('//s:loc'));
}
// Same checked list is consumed by archive, preview, search and feed metadata.
foreach (sps_feed_modules() as $key=>$kind) {
    $page=sps_feed_section($kind);$rows=sps_site_rows($kind);
    $records=iterator_to_array(sps_records($page),false);
    check($records===iterator_to_array(sps_records($page,false,null,$rows),false),$kind.' shared index');
    check(array_column(array_reverse($records),'id')===array_column(iterator_to_array(sps_records($page,false,count($records),$rows),false),'id'),$kind.' latest order');
    check(iterator_to_array(sps_records($page,false,0,$rows),false)===[],$kind.' zero limit');
    foreach ($records as $record) if ($kind==='events') {
        check($record['event']===sps_event_fields(sps_module_data($kind).'/cfg_'.$record['id'].'.dat'),'event metadata retained');
        $raw=trim($record['event']['data_event']);
        $date=sps_pub_event_date($record,new DateTimeZone('Europe/Moscow'));
        check($date===null||$date->format('d.m.Y')===$raw,'strict event date');
    }
}
$zone=new DateTimeZone('Europe/Moscow');
check(sps_pub_event_date(['event'=>['data_event'=>'31.02.2026']],$zone)===null,'invalid event date');
check(sps_pub_event_date(['event'=>['data_event'=>'28.02.2026']],$zone)?->format('d.m.Y')==='28.02.2026','valid event date');
// Check that the already-read index is sufficient, and that new reads remain live.
$newsPage=sps_feed_section('newstape');$newsRows=sps_site_rows('newstape');
$newsRecords=iterator_to_array(sps_records($newsPage,false,null,$newsRows),false);
$Config->indexPage='news';
try {
    $rootRecords=iterator_to_array(sps_records($newsPage,false,null,$newsRows),false);
    check(count($rootRecords)===count($newsRecords),'homepage record count');
    foreach ($rootRecords as $i=>$record) {
        check($record['url']==='https://example.test/?id-news='.rawurlencode($record['id']),'root query URL');
        check($record['guid']===$newsRecords[$i]['guid'],'stable feed identity');
    }
    $rootFeed=json_decode(sps_feed('news','json'),true,512,JSON_THROW_ON_ERROR);
    check($rootFeed['home_page_url']==='https://example.test/','feed homepage URL');
} finally {$Config->indexPage='index';}
$handler=DR.'/modules/publication/integration_page.php';
rename($handler,$handler.'.old');
try {
    check(sps_feed_section('newstape')===null && sps_feed('news','json')===null,'missing public handler suppresses feed');
    check(!isset(sps_sections()['news']),'missing public handler excluded from public sections');
} finally {rename($handler.'.old',$handler);}
$newsIndex=sps_module_data('newstape').'/list.dat';
$originalIndex=file_get_contents($newsIndex);
try {
    file_put_contents($newsIndex,'');
    check(iterator_to_array(sps_records($newsPage,false,null,$newsRows),false)===$newsRecords,'passed index reused');
    check(iterator_to_array(sps_records($newsPage),false)===[],'fresh read sees empty index');
    file_put_contents($newsIndex,"repeat^Title\nrepeat^Title\n");
    try {sps_site_rows('newstape');throw new LogicException('duplicate accepted');}
    catch(RuntimeException $expected) {}
} finally {file_put_contents($newsIndex,$originalIndex);}
check(sps_xml("A\x01B & C")==="A\u{FFFD}B &amp; C",'XML disallowed character replacement');
require_once $source.'/modules/sps-expert/page-tabs.php';
// A passed-in article snapshot yields the same public body as a fresh read.
$companyRecord=sps_article_read(DR.'/data/pages/page_company.dat');
check(Page::contentDat('company',$companyRecord)===Page::contentDat('company'),'reuse existing page record');
$anchors=['service-1','service-3','absent-anchor',''];
$anchorLinks=sps_site_tab_links('company','services',$anchors);
foreach ($anchors as $anchor) check($anchorLinks[$anchor]===sps_site_tab_link('company','services',$anchor),'bulk anchor equals individual anchor');
$initial=urls();
check(count($initial)===count(array_unique($initial)) && in_array('https://example.test/company',$initial,true),'sitemap baseline');
foreach (sps_feed_modules() as $key=>$module) {
    $rss=simplexml_load_string(sps_feed($key,'rss'));
    $json=json_decode(sps_feed($key,'json'),true,512,JSON_THROW_ON_ERROR);
    check($json['version']==='https://jsonfeed.org/version/1.1' && count($rss->channel->item)===count($json['items']) && count($json['items'])>0,$key.' shape');
    foreach ($json['items'] as $i=>$item) check($item['url']===(string)$rss->channel->item[$i]->link && in_array($item['url'],$initial,true) && $item['title']!=='' && $item['content_text']!=='',$key.' entries');
}
// Administrative feed settings are read afresh, including zero entries.
$newsSettings=sps_module_settings('newstape');
try {
    sps_module_settings_save('newstape',array_replace($newsSettings,['amt_rss'=>'0','name_rss'=>'Тест ленты']));
    $json=json_decode(sps_feed('news','json'),true,512,JSON_THROW_ON_ERROR);
    $rss=simplexml_load_string(sps_feed('news','rss'));
    check($json['items']===[] && count($rss->channel->item)===0 && $json['title']==='Тест ленты' && (string)$rss->channel->title===$json['title'],'zero limit and administrative title');
    sps_module_settings_save('newstape',array_replace($newsSettings,['amt_rss'=>'1']));
    check(count(json_decode(sps_feed('news','json'),true)['items'])===1,'changed feed limit');
} finally {sps_module_settings_save('newstape',$newsSettings);}
// Real checkout integration: a custom feed selects public sections, shares identities,
 // honors format and footer settings, and never modifies the editorial records.
$outputBase=sps_publication_output();
try {
    $out=sps_publication_output_change(sps_publication_output_revision($outputBase),static function(&$v) {
        $v['showcase']['jobs']['enabled']=false;
        $v['feeds']['news']['formats']=['json'];
        $v['custom']['engineering']=['title'=>'Инженерные публикации','description'=>'Новости и работы','sections'=>['news','jobs'],
            'limit'=>3,'formats'=>['rss','json'],'content'=>'summary','order'=>'latest','attachments'=>false];
        $v['footer']=['rss'=>'custom:engineering','json'=>'news'];
    });
    check(!sps_publication_showcase_enabled('jobs') && sps_feed('jobs','rss')!==null,'showcase independent of feeds');
    check(sps_feed('news','rss')===null && sps_feed('news','json')!==null,'separate formats');
    $combined=json_decode(sps_feed('custom:engineering','json'),true,512,JSON_THROW_ON_ERROR);
    $combinedRss=simplexml_load_string(sps_feed('custom:engineering','rss'));
    check(count($combined['items'])===3 && count($combinedRss->channel->item)===3,'combined feed total limit');
    check($combined['feed_url']==='https://example.test/feeds/engineering/feed.json','custom feed self URL');
    foreach ($combined['items'] as $i=>$item) {
        check(in_array($item['url'],$initial,true) && $item['url']===(string)$combinedRss->channel->item[$i]->link,'only public records');
        check(!isset($item['attachments']) && isset($item['tags']) && count($item['tags'])===1,'attachment option and section tag');
    }
    check(sps_publication_footer_links()===['rss'=>'/feeds/engineering/rss.xml','json'=>'/news-feed.json'],'configured footer links');
    try {sps_publication_output_change(sps_publication_output_revision($outputBase),static function(&$v){});throw new LogicException('Stale settings accepted');}
    catch (DomainException $expected) {check(true,'stale output form rejected');}
    $record=sps_article_read(sps_data_path('pages/page_publications.dat'));
    check(in_array('jobs',array_column(sps_site_tabs('publications',$record),'id'),true)
        && !in_array('jobs',array_column(sps_site_public_tabs('publications',$record),'id'),true),'stored tabs preserved');
} finally {sps_publication_output_change(sps_publication_output_revision(sps_publication_output()),static function(&$v) use($outputBase){$v=$outputBase;});}
$mapSettings=sps_module_settings('mod.sitemap');
try {
    sps_module_settings_save('mod.sitemap',array_replace($mapSettings,['filtr_page'=>'news']));
    check(!array_filter(urls(),static fn($url)=>str_starts_with($url,'https://example.test/news')),'sitemap excludes page and children');
    check(sps_feed('news','json')!==null,'sitemap exclusion does not make public feed private');
    sps_module_settings_save('mod.sitemap',array_replace($mapSettings,['map_news'=>'0','map_topics'=>'0']));
    check(in_array('https://example.test/news',urls(),true) && !array_filter(urls(),static fn($url)=>str_starts_with($url,'https://example.test/news?id-news=')),'sitemap child types independently controlled');
    check(sps_feed('news','json')!==null,'sitemap child settings do not affect feeds');
} finally {sps_module_settings_save('mod.sitemap',$mapSettings);}
Page::add('fixture','Body','Title','','','1','no/module','def/template','<p>Body</p>',true);
check(in_array('https://example.test/fixture',urls(),true),'create');
check(Page::rename('fixture','renamed'),'rename action');
check(!in_array('https://example.test/fixture',urls(),true)&&in_array('https://example.test/renamed',urls(),true),'rename sitemap');
Page::add('renamed','Body','Title','','','1','no/module','def/template','body',false);
check(!in_array('https://example.test/renamed',urls(),true),'editor exclusion');
check(Page::delete('renamed'),'deletion');
$news=new Page('news',$Config);
Page::add('news','Новости','Новости','','','2','newstape','def/template','',true);
check(sps_feed('news','rss')===null && !in_array('https://example.test/news',urls(),true),'private page or feed leaked');
Page::add('news','Новости','Новости','','','1','newstape','def/template','',true);
$id='test-record'; $fields=[$id,'Тест &amp; пример','24.11.2026','','','/modules/newstape/default.jpg','','Tue, 24 Nov 2026','13:00:00 +0000','1795525200','','',''];
sps_news_save(null,$id,implode('^',$fields),'<p>Первый текст</p>');
check(json_decode(sps_feed('news','json'),true)['items'][0]['title']==='Тест & пример','news create and XML escaping');
sps_news_save($id,$id,implode('^',$fields),'<p>Второй текст</p>');
check(json_decode(sps_feed('news','json'),true)['items'][0]['content_text']==='Второй текст','news edit');
sps_news_save($id,$id,implode('^',$fields),'<p>Первый</p><p>Второй</p><!-- hidden -->');
$json=json_decode(sps_feed('news','json'),true,512,JSON_THROW_ON_ERROR);
$rss=simplexml_load_string(sps_feed('news','rss'));
check($json['items'][0]['content_text']==='Первый Второй' && (string)$rss->channel->item[0]->description==='Первый Второй','feed body retains word boundaries');
sps_news_save($id,$id,implode('^',$fields),'<p>Второй текст</p>');
$competenceDir=DR.'/data/modules/advantages';
if (!is_dir($competenceDir)) mkdir($competenceDir);
file_put_contents($competenceDir.'/list.dat',"visible^Visible^^\nhidden^Hidden^^hidden^\n");
$bound='<ul><li data-competence="visible">Public marker</li><li data-competence="hidden">Private marker</li></ul>';
sps_news_save($id,$id,implode('^',$fields),$bound);
foreach (['json','rss'] as $format) {
    $feed=sps_feed('news',$format);
    check(str_contains($feed,'Public marker')&&!str_contains($feed,'Private marker'),'Competence visibility in '.$format);
}
sps_news_save($id,$id,implode('^',$fields),'<p>Второй текст</p>');
$documents=['/files/news/report.pdf','/files/news/photo%201.png'];
$column=sps_news_attachment_column(['news_attachments'=>$documents]);
$fields[12]=$column;
sps_news_save($id,$id,implode('^',$fields),'<p>Второй текст</p>');
check(sps_news_attachments_from_row($fields)===$documents,'two news attachments');
check(str_contains(sps_news_attachment_links($fields),'photo 1.png'),'attachment label');
check(sps_news_attachment_column([],$id)===$column,'pre-upgrade editor retains attachments');
check(sps_news_attachment_column(['news_media_form'=>'1'],$id)==='','detach all files');
check(sps_news_attachments_from_row(array_slice($fields,0,12))===[],'old news row');
putenv('SPS_TELEGRAM_BOT_TOKEN=1:fixture');
sps_tg_write(sps_tg_dir().'/settings.dat',['channel'=>'-1001234','auto'=>true]);
$calls=0;
$fake=static function ($method,$data) use (&$calls) {
    ++$calls; check($method==='sendMessage' && $data['chat_id']==='-1001234' && str_contains($data['text'],'https://example.test/news?id-news=test-record'),'post payload');
    return ['ok'=>true,'result'=>['message_id'=>17]];
};
sps_tg_publish($id,$fake); sps_tg_publish($id,$fake);
check($calls===1,'duplicate Telegram send');
sps_tg_write(sps_tg_dir().'/settings.dat',['channel'=>'-1005678','auto'=>true]);
try { sps_tg_publish($id,static function(){throw new RuntimeException('transport timeout');}); } catch (RuntimeException $e) {check($e->getMessage()==='transport timeout','timeout');}
try { sps_tg_publish($id,$fake); throw new LogicException('unexpected retry'); } catch (RuntimeException $e) {check(str_contains($e->getMessage(),'не подтверждена'),'ambiguous state');}
check($calls===1,'ambiguous delivery retry');
sps_tg_resolve($id,false);
$count=0;
sps_tg_publish($id,static function() use (&$count) { ++$count; return ['ok'=>true,'result'=>['message_id'=>19]]; });
check($count===1,'operator reconciliation');
$probe=static function($method,$params) {
    return match($method) {
        'getMe'=>['ok'=>true,'result'=>['id'=>123]],
        'getChat'=>['ok'=>true,'result'=>['id'=>-1001234,'type'=>'channel']],
        'getChatMember'=>['ok'=>true,'result'=>['status'=>'administrator','can_post_messages'=>true]]
    };
};
check(sps_tg_connected('@example',$probe)==='-1001234','bot permissions');
echo "OK: four RSS/JSON pairs, sitemap lifecycle, news edit, Telegram receipts.\n";
