<?php
$choiceMultiple=$choiceField['field_type']==='choices';
$choiceSelected=cms_content_choice_ids($choiceField['field_type'],$choiceValue);
$choiceName='values['.$choiceKey.']'.($choiceMultiple?'[]':'');
?>
<?php if($choiceMultiple): ?><input type="hidden" name="<?=cms_h($choiceName)?>" value=""><?php endif; ?>
<select name="<?=cms_h($choiceName)?>" <?=$choiceMultiple?'multiple':''?>>
<?php if(!$choiceMultiple): ?><option value="">—</option><?php endif; ?>
<?php foreach($choiceField['options'] as $choiceId=>$choiceOption): ?><option value="<?=cms_h($choiceId)?>" <?=in_array($choiceId,$choiceSelected,true)?'selected':''?>><?=cms_h(cms_text_version($choiceOption['title'],$choiceOption['title_i18n'],$choiceLocale,4096))?></option><?php endforeach; ?>
</select>
