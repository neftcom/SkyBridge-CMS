<?php
if (!defined('DR')) {http_response_code(403);exit;}
require_once __DIR__.'/chrome.php';
require_once __DIR__.'/sections.php';
$id=$page->id;
$record=sps_article_read(DR.'/data/pages/page_'.$id.'.dat');
$tabs=!$page->clear && $MODULE_URI==='/'?sps_site_tabs($id,$record):[];
$active=sps_site_selected_tab($tabs);
if ($tabs && !$active) {http_response_code(404);require DR.'/pages/404.html';return;}
$group=$_GET['group'] ?? 'all';
if ($id==='documents' && $group!=='all' && (!is_string($group) || !isset(sps_site_public_doc_groups()[$group]))) {
    http_response_code(404);require DR.'/pages/404.html';return;
}
$url=sps_origin().strtok($_SERVER['REQUEST_URI'],'?');
foreach (['id-news','id-jobs','id-scientific'] as $q) if (isset($_GET[$q]) && System::validPath($_GET[$q])) $url.='?'.$q.'='.rawurlencode($_GET[$q]);
if ($active && $active['id']!==$tabs[0]['id']) $url.='?tab='.rawurlencode($active['id']);
if ($id==='documents' && $group!=='all') $url.='?group='.$group;
$title=sps_text($page->title ?: $page->name);
if ($active && $active['id']!==$tabs[0]['id']) $title=$active['title'].' · '.$title;
$head=preg_replace('~<link\s+rel="canonical"[^>]*>~i','',$page->headhtml ?? '');
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=sps_site_h($title)?></title><meta name="description" content="<?=sps_site_h(sps_text($page->description))?>">
<meta name="keywords" content="<?=sps_site_h(sps_text($page->keywords))?>"><link rel="canonical" href="<?=sps_site_h($url)?>">
<meta property="og:title" content="<?=sps_site_h($title)?>"><meta property="og:url" content="<?=sps_site_h($url)?>">
<link rel="icon" href="/favicon.svg"><?= $Config->metaY ?? '' ?>
<link rel="stylesheet" href="/modules/sps-expert/style.min.css">
<?= $head ?><?php sps_site_head_assets(); echo $Config->blockUp; ?></head><body>
<?php sps_site_header($page,$Config); ?>
<main class="sps-inner" id="main">
<h1 class="sps-heading"><?=sps_site_h(sps_text($page->name))?></h1>
<?php if ($active): ?>
<?=sps_site_tab_panel($id,$tabs,$active,$page->content)?>
<?php elseif (($record['page_view'] ?? '')==='simple' && !$page->clear && $MODULE_URI==='/'): ?>
<div class="sps-prose"><?=sps_article_html($record)?></div><?= $page->content ?>
<?php else: ?><div class="sps-prose"><?php $page->get_content(); ?></div><?php endif; ?>
<?php if ($id==='services' && !empty($Snippet->presentation)): ?><p><a href="<?=sps_site_h($Snippet->presentation)?>">Презентация</a></p><?php endif;?>
</main>
<?php sps_site_footer($page); ?>
<?php if ($page->module!=='no/module'): ?><script src="/modules/sps-expert/jquery-3.6.0.min.js"></script><?php endif; ?>
<?php $page->get_endhtml(); echo $Config->blockDown; ?></body></html>
