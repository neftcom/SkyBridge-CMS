<div data-content-view="gallery-photo" class="cms-photo-view">
<?php foreach($m['items'] as $item): ?><figure><?php if($item['image']!==''): ?><a href="<?=cms_h($item['image_original']??$item['image'])?>"><img class="cms-content-image cms-photo-original" src="<?=cms_h($item['image'])?>" alt="<?=cms_theme_field($m,$view,$item,'title')?>"></a><?php endif; ?>
<figcaption><h3 lang="<?=cms_h($item['title_locale']??$item['locale'])?>"><?=cms_theme_field($m,$view,$item,'title')?></h3><?php require dirname(__DIR__).'/common/meta.php'; ?></figcaption></figure>
<?php require dirname(__DIR__).'/common/record-body.php';require dirname(__DIR__).'/common/content-attributes.php'; endforeach; ?></div>
