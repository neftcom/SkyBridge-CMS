<?php $rights=$vm['individual_model'];$identity=['csrf'=>$vm['csrf'],'account_id'=>$a['id'],'revision'=>$a['revision'],'account_page'=>$vm['accounts']['number']]; ?>
<p><?=$h($tr('account_individual_help'))?></p>
<h3><?=$h($tr('account_global_permissions'))?></h3>
<form method="post" class="core-field-form" action="<?=$h($base)?>">
<?=cms_field_hidden($identity+['act'=>'individual_global'])?>
<fieldset><legend><?=$h($tr('permissions'))?></legend>
<?php foreach($vm['access']['permissions'] as $id=>$label): ?><label class="core-inline"><input type="checkbox" name="permissions[]" value="<?=$h($id)?>" <?=in_array($id,$rights['grants'],true)?'checked':''?>><?=$h($label)?></label><?php endforeach; ?>
</fieldset><input type="hidden" name="complete" value="1"><button><?=$h($tr('save_access'))?></button></form>
<h3><?=$h($tr('account_scope_permissions'))?></h3>
<?php foreach($rights['scopes'] as $key=>$scope): ?>
<details><summary><?=$h($scope['title'])?> · <code><?=$h($key)?></code></summary>
<form method="post" class="core-field-form" action="<?=$h($base)?>">
<?=cms_field_hidden($identity+['act'=>'individual_scope','type_key'=>$key])?>
<fieldset><legend><?=$h($tr('permissions'))?></legend>
<?php foreach($rights['bits'] as $id=>$bit): ?><label class="core-inline"><input type="checkbox" name="permissions[]" value="<?=$h($id)?>" <?=(($scope['mask']&$bit)!==0)?'checked':''?>><?=$h($tr('scope_permission_'.$id))?></label><?php endforeach; ?>
</fieldset><input type="hidden" name="complete" value="1"><button><?=$h($tr('save_access'))?></button></form>
</details>
<?php endforeach; ?>
