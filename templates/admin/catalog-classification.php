<?php $h='cms_h';$base=sps_admin_module_url($MODULE,'classification'); ?>
<section class="content">
<?php if($error!==''): ?><p role="alert"><?=$h($error)?></p><?php endif; if(!$vm) return; ?>
<nav class="core-inline"><a href="<?=$h(sps_admin_module_url($MODULE,'catalogs'))?>"><?=$h(cms_t('catalogs'))?></a> <a href="<?=$h(sps_admin_module_url($MODULE))?>"><?=$h(cms_t('catalog_records'))?></a></nav>
<h2><?=$h(cms_t('material_categories'))?></h2>
<?php foreach([...array_values($vm['categories']),['category_key'=>'','parent_key'=>null,'title'=>'','translations'=>[],'revision'=>0]] as $definition): $key=$definition['category_key']; ?>
<details <?=$key===''?'open':''?>><summary><?=$h($key!==''?$definition['label']:cms_t('material_new_category'))?></summary>
<form method="post" class="core-field-form" action="<?=$h($base)?>">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="save_category">
<input type="hidden" name="category_key" value="<?=$h($key)?>"><input type="hidden" name="revision" value="<?=$h($definition['revision'])?>">
<?php require __DIR__.'/components/material-definition-labels.php'; ?>
<label><?=$h(cms_t('material_parent'))?><select name="parent_key"><option value=""><?=$h(cms_t('material_root'))?></option>
<?php foreach($vm['categories'] as $candidate=>$parent): if($candidate===$key) continue; ?><option value="<?=$h($candidate)?>" <?=$candidate===$definition['parent_key']?'selected':''?>><?=$h($parent['label'])?></option><?php endforeach; ?></select></label>
<button><?=$h(cms_t('save'))?></button></form>
<?php if($key!==''): ?><form method="post" action="<?=$h($base)?>"><input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="delete_category"><input type="hidden" name="category_key" value="<?=$h($key)?>"><input type="hidden" name="revision" value="<?=$h($definition['revision'])?>"><button><?=$h(cms_t('delete'))?></button></form><?php endif; ?>
</details><?php endforeach; ?>
<h2><?=$h(cms_t('material_fields'))?></h2>
<?php foreach([...array_values($vm['fields']),['field_key'=>'','title'=>'','translations'=>[],'revision'=>0,'field_type'=>'text','public'=>0,'filterable'=>0,'archived'=>0,'position'=>0]] as $definition): $key=$definition['field_key']; ?>
<details <?=$key===''?'open':''?>><summary><?=$h($key!==''?$definition['label']:cms_t('material_new_field'))?> <?=$definition['archived']?' · '.$h(cms_t('material_archived')):''?></summary>
<form method="post" action="<?=$h($base)?>" class="core-field-form">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="save_material_field"><input type="hidden" name="revision" value="<?=$h($definition['revision'])?>">
<label><?=$h(cms_t('material_field_key'))?><input name="field_key" value="<?=$h($key)?>" required pattern="[a-z][a-z0-9_-]{0,62}" <?=$key!==''?'readonly':''?>></label>
<?php require __DIR__.'/components/material-definition-labels.php'; ?>
<label><?=$h(cms_t('material_field_type'))?><?php if($key!==''): ?><input readonly value="<?=$h(cms_t('material_type_'.$definition['field_type']))?>"><?php else: ?><select name="field_type"><?php foreach($vm['types'] as $type): ?><option value="<?=$h($type)?>"><?=$h(cms_t('material_type_'.$type))?></option><?php endforeach; ?></select><?php endif; ?></label>
<label><?=$h(cms_t('position'))?><input name="position" type="number" min="0" value="<?=$h($definition['position'])?>"></label>
<?php foreach(['public','filterable','archived'] as $flag): ?><label class="core-inline"><input type="checkbox" name="<?=$h($flag)?>" <?=$definition[$flag]?'checked':''?>><?=$h(cms_t('material_'.$flag))?></label><?php endforeach; ?>
<button><?=$h(cms_t('save'))?></button></form>
<?php if($key!==''): ?><form method="post" action="<?=$h($base)?>"><input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="delete_material_field"><input type="hidden" name="field_key" value="<?=$h($key)?>"><input type="hidden" name="revision" value="<?=$h($definition['revision'])?>"><button><?=$h(cms_t('delete'))?></button></form><?php endif; ?>
</details><?php endforeach; ?>
</section>
