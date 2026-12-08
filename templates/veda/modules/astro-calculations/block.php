<section class="cms-block astro-workspace veda-astro" id="block-<?=cms_h($block['id'])?>">
<?php $heading=cms_theme_module_feature($block,'title');if($heading!==''&&!empty($block['heading_visible'])): ?><header class="veda-astro-head"><h2><?=$heading?></h2></header><?php endif; ?>
<?=cms_theme_module_feature($block,'workspace')?>
<?=cms_theme_module_feature($block,'charts')?>
<?=cms_theme_module_feature($block,'comparison')?>
<?=cms_theme_module_feature($block,'pagination')?>
</section>
