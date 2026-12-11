<section class="cms-block astro-workspace" id="block-<?=cms_h($block['id'])?>">
<?php if(!empty($block['heading_visible'])): ?><h2><?=cms_theme_module_feature($block,'title')?></h2><?php endif; ?>
<?=cms_theme_module_feature($block,'figure')?>
</section>
