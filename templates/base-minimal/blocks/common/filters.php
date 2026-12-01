<?php if(!empty($m['browse']['invalid'])): ?><p role="alert"><?=cms_h(cms_t('material_filter_invalid'))?></p><?php endif; ?>
<?php if(!$m['detail']&&(!empty($m['browse']['fields'])||!empty($m['browse']['categories']))): $b=$m['browse'];$id=(int)$block['id']; ?>
<form method="get" action="<?=cms_h($b['path'].'#block-'.$id)?>" class="cms-content-filters">
<?php foreach($b['keep'] as $name=>$value): ?><input type="hidden" name="<?=cms_h($name)?>" value="<?=cms_h($value)?>"><?php endforeach; ?>
<?php foreach(['mc'=>['categories','category','material_category'],'mf'=>['fields','field','material_metadata']] as $prefix=>[$options,$key,$label]): if(!$b[$options]) continue; ?>
<label><?=cms_h(cms_t($label))?> <select name="<?=$prefix.'_'.$id?>"><option value=""><?=cms_h(cms_t('all'))?></option><?php foreach($b[$options] as $k=>$label): ?><option value="<?=cms_h($k)?>"<?=$k===$b['input'][$key]?' selected':''?>><?=cms_h($label)?></option><?php endforeach; ?></select></label>
<?php endforeach; ?>
<?php if($b['fields']): ?><label><?=cms_h(cms_t('material_filter_value'))?> <input name="mv_<?=$id?>" value="<?=cms_h($b['input']['value'])?>"></label><small><?=cms_h(cms_t('material_filter_hint'))?></small><?php endif; ?>
<button type="submit"><?=cms_h(cms_t('material_filter_apply'))?></button> <a href="<?=cms_h($b['reset'].'#block-'.$id)?>"><?=cms_h(cms_t('material_filter_reset'))?></a>
</form>
<?php foreach($b['choices']??[] as $key=>$options): ?>
<details class="cms-filter-choices"><summary><?=cms_h($b['fields'][$key])?> · <?=cms_h(cms_t('material_filter_value'))?></summary><ul>
<?php foreach($options as $value=>$option): ?><li><a href="<?=cms_h($option['href'])?>"<?=($b['input']['field']===$key&&$b['input']['value']===$value)?' aria-current="true"':''?>><?=cms_h($option['label'])?></a></li><?php endforeach; ?>
</ul></details>
<?php endforeach; ?>
<?php endif; ?>
