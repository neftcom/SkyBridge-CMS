<?php if (!$model['levels']) return; ?>
<nav<?=isset($model['placement'])?' id="block-'.(int)$model['placement'].'"':''?> class="base-nav base-nav-levels" aria-label="<?=cms_h(cms_t('menu'))?>">
<?php foreach ($model['levels'] as $level): ?><ul><?php foreach ($level as $id): $link=$model['items'][$id]; ?>
<li><a href="<?=cms_h($link['href'])?>"<?=$link['current']?' class="active" aria-current="page"':''?>><?=cms_h($link['label'])?></a></li>
<?php endforeach; ?></ul><?php endforeach; ?>
</nav>
