<?php if(($block['data']['pages']??1)>1): ?>
<nav class="base-pager" aria-label="<?=cms_h(cms_t('pages'))?>">
<?php if($block['data']['previous']!==null): ?><a href="<?=cms_h($block['data']['previous'])?>#block-<?=cms_h($block['id'])?>">← <?=cms_h(cms_t('previous'))?></a><?php endif; ?>
<?=cms_h($block['data']['number'])?> / <?=cms_h($block['data']['pages'])?>
<?php if($block['data']['next']!==null): ?><a href="<?=cms_h($block['data']['next'])?>#block-<?=cms_h($block['id'])?>"><?=cms_h(cms_t('next'))?> →</a><?php endif; ?>
</nav><?php endif; ?>
