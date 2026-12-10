<?php
if (!defined('DR')||!isset($search)) {http_response_code(404);exit;}
require_once dirname(__DIR__).'/common/chrome.php';
require_once DR.'/system/core/webmcp/public-search.php';
$h='cms_h';$tr='cms_t';
$shell=$search['shell_surfaces']??[];$currentLabel=null;
base_minimal_head($Config,$tr('search'),'',null,true);base_minimal_header($Config,$page,$currentLabel,null,$shell);
base_minimal_surface_layout_start($shell);
?>
<main id="main" class="base-frame base-main"><h1><?=$h($tr('search'))?></h1>
<form class="base-search" action="/search" method="get" role="search">
<input type="hidden" name="lang" value="<?=$h($search['language'])?>">
<label><?=$h($tr('query'))?><input type="search" name="q" maxlength="120" value="<?=$h($search['q'])?>" required></label>
<label><?=$h($tr('materials'))?><select name="kind"><?php foreach($search['labels'] as $key=>$label): ?><option value="<?=$h($key)?>" <?=$key===$search['kind']?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('search_match_mode'))?><select name="match"><?php foreach($search['matches'] as $key=>$label): ?><option value="<?=$h($key)?>" <?=$key===$search['match']?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('material_order'))?><select name="sort"><?php foreach($search['sorts'] as $key=>$label): ?><option value="<?=$h($key)?>" <?=$key===$search['sort']?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('records_per_page'))?><select name="size"><?php foreach($search['sizes'] as $size): ?><option value="<?=$size?>" <?=$size===$search['size']?'selected':''?>><?=$size?></option><?php endforeach; ?></select></label>
<button><?=$h($tr('find'))?></button></form>
<?php if($search['error']!==''): ?><p role="alert"><?=$h($search['error'])?></p><?php elseif($search['terms']): ?>
<p role="status"><?=$h($tr('found'))?>: <?=$h($search['total'])?></p>
<?php if(!$search['total']): ?><p><?=$h($tr('no_matches'))?></p><?php endif; ?>
<ol class="base-results"><?php foreach($search['items'] as $item): ?>
<li><small><?=$h($search['labels'][$item['kind']]??$item['kind'])?><?php if($item['modified']>0): ?> · <time datetime="<?=gmdate('c',$item['modified'])?>"><?=cms_h(date('Y-m-d',$item['modified']))?></time><?php endif; ?></small><h2><a href="<?=$h($item['url'])?>"><?=$h($item['title'])?></a></h2>
<?php if($item['excerpt']!==''): ?><p><?=$h($item['excerpt'])?></p><?php endif; ?></li><?php endforeach; ?></ol>
<?php $root=dirname(__DIR__);$pagerForm=cms_theme_choose_form(cms_theme_block_forms($root,'pagination'));require cms_theme_variant_file($root,'pagination',$pagerForm,'blocks/pagination.php'); ?>
<?php else: ?><p><?=$h($tr('enter_query'))?></p><?php endif; ?></main><?php base_minimal_surface_layout_end($shell); ?>
<?php $webmcp=cms_webmcp_public_tools(getenv('CMS_WEBMCP_PUBLIC'),getenv('CMS_WEBMCP_PUBLIC_ADDRESSES'),cms_current_origin(),cms_primary_origin(),!empty($GLOBALS['cms_host']['primary']));
if($webmcp): ?>
<script src="<?=$h(cms_webmcp_public_search_asset())?>" data-label="<?=$h($tr($webmcp['search']['title']))?>"
 data-search-description="<?=$h($tr($webmcp['search']['description']))?>"
 data-query-description="<?=$h($tr('webmcp_query_description'))?>" data-page-description="<?=$h($tr('webmcp_page_description'))?>"
<?php if(isset($webmcp['addresses'])): ?> data-addresses="1" data-addresses-label="<?=$h($tr($webmcp['addresses']['title']))?>"
 data-addresses-description="<?=$h($tr($webmcp['addresses']['description']))?>"<?php endif; ?> defer></script>
<?php endif; base_minimal_footer($Config,$shell); ?>
