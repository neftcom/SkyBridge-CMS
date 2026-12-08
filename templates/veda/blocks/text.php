<?php $heading=cms_theme_module_feature($block,'title');$body=cms_theme_module_feature($block,'body'); ?>
<section id="block-<?=cms_h($block['id'])?>" class="cms-block cms-text<?=$form==='aside'?' cms-text-aside':''?>">
<?php if($form==='compact'): ?><details><summary><?=$heading!==''?$heading:cms_h(cms_t('body'))?></summary>
<?php elseif($heading!==''): ?><h2><?=$heading?></h2><?php endif; ?>
<?php if($body!==''): ?><p class="cms-preserve"><?=$body?></p><?php endif; ?>
<?php if($form==='compact'): ?></details><?php endif; ?>
</section>
