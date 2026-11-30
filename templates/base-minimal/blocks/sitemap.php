<section class="cms-block" id="block-<?=cms_h($block['id'])?>">
<h2><?=cms_theme_module_feature($block,'title')?></h2>
<?php if(!$block['data']['items']): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
<ul><?=cms_theme_module_feature($block,'links')?></ul>
<?=cms_theme_module_feature($block,'pagination')?></section>
