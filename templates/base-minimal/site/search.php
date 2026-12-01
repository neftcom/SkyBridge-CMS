<?php
if (!defined('DR')||!isset($search)) {http_response_code(404);exit;}
require_once dirname(__DIR__).'/common/chrome.php';
$h='cms_h';$tr='cms_t';
base_minimal_head($Config,$tr('search'),'',null,true);base_minimal_header($Config,$page);
?>
<main id="main" class="base-frame base-main"><h1><?=$h($tr('search'))?></h1>
<form class="base-search" action="/search" method="get" role="search">
<input type="hidden" name="lang" value="<?=$h($search['language'])?>">
<label><?=$h($tr('query'))?><input type="search" name="q" maxlength="120" value="<?=$h($search['q'])?>" required></label>
<label><?=$h($tr('materials'))?><select name="kind"><?php foreach($search['labels'] as $key=>$label): ?><option value="<?=$h($key)?>" <?=$key===$search['kind']?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label>
<button><?=$h($tr('find'))?></button></form>
<?php if($search['error']!==''): ?><p role="alert"><?=$h($search['error'])?></p><?php elseif($search['terms']): ?>
<p role="status"><?=$h($tr('found'))?>: <?=$h($search['total'])?></p>
<?php if(!$search['total']): ?><p><?=$h($tr('no_matches'))?></p><?php endif; ?>
<ol class="base-results"><?php foreach($search['items'] as $item): ?>
<li><small><?=$h($search['labels'][$item['kind']])?></small><h2><a href="<?=$h($item['url'])?>"><?=$h($item['title'])?></a></h2>
<?php if($item['excerpt']!==''): ?><p><?=$h($item['excerpt'])?></p><?php endif; ?></li><?php endforeach; ?></ol>
<?php $root=dirname(__DIR__);$pagerForm=cms_theme_choose_form(cms_theme_block_forms($root,'pagination'));require cms_theme_variant_file($root,'pagination',$pagerForm,'blocks/pagination.php'); ?>
<?php else: ?><p><?=$h($tr('enter_query'))?></p><?php endif; ?></main><?php base_minimal_footer($Config); ?>
