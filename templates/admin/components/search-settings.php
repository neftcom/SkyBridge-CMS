<p><a href="core.php?view=site_builder&amp;structure=%40functions"><?=cms_h(cms_t('structure_functions'))?> · RSS · JSON Feed</a></p>
<?php require_once dirname(__DIR__,2).'/base-minimal/components/field-control.php'; ?>
<h3><?=cms_h(cms_t('j0379'))?></h3>
<p><?=cms_h(cms_t('j0331'))?></p>
<form method="post" action="core.php?view=search" class="core-field-form">
<?=cms_field_hidden(['act'=>'save_search','csrf'=>$vm['csrf'],'revision'=>$vm['search']['revision']])?>
<?php foreach($vm['search']['rows'] as $row): ?>
<fieldset><legend><?=cms_h($row['title'])?> <code><?=cms_h($row['id'])?></code></legend>
<label><input type="checkbox" name="disabled[]" value="<?=cms_h($row['id'])?>" <?=$row['disabled']?'checked':''?>> <?=cms_h(cms_t('j0328'))?></label>
<?php if($row['files']): ?><label><input type="checkbox" name="files_off[]" value="<?=cms_h($row['id'])?>" <?=$row['files_off']?'checked':''?>> <?=cms_h(cms_t('j0329'))?></label><?php endif; ?>
<?php foreach($row['types'] as $type): ?><p><?=cms_h($type['label'])?> · <?=cms_h(cms_t('j0332'))?></p>
<?php foreach($type['fields'] as $field): ?><label><input type="checkbox" name="omit[]" value="<?=cms_h($field['token'])?>" <?=$field['omit']?'checked':''?>> <?=cms_h(cms_t('j0330'))?>: <?=cms_h(cms_t($field['label']==='summary'?'search_summary':'body'))?></label><?php endforeach; ?>
<?php endforeach; ?></fieldset>
<?php endforeach; ?><button><?=cms_h(cms_t('j0389'))?></button>
</form>
