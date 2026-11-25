<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/sps-expert/page-tabs.php';
function composition_check($condition,$message) {if (!$condition) throw new RuntimeException($message);}
$source='<p>Исходный текст</p><h2>Документы</h2><p>Текст документов</p>';
$record=sps_article_empty($source);
$new=sps_site_migrate_page_record('expertise',$record);
composition_check($new['source_html']===$source && $new['composition_version']===1,'Original bytes and version');
composition_check(array_column($new['page_tabs'],'id')===['overview','procedure','materials','documents'],'Old tab addresses');
composition_check($new['page_tabs'][3]['blocks']===['docs-expertise'],'Document block');
composition_check(sps_site_migrate_page_record('expertise',$new)===$new,'Idempotence');
composition_check(sps_site_tabs('renamed-page',$new)===$new['page_tabs'],'No URL-based block selection after migration');
$plain=sps_site_migrate_page_record('ordinary',sps_article_empty('<p>Текст</p>'));
composition_check($plain['page_view']==='simple' && $plain['source_html']==='<p>Текст</p>','Plain page');
$pub=sps_site_migrate_page_record('publications',sps_article_empty());
composition_check(count($pub['page_tabs'])===4 && $pub['page_tabs'][0]['blocks']===['pub-news'],'Publication page');
foreach ([['php'],['people','people'],['../../config'],['unknown']] as $bad) {
    try {sps_page_blocks_validate($bad);throw new LogicException('Invalid block accepted');}
    catch(InvalidArgumentException $expected) {}
}
echo "OK: migrated plain and tabbed page data, preserved source and URLs, independent composition, idempotence, allowed blocks.\n";
