<?php if (empty($model['items'])) return; ?>
<section aria-label="<?=cms_h(cms_t('nav_sections'))?>"><h2><?=cms_h(cms_t('nav_sections'))?></h2>
<ul class="base-sections base-sections-<?=cms_h($form)?>">
<?php foreach($model['items'] as $item): ?><li><a href="<?=cms_h($item['href'])?>"><?=cms_h($item['label'])?></a><?php if($form!=='list'&&$item['description']!==''): ?><p><?=cms_h($item['description'])?></p><?php endif; ?></li><?php endforeach; ?></ul></section>
