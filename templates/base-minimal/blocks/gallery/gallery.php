<div data-content-view="gallery" class="cms-content-cards cms-gallery-grid cms-content-width-<?=cms_h($layout['card_width'])?> cms-content-grid-<?=cms_h($layout['grid_columns'])?>">
<?php foreach($m['items'] as $item): $image=cms_theme_field($m,$view,$item,'image'); ?><figure class="cms-material cms-gallery-tile">
<?php if($image!==''): ?><a href="<?=cms_h($item['href'])?>" class="cms-gallery-picture"><?=$image?></a><?php endif; ?>
<figcaption><a href="<?=cms_h($item['href'])?>" lang="<?=cms_h($item['title_locale']??$item['locale'])?>"><?=cms_theme_field($m,$view,$item,'title')?></a>
<?php require dirname(__DIR__).'/common/meta.php'; ?><?php if($flags['summary']&&$item['summary']!==''): ?><p lang="<?=cms_h($item['summary_locale']??$item['locale'])?>"><?=cms_theme_field($m,$view,$item,'summary')?></p><?php endif; require dirname(__DIR__).'/common/content-attributes.php'; ?></figcaption></figure><?php endforeach; ?></div>
