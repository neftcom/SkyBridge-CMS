<label><?=cms_h(cms_t('title'))?><input name="title" value="<?=cms_h($definition['title'])?>" required></label>
<details><summary><?=cms_h(cms_t('translations'))?></summary><div class="core-grid">
<?php foreach($vm['languages'] as $lang=>$name): ?><label><?=cms_h($name)?><input name="translations[<?=cms_h($lang)?>]" value="<?=cms_h($definition['translations'][$lang]??'')?>"></label><?php endforeach; ?>
</div></details>
