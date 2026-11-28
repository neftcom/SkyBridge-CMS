<?php foreach($fields as $key=>$field):
    $kind=$field['type'];$name='values['.$key.']';$required=!empty($field['required']);
    $maxlength=$field['max_chars']??null;
?>
<label><?=cms_h($field['label'])?>
<?php if($kind==='textarea'): ?>
<textarea name="<?=cms_h($name)?>" rows="5" <?=$required?'required':''?><?php if(is_int($maxlength)): ?> maxlength="<?=$maxlength?>"<?php endif; ?>></textarea>
<?php elseif(in_array($kind,['choice','choices','boolean'],true)): $options=$kind==='boolean'?['1'=>cms_t('yes'),'0'=>cms_t('no')]:$field['options'];$multiple=$kind==='choices'; ?>
<?php if($multiple): ?><input type="hidden" name="<?=cms_h($name.'[]')?>" value=""><?php endif; ?>
<select name="<?=cms_h($name.($multiple?'[]':''))?>" <?=$required?'required':''?> <?=$multiple?'multiple':''?>><?php if(!$multiple): ?><option value="">—</option><?php endif; ?>
<?php foreach($options as $option=>$label): ?><option value="<?=cms_h($option)?>"><?=cms_h($label)?></option><?php endforeach; ?>
</select>
<?php else: $inputType=match($kind) {'phone'=>'tel','email'=>'email','date'=>'date','url'=>'url',default=>'text'}; ?>
<input name="<?=cms_h($name)?>" type="<?=$inputType?>" <?=$required?'required':''?><?php if(is_int($maxlength)): ?> maxlength="<?=$maxlength?>"<?php endif; ?><?php if(isset($field['autocomplete'])): ?> autocomplete="<?=cms_h($field['autocomplete'])?>"<?php endif; ?><?=$kind==='number'?' inputmode="decimal"':''?>>
<?php endif; ?>
</label>
<?php endforeach; ?>
