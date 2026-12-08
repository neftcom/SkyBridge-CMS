<?php $m=$block['data'];$shape=$selectionVariant; ?>
<section class="cms-block cms-selection cms-selection-<?=cms_h($shape)?>" id="block-<?=cms_h($block['id'])?>">
<?php if($block['heading_visible']??true): ?><h2><?=cms_h($m['title'])?></h2><?php endif; ?>
<?php if(!$m['items']): ?><p><?=cms_h(cms_t('empty'))?></p><?php else: ?>
<ul class="cms-selection-items">
<?php foreach($m['items'] as $item): ?><li class="cms-selection-item">
<?php if(in_array($shape,['images','cards'],true)&&$item['image']!==''): ?>
<a href="<?=cms_h($item['href'])?>" class="cms-selection-picture"><img loading="lazy" src="<?=cms_h($item['image'])?>" alt="<?=cms_h($item['title'])?>"></a><?php endif; ?>
<div class="cms-selection-caption"><a class="cms-selection-title" href="<?=cms_h($item['href'])?>"><?=cms_h($item['title'])?></a>
<?php if($item['kind']==='reply'||$item['source']!==''||$item['show_date']||$item['author']!==''): ?><div class="cms-selection-meta">
<?php if($item['kind']==='reply'): ?><span><?=cms_h(cms_t('selection_reply'))?></span><?php endif; ?>
<?php if($item['source']!==''): ?><span><?=cms_h($item['source'])?></span><?php endif; ?>
<?php if($item['show_date']&&$item['stamp']>0): ?><time datetime="<?=gmdate('c',$item['stamp'])?>"><?=gmdate('Y-m-d',$item['stamp'])?></time><?php endif; ?>
<?php if($item['author']!==''): ?><span><?=cms_h($item['author'])?></span><?php endif; ?></div><?php endif; ?>
<?php if(in_array($shape,['text','cards'],true)&&$item['text']!==''): ?><p class="cms-selection-text"><?=cms_h($item['text'])?></p><?php endif; ?>
</div></li><?php endforeach; ?></ul><?php endif; ?>
</section>
