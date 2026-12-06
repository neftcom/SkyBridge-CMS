<?php $name='config['.$field['key'].']'; ?>
<?php if(isset($field['feed_controls'])): $feedControls=$field['feed_controls'];$feedName='config[feed_modes]';require __DIR__.'/feed-mode-controls.php'; ?>
<?php elseif(isset($field['feed_source_choices'])): $feedSourceName=$name;$feedSourceValue=(string)$field['value'];$feedSourceChoices=$field['feed_source_choices'];require __DIR__.'/feed-source-controls.php'; ?>
<?php elseif(isset($field['source_choices'])):
$selected=cms_selection_source_ids((string)$field['value']);$choices=$field['source_choices'];
foreach($selected as $id) $choices[$id]??='#'.$id.' · '.cms_t('unavailable'); ?>
<label><?=$h($field['label'])?>
<select name="<?=$h($name)?>[]" multiple size="<?=max(2,min(8,count($choices)))?>">
<?php foreach($choices as $id=>$caption): ?><option value="<?=$h($id)?>" <?=in_array((int)$id,$selected,true)?'selected':''?>><?=$h($caption)?></option><?php endforeach; ?>
</select></label><small><?=$h(cms_t('selection_sources_help'))?></small>
<?php elseif($field['type']==='ordered_fields'): ?><div data-content-order-editor><label><?=$h($field['label'])?><textarea name="<?=$h($name)?>" rows="3" data-content-order><?=$h($field['value'])?></textarea><small><?=$h(cms_t('content_order_help'))?></small></label>
<span data-content-field-tools data-options="<?=$h(json_encode($field['options'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))?>"><select data-content-field-choice aria-label="<?=$h(cms_t('material_fields'))?>"><option value="*"><?=$h(cms_t('all'))?></option><option value="-"><?=$h(cms_t('content_none'))?></option></select><button type="button" data-content-field-add><?=$h(cms_t('add'))?></button></span></div>
<?php else: ?><label><?=$h($field['label'])?>
<?php require_once dirname(__DIR__,2).'/base-minimal/components/field-control.php';
$control=$field;$control['empty']=$field['empty']??'';$control['rows']=5;
if ($control['type']==='number') $control['type']='integer';
echo cms_field_control($name,$control,(string)$field['value']); ?></label><?php endif; ?>

