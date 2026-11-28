<?php $name='config['.$field['key'].']'; ?>
<label><?=$h($field['label'])?>
<?php if ($field['type']==='select'): ?>
<select name="<?=$h($name)?>" <?=$field['required']?'required':''?>><option value=""></option>
<?php foreach($field['options']??[] as $value=>$label): ?><option value="<?=$h($value)?>" <?=(string)$field['value']===(string)$value?'selected':''?>><?=$h($label)?></option><?php endforeach; ?>
</select>
<?php elseif($field['type']==='textarea'): ?><textarea name="<?=$h($name)?>" rows="5" <?=$field['required']?'required':''?>><?=$h($field['value'])?></textarea>
<?php elseif($field['type']==='checkbox'): ?><input type="hidden" name="<?=$h($name)?>" value="0"><input type="checkbox" name="<?=$h($name)?>" value="1" <?=!empty($field['value'])?'checked':''?>>
<?php else: ?><input type="<?=$h($field['type'])?>" name="<?=$h($name)?>" value="<?=$h($field['value'])?>" <?=$field['required']?'required':''?><?php if(isset($field['min'])): ?> min="<?=$h($field['min'])?>"<?php endif; ?><?php if(isset($field['max'])): ?> max="<?=$h($field['max'])?>"<?php endif; ?>>
<?php endif; ?></label>
