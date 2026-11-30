<p><?=cms_h(cms_t('editor_native'))?></p>
<p><?=cms_h(cms_t('editor_assets'))?></p>
<form method="post" action="core.php?view=editors" class="core-field-form">
<input type="hidden" name="act" value="save_editors">
<input type="hidden" name="csrf" value="<?=cms_h($vm['csrf'])?>">
<input type="hidden" name="revision" value="<?=cms_h($vm['editors']['revision'])?>">
<?php foreach($vm['editors']['rows'] as $row): ?>
<label><?=cms_h($row['name'])?> · <?=cms_h($row['version'])?> · <?=cms_h(cms_t(!$row['ready']?'editor_missing':(!empty($row['approved'])?'editor_ready':'editor_review')))?><input type="checkbox" name="enabled[]" value="<?=cms_h($row['id'])?>" <?=$row['enabled']&&$row['ready']?'checked':''?> <?=$row['ready']?'':'disabled'?>></label>
<small><code><?=cms_h($row['directory'])?>/</code></small>
<?php endforeach; ?><button><?=cms_h(cms_t('save'))?></button>
</form>
