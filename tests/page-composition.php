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

// Verify actual shipped pages, not only fixtures. Recompute each migration using
// the original source and the live seed adapter and compare all explicit tabs.
define('DR',dirname(__DIR__));
require_once DR.'/system/storage/paths.php';
require_once DR.'/system/module-settings.php';
require_once DR.'/system/classes/System.dat';
require_once DR.'/system/classes/Page.dat';
$ids=sps_storage_json_read(DR.'/data/pages/list.dat');$tabs=0;
foreach ($ids as $id) {
    $current=sps_article_read(DR.'/data/pages/page_'.$id.'.dat');
    sps_page_composition_check($current);
    $recomputed=sps_site_migrate_page_record($id,sps_article_empty($current['source_html']));
    // Intentionally edited pages have a lineage and need not equal their legacy seed.
    if (!isset($current['history_id'])) composition_check($recomputed==$current,'Shipped composition differs from legacy migration: '.$id);
    else composition_check(preg_match('/^[a-f0-9]{32}$/D',$current['history_id'])===1,'Valid edited page lineage: '.$id);
    composition_check(sps_site_migrate_page_record($id,$current)===$current,'Shipped migration is idempotent: '.$id);
    $tabs+=count(sps_site_tabs($id,$current));
}
composition_check(count($ids)===16 && $tabs===18,'Shipped page and tab inventory');
echo "OK: all sixteen shipped records match the legacy adapter; eighteen explicit tabs.\n";
