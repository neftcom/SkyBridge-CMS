<?php
if ($form==='off'||count($model['trail'])<2) return;
$trail=array_reverse(array_keys($model['trail']));
if ($form==='compact') $trail=array_slice($trail,-2);
?>
<nav<?=isset($model['placement'])?' id="block-'.(int)$model['placement'].'"':''?> class="base-crumbs" aria-label="<?=cms_h(cms_t('nav_trail'))?>"><ol>
<?php foreach ($trail as $id): $link=$model['items'][$id]; ?>
<li><?php if ($link['current']): ?><span aria-current="page"><?=cms_h($link['label'])?></span><?php else: ?><a href="<?=cms_h($link['href'])?>"><?=cms_h($link['label'])?></a><?php endif; ?></li>
<?php endforeach; ?></ol></nav>
