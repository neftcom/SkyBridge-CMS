<section class="cms-block" id="block-<?=cms_h($block['id'])?>">
<h2><?=cms_h($block['data']['title'])?></h2>
<?php if(!empty($block['data']['detail'])): ?><p><a href="<?=cms_h($block['data']['back'])?>">← <?=cms_h(cms_t('all'))?></a></p><?php endif; ?>
<?php if(!$block['data']['items']): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
<div class="cms-gallery"><?php foreach($block['data']['items'] as $item): ?>
<figure lang="<?=cms_h($item['locale'])?>"><a href="<?=cms_h($item['url'])?>"><img src="<?=cms_h($item['thumbnail'])?>" loading="lazy" decoding="async" alt="<?=cms_h($item['caption'])?>"></a>
<?php if($item['caption']!==''): ?><figcaption><a href="<?=cms_h($item['href'])?>"><?=cms_h($item['caption'])?></a></figcaption><?php endif; ?></figure>
<?php endforeach; ?></div>
<?php require __DIR__.'/pagination.php'; ?></section>
