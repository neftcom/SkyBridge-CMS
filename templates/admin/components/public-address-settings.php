<p><?=cms_h(cms_t('public_addresses_help'))?></p>
<form method="post" action="core.php?view=public_addresses" class="core-field-form">
<input type="hidden" name="act" value="save_addresses">
<input type="hidden" name="csrf" value="<?=cms_h($vm['csrf'])?>">
<input type="hidden" name="revision" value="<?=cms_h($vm['public_addresses']['revision'])?>">
<label><input type="checkbox" name="tabs" value="1" <?=$vm['public_addresses']['tabs']?'checked':''?>> <?=cms_h(cms_t('public_addresses_tabs'))?></label>
<?php foreach($vm['public_addresses']['rows'] as $row): ?>
<label><input type="checkbox" name="types_off[]" value="<?=cms_h($row['token'])?>" <?=$row['off']?'checked':''?>> <?=cms_h(cms_t('public_addresses_exclude'))?>: <?=cms_h($row['label'])?> <code><?=cms_h($row['module'])?></code></label>
<?php endforeach; ?><button><?=cms_h(cms_t('j0389'))?></button>
</form>

<?php require __DIR__.'/discovery-structures.php'; ?>
