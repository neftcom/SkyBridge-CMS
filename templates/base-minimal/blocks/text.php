<section id="block-<?=cms_h($block['id'])?>" class="cms-block cms-text">
<?php $fold=($form??null)==='compact'&&$block['data']['title']!=='';if($fold): ?><details><summary><?=cms_theme_module_feature($block,'title')?></summary><?php elseif ($block['data']['title']!==''): ?><h2><?=cms_theme_module_feature($block,'title')?></h2><?php endif; ?>
<p class="cms-preserve"><?=cms_theme_module_feature($block,'body')?></p>
<?php if($fold): ?></details><?php endif; ?>
</section>
