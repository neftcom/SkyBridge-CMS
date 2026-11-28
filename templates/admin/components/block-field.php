<?php $name='config['.$field['key'].']'; ?>
<?php if($field['type']==='ordered_fields'): ?><div data-content-order-editor><label><?=$h($field['label'])?><textarea name="<?=$h($name)?>" rows="3" data-content-order><?=$h($field['value'])?></textarea><small><?=$h(cms_t('content_order_help'))?></small></label>
<span data-content-field-tools data-options="<?=$h(json_encode($field['options'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))?>"><select data-content-field-choice aria-label="<?=$h(cms_t('material_fields'))?>"><option value="*"><?=$h(cms_t('all'))?></option><option value="-"><?=$h(cms_t('content_none'))?></option></select><button type="button" data-content-field-add><?=$h(cms_t('add'))?></button></span></div>
<?php else: ?><label><?=$h($field['label'])?>
<?php if ($field['type']==='select'): ?>
<select name="<?=$h($name)?>" <?=$field['required']?'required':''?>><option value=""></option>
<?php foreach($field['options']??[] as $value=>$label): ?><option value="<?=$h($value)?>" <?=(string)$field['value']===(string)$value?'selected':''?>><?=$h($label)?></option><?php endforeach; ?>
</select>
<?php elseif($field['type']==='textarea'): ?><textarea name="<?=$h($name)?>" rows="5" <?=$field['required']?'required':''?>><?=$h($field['value'])?></textarea>
<?php elseif($field['type']==='checkbox'): ?><input type="hidden" name="<?=$h($name)?>" value="0"><input type="checkbox" name="<?=$h($name)?>" value="1" <?=!empty($field['value'])?'checked':''?>>
<?php else: ?><input type="<?=$h($field['type'])?>" name="<?=$h($name)?>" value="<?=$h($field['value'])?>" <?=$field['required']?'required':''?><?php if(isset($field['min'])): ?> min="<?=$h($field['min'])?>"<?php endif; ?><?php if(isset($field['max'])): ?> max="<?=$h($field['max'])?>"<?php endif; ?>>
<?php endif; ?></label><?php endif; ?>
