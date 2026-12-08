<?php if(!empty($m['neighbors'])||!empty($m['photo_position'])): ?>
<nav class="base-pager cms-photo-nav cms-record-nav" aria-label="<?=cms_h($m['title'])?>">
<?php if(!empty($m['photo_position'])): ?><span><?=cms_h(sprintf(cms_t('gallery_position'),...$m['photo_position']))?></span><?php endif; ?>
<?php foreach($m['neighbors'] as $key=>$href): ?><a href="<?=cms_h($href)?>" rel="<?=$key==='previous'?'prev':'next'?>">
<?=cms_h(cms_t($key))?><?php if(($m['neighbor_titles'][$key]??'')!==''): ?> · <?=cms_h($m['neighbor_titles'][$key])?><?php endif; ?></a><?php endforeach; ?>
</nav><?php endif; ?>
