<section class="cms-block" id="block-<?=cms_h($block['id'])?>">
<h2><?=cms_h($block['data']['title'])?></h2>
<?php if(!$block['data']['items']): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
<ul><?php foreach($block['data']['items'] as $entry): ?>
<li><a href="<?=cms_h($entry['url'])?>"><?=cms_h($entry['title'])?></a></li>
<?php endforeach; ?></ul>
<?php require __DIR__.'/pagination.php'; ?></section>
