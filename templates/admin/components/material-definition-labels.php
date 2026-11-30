<?php require_once dirname(__DIR__,2).'/components/field-control.php'; ?>
<label><?=cms_h(cms_t('j0454'))?><input name="title" value="<?=cms_h($definition['title'])?>" required></label>
<details><summary><?=cms_h(cms_t('j0473'))?></summary><div class="core-grid">
<?=cms_field_translations($vm['languages'],$definition['translations'])?>
</div></details>
