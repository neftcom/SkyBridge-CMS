<?php
require_once dirname(__DIR__,3).'/system/core/theme-contract.php';
$m=$block['data'];$view=cms_theme_content_view($m);
$part=cms_theme_content_file(dirname(__DIR__),$view);
if ($part===null) {cms_theme_render_block(dirname(__DIR__),['id'=>$block['id'],'view'=>'unavailable','data'=>['title'=>$m['title']??'']]);return;}
if (in_array($view,['component','form'],true)) {require $part;return;}
$form=$m['form'];
?>
<section class="cms-block cms-view-<?=cms_h($view)?>" id="block-<?=cms_h($block['id'])?>">
<h2><?=cms_h($m['title'])?></h2>
<?php if($m['feeds']??[]): ?><p class="cms-feed-links"><?php foreach($m['feeds'] as $format=>$href): ?><a href="<?=cms_h($href)?>" type="<?=$format==='rss'?'application/rss+xml':'application/feed+json'?>"><?=cms_h($format==='rss'?'RSS':'JSON Feed')?></a> <?php endforeach; ?></p><?php endif; ?>
<?php if($m['notice']!==''): ?><p role="status"><?=cms_h($m['notice'])?></p><?php endif; ?>
<?php if($m['detail']): ?><p><a href="<?=cms_h($m['back'])?>">← <?=cms_h(cms_t('previous'))?></a></p><?php endif; ?>
<?php if(!$m['items']): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
<?php $flags=$m['flags'];$layout=$m['layout'];$scroll=$m['detail']?'pages':$layout['navigation']; ?>
<div class="cms-content-window cms-content-window-<?=cms_h($scroll)?> cms-content-height-<?=cms_h($layout['scroll_height'])?>"<?php if($scroll!=='pages'): ?> tabindex="0" role="region" aria-label="<?=cms_h($m['title'])?>"<?php endif; ?>>
<?php require $part; ?></div>
<?php if(!$m['detail']) require __DIR__.'/pagination.php'; ?>
<?php require __DIR__.'/content/submission.php'; ?>
<?php require __DIR__.'/content/discussion.php'; ?>
</section>
