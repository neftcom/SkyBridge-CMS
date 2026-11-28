<h3><?=cms_h(cms_t('search'))?></h3>
<p><?=cms_h(cms_t('search_policy_help'))?></p>
<form method="post" action="core.php?view=search" class="core-field-form">
<input type="hidden" name="act" value="save_search">
<input type="hidden" name="csrf" value="<?=cms_h($vm['csrf'])?>">
<input type="hidden" name="revision" value="<?=cms_h($vm['search']['revision'])?>">
<?php foreach($vm['search']['rows'] as $row): ?>
<fieldset><legend><?=cms_h($row['title'])?> <code><?=cms_h($row['id'])?></code></legend>
<label><input type="checkbox" name="disabled[]" value="<?=cms_h($row['id'])?>" <?=$row['disabled']?'checked':''?>> <?=cms_h(cms_t('search_exclude'))?></label>
<?php if($row['files']): ?><label><input type="checkbox" name="files_off[]" value="<?=cms_h($row['id'])?>" <?=$row['files_off']?'checked':''?>> <?=cms_h(cms_t('search_exclude_files'))?></label><?php endif; ?>
<?php foreach($row['types'] as $type): ?><p><?=cms_h($type['label'])?> · <?=cms_h(cms_t('search_policy_title'))?></p>
<?php foreach($type['fields'] as $field): ?><label><input type="checkbox" name="omit[]" value="<?=cms_h($field['token'])?>" <?=$field['omit']?'checked':''?>> <?=cms_h(cms_t('search_exclude_field'))?>: <?=cms_h(cms_t($field['label']==='summary'?'search_summary':'body'))?></label><?php endforeach; ?>
<?php endforeach; ?></fieldset>
<?php endforeach; ?><button><?=cms_h(cms_t('save'))?></button>
</form>
