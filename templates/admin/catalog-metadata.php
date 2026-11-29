<?php $h='cms_h';$base=sps_admin_module_url($MODULE,'metadata'); ?>
<section class="content">
<?php if($error!==''): ?><p role="alert"><?=$h($error)?></p><?php endif; if(!$vm) return; ?>
<h2><?=$h(cms_t('material_metadata'))?> · <?=$h($vm['id'])?></h2>
<nav class="core-inline"><a href="<?=$h(sps_admin_module_url($MODULE,'editor').'&id='.rawurlencode($vm['id']))?>"><?=$h(cms_t('edit'))?></a>
<a href="<?=$h(sps_admin_module_url($MODULE,'classification'))?>"><?=$h(cms_t('material_classification'))?></a>
<a href="<?=$h(sps_admin_module_url($MODULE,'catalogs'))?>"><?=$h(cms_t('catalogs'))?></a></nav>
<form method="post" action="<?=$h($base.'&id='.rawurlencode($vm['id']))?>" class="core-field-form">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="save_metadata"><input type="hidden" name="id" value="<?=$h($vm['id'])?>"><input type="hidden" name="metadata_revision" value="<?=$h($vm['revision'])?>">
<fieldset><legend><?=$h(cms_t('material_categories'))?></legend>
<?php foreach($vm['categories'] as $key=>$category): ?><label class="core-inline"><input type="checkbox" name="categories[]" value="<?=$h($key)?>" <?=in_array($key,$vm['state']['categories'],true)?'checked':''?>><?=$h($category['label'])?></label><?php endforeach; ?>
<?php if(!$vm['categories']): ?><p><?=$h(cms_t('empty'))?></p><?php endif; ?></fieldset>
<fieldset><legend><?=$h(cms_t('material_fields'))?></legend>
<?php foreach($vm['fields'] as $key=>$f): if($f['archived']) continue; $name='values['.$key.']';$value=$vm['state']['values'][$key]??''; ?>
<label><?=$h($f['label'])?> <?=$f['public']?'':' · '.$h(cms_t('catalog_private'))?>
<?php require_once dirname(__DIR__).'/components/field-control.php';echo cms_material_control($f,$key,(string)$value,cms_locale(),['rows'=>5,'empty'=>'']); ?></label>
<?php endforeach; ?></fieldset>
<input type="hidden" name="metadata_complete" value="1"><button><?=$h(cms_t('save'))?></button>
</form></section>
