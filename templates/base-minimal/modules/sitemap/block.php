<section class="cms-block" id="block-<?=cms_h($block['id'])?>">
<?php $fold=($form??null)==='nav_dropdown';if($fold): ?><details><summary><?=cms_theme_module_feature($block,'title')?:cms_h(cms_t('sitemap'))?></summary><?php else: ?><h2><?=cms_theme_module_feature($block,'title')?></h2><?php endif; ?>
<?php if(!$block['data']['items']): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
<?php if($block['data']['items']): ?><ul class="cms-sitemap-links<?=$form==='columns'?' cms-sitemap-columns':''?>"><?=cms_theme_module_feature($block,'links')?></ul><?php endif; ?>
<?=cms_theme_module_feature($block,'pagination')?><?php if($fold): ?></details><?php endif; ?></section>
