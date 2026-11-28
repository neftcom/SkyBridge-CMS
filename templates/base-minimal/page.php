<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/chrome.php';
require_once DR.'/modules/publication/catalog.php';
require_once DR.'/modules/sps-expert/sections.php';
$id=$page->id;
$record=sps_article_read(sps_data_path('pages/page_'.$id.'.dat'));
$tabs=!$page->clear && $MODULE_URI==='/'?sps_site_public_tabs($id,$record):[];
$active=sps_site_selected_tab($tabs);
if (isset($_GET['tab']) && !$page->clear && $MODULE_URI==='/' && !$active) {
    http_response_code(404);require DR.'/templates/404.html';return;
}
$title=base_minimal_plain($page->title ?: $page->name);
$heading=base_minimal_plain($page->name);
$url=sps_origin().($MODULE_URI==='/'?sps_site_page_path($id):'/'.rawurlencode($id).$MODULE_URI);
$params=[];
if ($active && $active['id']!==$tabs[0]['id']) {$params['tab']=$active['id'];$title=$active['title'].' · '.$title;}
$key=array_search($page->module,sps_feed_modules(),true);
if ($page->clear && $MODULE_URI==='/' && in_array($key,['news','jobs','scientific'],true)) {
    $q='id-'.$key;if (System::validPath($_GET[$q] ?? null)) $params[$q]=$_GET[$q];
}
if (!$page->clear && $key!==false) {
    $number=filter_var($_GET['archive-page'] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($number>1) $params['archive-page']=$number;
    if ($key==='jobs' && sps_job_topic_valid($_GET['topic'] ?? null)) $params['topic']=$_GET['topic'];
}
if (!$page->clear) foreach (($active['blocks'] ?? $record['page_blocks'] ?? []) as $block) {
    if (!str_starts_with($block,'pub-')) continue;
    $section=substr($block,4);
    if (!isset(sps_publication_sections()[$section]) || !sps_publication_showcase_enabled($section) || sps_publication_showcase($section)['mode']!=='feature') continue;
    $number=filter_var($_GET['item-'.$section] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($number>1) $params['item-'.$section]=$number;
}
if ($params) $url.='?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
$private=($page->show ?? '0')!=='1';
base_minimal_head($Config,$title,base_minimal_plain($page->description),$private?null:$url,$private);
base_minimal_header($Config,$page);
?>
<main id="main" class="base-frame base-main" tabindex="-1">
<header class="base-title"><h1><?=base_minimal_h($heading)?></h1></header>
<?php if ($tabs && $active): ?>
<?=sps_site_tab_nav($id,$tabs,$active['id'])?>
<section aria-label="<?=base_minimal_h($active['title'])?>"><?=sps_site_tab_body($id,$active)?><?=$active['id']===$tabs[0]['id']?$page->content:''?></section>
<?php elseif (!$page->clear): ?>
<div class="base-prose"><?=sps_publication_local_media_html(sps_competence_public_html(sps_article_html($record)))?></div>
<?=sps_site_render_blocks($record['page_blocks'] ?? [],$record['source_html'] ?? '',false)?>
<?=$page->content?>
<?php else: ?><?=$page->content?><?php endif; ?>
<?php if (!$page->clear && $MODULE_URI==='/' && sps_site_layout_handler($Config->template,$page->template)==='base-minimal.contacts') require __DIR__.'/contact.php'; ?>
</main>
<?php base_minimal_footer($Config); ?>
