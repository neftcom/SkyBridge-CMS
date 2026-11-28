<?php
if (!defined('DR')) {http_response_code(403);exit;}
require_once __DIR__.'/chrome.php';
require_once DR.'/modules/sps-expert/sections.php';
$id=$page->id;
$record=sps_article_read(sps_data_root().'/pages/page_'.$id.'.dat');
$tabs=!$page->clear && $MODULE_URI==='/'?sps_site_public_tabs($id,$record):[];
$active=sps_site_selected_tab($tabs);
if (($tabs || ($id==='publications' && !$page->clear && $MODULE_URI==='/' && isset($_GET['tab']))) && !$active) {http_response_code(404);require DR.'/templates/404.html';return;}
$url=sps_origin().($MODULE_URI==='/'?sps_site_page_path($id):'/'.rawurlencode($id).$MODULE_URI);
$params=[];
$publicationKey=array_search($page->module,sps_feed_modules(),true);
if ($page->clear && $MODULE_URI==='/' && in_array($publicationKey,['news','jobs','scientific'],true)) {
    $q='id-'.$publicationKey;
    if (isset($_GET[$q]) && System::validPath($_GET[$q])) $params[$q]=$_GET[$q];
}
if (!$page->clear && $page->module==='jobs' && sps_job_topic_valid($_GET['topic'] ?? null)) $params['topic']=$_GET['topic'];
if (!$page->clear && in_array($page->module,sps_feed_modules(),true) && isset($_GET['archive-page']) && (int)$_GET['archive-page']>1)
    $params['archive-page']=(int)$_GET['archive-page'];
if ($active && $active['id']!==$tabs[0]['id']) $params['tab']=$active['id'];
$blocks=$active['blocks'] ?? ($tabs?[]:($record['page_blocks'] ?? []));
if (!$page->clear) foreach (array_keys(sps_feed_modules()) as $key) {
    if (!in_array('pub-'.$key,$blocks,true) || !sps_publication_showcase_enabled($key) || sps_publication_showcase($key)['mode']!=='feature') continue;
    $value=filter_var($_GET['item-'.$key] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($value!==false && $value>1) $params['item-'.$key]=$value;
}
if ($params) $url.='?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
$title=sps_text($page->title ?: $page->name);
if ($active && $active['id']!==$tabs[0]['id']) $title=$active['title'].' · '.$title;
$head=preg_replace('~<link\s+rel="canonical"[^>]*>~i','',$page->headhtml ?? '');
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=sps_site_h($title)?></title><meta name="description" content="<?=sps_site_h(sps_text($page->description))?>">
<meta name="keywords" content="<?=sps_site_h(sps_text($page->keywords))?>"><link rel="canonical" href="<?=sps_site_h($url)?>">
<meta property="og:title" content="<?=sps_site_h($title)?>"><meta property="og:url" content="<?=sps_site_h($url)?>">
<?=sps_site_favicon_links($Config)?><?= $Config->metaY ?? '' ?>
<link rel="stylesheet" href="/templates/sps-expert/assets/style.min.css?v=20261126-2">
<?= $head ?><?php sps_site_head_assets(); echo $Config->blockUp; ?></head><body class="sps-layout">
<?php sps_site_header($page,$Config); ?>
<main class="sps-inner" id="main">
<?php sps_site_title_band($page,sps_text($page->name)); ?>
<?php if ($page->module==='jobs' && $MODULE_URI==='/' && !isset($_GET['id-jobs'])) echo sps_site_resource_link('referencing','Референс-лист'); ?>
<?php if ($active): ?>
<?=sps_site_tab_panel($id,$tabs,$active,$page->content)?>
<?php elseif (($record['page_view'] ?? '')==='simple' && !$page->clear && $MODULE_URI==='/'): ?>
<?php if ($id==='services' && in_array('competencies',$blocks,true)): ?>
<div class="sps-prose sps-services-detail"><?=sps_publication_local_media_html(sps_competence_services_html(sps_article_html($record),sps_competence_catalog()))?></div><?=sps_site_render_blocks(array_values(array_diff($blocks,['competencies'])),$record['source_html'],true)?>
<?php else: ?>
<div class="sps-prose"><?=Page::contentDat($id,$record)?></div><?=sps_site_render_blocks($blocks,$record['source_html'],in_array($id,['company','services'],true))?>
<?php endif; ?><?= $page->content ?>
<?php elseif ($page->module!=='no/module'): ?>
<?php if (!$page->clear): ?><div class="sps-prose"><?=Page::contentDat($id,$record)?></div><?php endif; ?>
<?= $page->content ?>
<?php else: ?><div class="sps-prose"><?php $page->get_content($record); ?></div><?php endif; ?>
</main>
<?php sps_site_footer($page); ?>
<?php $page->get_endhtml(); echo $Config->blockDown; ?></body></html>
