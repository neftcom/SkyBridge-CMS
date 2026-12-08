<?php if (!isset($model,$form)) return; ?>
<?php if($form==='disclosure'): ?><details class="base-quick-search"><summary><?=cms_h(cms_t('search'))?></summary><?php endif; ?>
<form class="base-search-widget" action="<?=cms_h($model['action'])?>" method="get" role="search">
<input type="hidden" name="lang" value="<?=cms_h($model['language'])?>">
<input type="search" name="q" aria-label="<?=cms_h(cms_t('query'))?>" placeholder="<?=cms_h(cms_t('search'))?>" maxlength="120" required>
<button><?=cms_h(cms_t('find'))?></button></form>
<?php if($form==='disclosure'): ?></details><?php endif; ?>
