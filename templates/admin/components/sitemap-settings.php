<?php require_once __DIR__.'/copy-address.php'; ?>
<?php foreach($vm['discovery']['origins'] as $origin): ?><div class="admin-address-row"><strong><?=cms_h($origin)?></strong><?php cms_admin_copy_address($origin.'/sitemap.xml'); ?></div><?php endforeach; ?>
<p><?=cms_h(cms_t('sitemap_help'))?></p>
<form method="post" action="core.php?view=sitemap" class="core-field-form">
<input type="hidden" name="act" value="save_sitemap">
<input type="hidden" name="csrf" value="<?=cms_h($vm['csrf'])?>">
<input type="hidden" name="revision" value="<?=cms_h($vm['sitemap']['revision'])?>">
<label><input type="checkbox" name="tabs" value="1" <?=$vm['sitemap']['tabs']?'checked':''?>> <?=cms_h(cms_t('j0325'))?></label>
<?php foreach($vm['sitemap']['rows'] as $row): ?>
<label><input type="checkbox" name="types_off[]" value="<?=cms_h($row['token'])?>" <?=$row['off']?'checked':''?>> <?=cms_h(cms_t('j0326'))?>: <?=cms_h($row['label'])?> <code><?=cms_h($row['module'])?></code></label>
<?php endforeach; ?><button><?=cms_h(cms_t('j0389'))?></button>
</form>

<?php require __DIR__.'/discovery-structures.php'; ?>
