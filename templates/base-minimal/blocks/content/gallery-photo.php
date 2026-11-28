<div data-content-view="gallery-photo" class="cms-photo-view">
<?php if(!empty($m['neighbors'])): ?><nav class="base-pager cms-photo-nav" aria-label="<?=cms_h($m['title'])?>"><?php foreach($m['neighbors'] as $key=>$href): ?><a href="<?=cms_h($href)?>"><?=cms_h(cms_t($key))?></a><?php endforeach; ?></nav><?php endif; ?>
<?php foreach($m['items'] as $item): ?><figure><?php if($item['image']!==''): ?><a href="<?=cms_h($item['image_original']??$item['image'])?>"><img class="cms-content-image cms-photo-original" src="<?=cms_h($item['image'])?>" alt="<?=cms_h($item['title'])?>"></a><?php endif; ?>
<figcaption><h3 lang="<?=cms_h($item['title_locale']??$item['locale'])?>"><?=cms_h($item['title'])?></h3><?php require __DIR__.'/meta.php'; ?></figcaption></figure>
<?php require __DIR__.'/record-body.php';require __DIR__.'/record-fields.php'; endforeach; ?></div>
