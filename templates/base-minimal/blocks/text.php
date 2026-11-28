<section id="block-<?=cms_h($block['id'])?>" class="cms-block cms-text">
<?php if ($block['data']['title']!==''): ?><h2><?=cms_h($block['data']['title'])?></h2><?php endif; ?>
<p class="cms-preserve"><?=cms_h($block['data']['body'])?></p>
</section>
