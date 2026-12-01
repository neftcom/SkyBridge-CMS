<?php
if (!defined('DR') || !isset($vm)) {http_response_code(404);exit;}
base_minimal_head($Config,$vm['title'],$vm['description'],$vm['url'],$vm['private']);
base_minimal_header($Config,$page);
?>
<main id="main" class="base-frame base-main" tabindex="-1">
<?=cms_nav_block($page,$Config,'gorizont','breadcrumbs')?>
<header class="base-title"><h1><?=cms_h($vm['heading'])?></h1></header>
<?php if(isset($vm['typed'])): $typed=$vm['typed']; ?>
<article class="cms-typed-page <?=$typed['presentation']==='card'?'cms-typed-card':''?>">
<?php if($typed['summary']!==''): ?><p class="cms-preserve"><?=cms_h($typed['summary'])?></p><?php endif; ?>
<div class="base-prose" lang="<?=cms_h($typed['locale'])?>"><?=$vm['bodyHtml']?></div>
<?php $item=['attributes'=>$typed['attributes']];require dirname(__DIR__).'/blocks/common/content-attributes.php'; ?>
</article>
<?php elseif ($vm['tabNav']!==''): ?>
<?=$vm['tabNav']?>
<section aria-label="<?=cms_h($vm['activeTitle'])?>"><?=$vm['tabBody']?><?=$vm['tabContent']?></section>
<?php elseif (!$vm['clear']): ?>
<div class="base-prose"><?php if ($vm['translatedBody']!==null): ?><p class="cms-preserve"><?=cms_h($vm['translatedBody'])?></p><?php else: ?><?=$vm['bodyHtml']?><?php endif; ?></div><?=$vm['moduleContent']?>
<?php else: ?><?=$vm['moduleContent']?><?php endif; ?>
<?php require_once DR.'/system/core/theme-contract.php';foreach ($vm['blocks'] as $block) cms_theme_render_block(dirname(__DIR__),$block); ?>
<?php if(!empty($vm['sections'])): ?><section aria-label="<?=cms_h(cms_t('nav_sections'))?>"><h2><?=cms_h(cms_t('nav_sections'))?></h2><ul class="base-sections">
<?php foreach($vm['sections'] as $section): ?><li><a href="<?=cms_h($section['href'])?>"><?=cms_h($section['label'])?></a><?php if($section['description']!==''): ?><p><?=cms_h($section['description'])?></p><?php endif; ?></li><?php endforeach; ?></ul></section><?php endif; ?>
</main>
<?php base_minimal_footer($Config); ?>
