<div data-content-view="gallery" class="cms-content-cards cms-gallery-grid cms-content-width-<?=cms_h($layout['card_width'])?> cms-content-grid-<?=cms_h($layout['grid_columns'])?>">
<?php foreach($m['items'] as $item): ?><figure class="cms-material cms-gallery-tile">
<?php if($item['image']!==''): ?><a href="<?=cms_h($item['href'])?>" class="cms-gallery-picture"><img class="cms-content-image" src="<?=cms_h($item['image'])?>" loading="lazy" decoding="async" alt="<?=cms_h($item['title'])?>"></a><?php endif; ?>
<figcaption><a href="<?=cms_h($item['href'])?>" lang="<?=cms_h($item['title_locale']??$item['locale'])?>"><?=cms_h($item['title'])?></a>
<?php require __DIR__.'/meta.php'; ?><?php if($flags['summary']&&$item['summary']!==''): ?><p><?=cms_h($item['summary'])?></p><?php endif; require __DIR__.'/record-fields.php'; ?></figcaption></figure><?php endforeach; ?></div>
