<?php $h='cms_h'; ?>
<section class="cms-block cms-profiles" aria-labelledby="block-<?=$h($block['id'])?>">
<h2 id="block-<?=$h($block['id'])?>"><?=$h($block['data']['title'])?></h2>
<?php if (!empty($block['data']['detail'])): ?><p><a href="<?=$h($block['data']['back'])?>">← <?=$h(cms_t('all'))?></a></p><?php endif; ?>
<?php if (!$block['data']['items']): ?><p><?=$h(cms_t('empty'))?></p><?php endif; ?>
<?php foreach($block['data']['items'] as $item): ?>
<article class="cms-profile">
<h3><a href="<?=$h($item['href'])?>"><?=$h($item['title'])?></a></h3>
<?php if ($item['description']!==''): ?><p class="cms-preserve"><?=$h($item['description'])?></p><?php endif; ?>
<?php if ($item['fields']): ?><dl>
<?php foreach($item['fields'] as $field): ?><dt><?=$h($field['label'])?></dt><dd>
<?php if ($field['image'] && $field['href']!==null): ?><img src="<?=$h($field['href'])?>" alt="<?=$h($field['label'])?>" loading="lazy" decoding="async">
<?php elseif ($field['href']!==null): ?><a href="<?=$h($field['href'])?>"><?=$h($field['value'])?></a>
<?php else: ?><span class="cms-preserve"><?=$h($field['value'])?></span><?php endif; ?>
</dd><?php endforeach; ?></dl><?php endif; ?></article>
<?php endforeach; ?>
<?php if ($block['data']['pages']>1): ?><nav class="base-pager" aria-label="<?=$h(cms_t('pages'))?>">
<?php if ($block['data']['previous']!==null): ?><a href="<?=$h($block['data']['previous'])?>">← <?=$h(cms_t('previous'))?></a><?php endif; ?>
<?=$h($block['data']['number'])?> / <?=$h($block['data']['pages'])?>
<?php if ($block['data']['next']!==null): ?><a href="<?=$h($block['data']['next'])?>"><?=$h(cms_t('next'))?> →</a><?php endif; ?></nav><?php endif; ?>
</section>
