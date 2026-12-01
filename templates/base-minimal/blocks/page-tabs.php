<?php if (!isset($model,$form)) return;
if (array_key_exists('html',$model)): ?><div class="sps-prose"><?=$model['html']?></div><?php return;endif;
if (empty($model['links'])) return; ?>
<nav class="sps-tabs sps-tabs-<?=cms_h($form)?>" aria-label="<?=cms_h(cms_t('nav_page_tabs'))?>">
<?php if($form==='disclosure'): ?><details><summary><?php foreach($model['links'] as $link) if($link['current']) echo cms_h($link['label']); ?></summary><?php endif; ?>
<?php foreach ($model['links'] as $link): ?><a data-page-tab="<?=cms_h($link['id'])?>" href="<?=cms_h($link['href'])?>" <?=$link['current']?'aria-current="page"':''?>><?=cms_h($link['label'])?></a><?php endforeach; ?>
<?php if($form==='disclosure'): ?></details><?php endif; ?></nav>
