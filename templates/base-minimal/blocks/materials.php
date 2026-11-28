<?php $m=$block['data']; ?>
<section class="cms-block cms-materials" id="block-<?=cms_h($block['id'])?>">
<h2><?=cms_h($m['title'])?></h2>
<?php if($m['detail']): ?><p><a href="<?=cms_h($m['back'])?>">← <?=cms_h(cms_t('previous'))?></a></p><?php endif; ?>
<?php if(!$m['detail']&&isset($m['filter'])) require __DIR__.'/material-filters.php'; ?>
<?php if(!$m['items']): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
<?php foreach($m['items'] as $item): ?><article class="cms-material">
<h3><?php if($m['detail']): ?><?=cms_h($item['title'])?><?php else: ?><a href="<?=cms_h($item['href'])?>"><?=cms_h($item['title'])?></a><?php endif; ?></h3>
<?php if($m['show_date']&&$item['date']!==''): ?><p class="sps-date"><?=cms_h($item['date'])?></p><?php endif; ?>
<?php if($m['show_image']&&$item['image']!==''): ?><img loading="lazy" decoding="async" src="<?=cms_h($item['image'])?>" alt="<?=cms_h($item['title'])?>"><?php endif; ?>
<?php if($m['detail']): ?><div class="base-prose"><?=$item['body']?></div>
<?php if($item['files']): ?><ul><?php foreach($item['files'] as $file): ?><li><a href="<?=cms_h($file['url'])?>"><?=cms_h($file['label'])?></a></li><?php endforeach; ?></ul><?php endif; ?>
<?php elseif($m['show_summary']&&$item['summary']!==''): ?><p><?=cms_h($item['summary'])?></p><?php endif; ?>
<?php if(!empty($item['attributes'])): ?><dl><?php foreach($item['attributes'] as $attribute): ?><dt><?=cms_h($attribute['label'])?></dt><dd class="cms-preserve"><?php if($attribute['href']!==null): ?><a href="<?=cms_h($attribute['href'])?>"><?=cms_h($attribute['value'])?></a><?php else: ?><?=cms_h($attribute['value'])?><?php endif; ?></dd><?php endforeach; ?></dl><?php endif; ?>
</article><?php endforeach; ?>
<?php if(!$m['detail']) require __DIR__.'/pagination.php'; ?>
</section>
