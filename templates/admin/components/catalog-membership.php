<fieldset class="core-field-form">
<legend><?=cms_h(cms_t('j0314'))?></legend>
<input type="hidden" name="catalog_revision" value="<?=cms_h($catalogForm['revision'])?>">
<?php foreach($catalogForm['options'] as $scope=>$label): ?><label class="core-inline"><input type="checkbox" name="catalog_scopes[]" value="<?=cms_h($scope)?>" <?=in_array($scope,$catalogForm['scopes'],true)?'checked':''?>><?=cms_h($label)?></label><?php endforeach; ?>
<p class="comment"><?=cms_h(cms_t('j0315'))?> <a href="<?=cms_h(sps_admin_module_url($kind,'catalogs'))?>"><?=cms_h(cms_t('j0311'))?></a></p>
<?php if($edit): ?><p><a href="<?=cms_h(sps_admin_module_url($kind,'metadata').'&id='.rawurlencode($id))?>"><?=cms_h(cms_t('j0282'))?></a></p><?php endif; ?>
</fieldset>
