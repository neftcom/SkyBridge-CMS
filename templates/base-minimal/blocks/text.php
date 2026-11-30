<section id="block-<?=cms_h($block['id'])?>" class="cms-block cms-text">
<?php if ($block['data']['title']!==''): ?><h2><?=cms_theme_module_feature($block,'title')?></h2><?php endif; ?>
<p class="cms-preserve"><?=cms_theme_module_feature($block,'body')?></p>
</section>
