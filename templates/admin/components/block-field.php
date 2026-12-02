<?php $name='config['.$field['key'].']'; ?>
<?php if(isset($field['feed_controls'])): $feedControls=$field['feed_controls'];$feedName='config[feed_modes]';require __DIR__.'/feed-mode-controls.php'; ?>
<?php elseif($field['type']==='ordered_fields'): ?><div data-content-order-editor><label><?=$h($field['label'])?><textarea name="<?=$h($name)?>" rows="3" data-content-order><?=$h($field['value'])?></textarea><small><?=$h(cms_t('content_order_help'))?></small></label>
<span data-content-field-tools data-options="<?=$h(json_encode($field['options'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))?>"><select data-content-field-choice aria-label="<?=$h(cms_t('material_fields'))?>"><option value="*"><?=$h(cms_t('all'))?></option><option value="-"><?=$h(cms_t('content_none'))?></option></select><button type="button" data-content-field-add><?=$h(cms_t('add'))?></button></span></div>
<?php else: ?><label><?=$h($field['label'])?>
<?php require_once dirname(__DIR__,2).'/base-minimal/components/field-control.php';
$control=$field;$control['empty']=$field['empty']??'';$control['rows']=5;
if ($control['type']==='number') $control['type']='integer';
echo cms_field_control($name,$control,(string)$field['value']); ?></label><?php endif; ?>

