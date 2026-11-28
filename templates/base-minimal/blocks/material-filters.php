<?php $f=$m['filter'];$locale=cms_content_locale(); ?>
<form class="base-form" method="get" action="<?=cms_h($f['action'])?>">
<?php foreach($f['hidden'] as $name=>$value): ?><input type="hidden" name="<?=cms_h($name)?>" value="<?=cms_h($value)?>"><?php endforeach; ?>
<?php if($f['invalid']): ?><p role="status"><?=cms_h(cms_t('material_filter_invalid',$locale))?></p><?php endif; ?>
<?php if($f['categories']): ?><label><?=cms_h(cms_t('material_category',$locale))?><select name="<?=cms_h($f['names']['category'])?>"><option value=""><?=cms_h(cms_t('all',$locale))?></option>
<?php foreach($f['categories'] as $key=>$label): ?><option value="<?=cms_h($key)?>" <?=$key===$f['category']?'selected':''?>><?=cms_h($label)?></option><?php endforeach; ?></select></label><?php endif; ?>
<?php if($f['fields']): ?><label><?=cms_h(cms_t('material_fields',$locale))?><select name="<?=cms_h($f['names']['field'])?>"><option value=""><?=cms_h(cms_t('all',$locale))?></option>
<?php foreach($f['fields'] as $key=>$label): ?><option value="<?=cms_h($key)?>" <?=$key===$f['field']?'selected':''?>><?=cms_h($label)?></option><?php endforeach; ?></select></label>
<label><?=cms_h(cms_t('material_filter_value',$locale))?><input name="<?=cms_h($f['names']['value'])?>" value="<?=cms_h($f['value'])?>"></label>
<p><?=cms_h(cms_t('material_filter_hint',$locale))?></p><?php endif; ?>
<button><?=cms_h(cms_t('material_filter_apply',$locale))?></button><a href="<?=cms_h($f['reset'])?>"><?=cms_h(cms_t('material_filter_reset',$locale))?></a>
</form>
