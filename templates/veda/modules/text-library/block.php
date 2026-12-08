<section class="cms-block text-library veda-library" id="block-<?=cms_h($block['id'])?>">
<?php $heading=cms_theme_module_feature($block,'title');if($heading!==''&&!empty($block['heading_visible'])): ?><header class="veda-library-head"><h2><?=$heading?></h2></header><?php endif; ?>
<?=cms_theme_module_feature($block,'reader')?>
<?=cms_theme_module_feature($block,'pagination')?>
</section>
