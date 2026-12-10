<p><?=$h($tr('access_help'))?></p>
<div data-admin-workspace="global-access" data-admin-label="<?=$h($tr('section_tabs'))?>">
<?php if(!empty($vm['access']['public_features']['options'])): $public=$vm['access']['public_features']; ?>
<section data-admin-pane="public-features" data-label="<?=$h($tr('permission_public_features'))?>">
<h3 class="workspace-fallback"><?=$h($tr('permission_public_features'))?></h3>
<p><?=$h($tr('permission_public_features_help'))?></p>
<form method="post" action="<?=$h($base)?>" class="core-field-form">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>">
<input type="hidden" name="revision" value="<?=$h($public['revision'])?>">
<input type="hidden" name="complete" value="1">
<fieldset><legend><?=$h($tr('permissions'))?></legend>
<?php foreach($public['options'] as $id=>$label): ?><label class="core-inline"><input type="checkbox" name="permissions[]" value="<?=$h($id)?>" <?=in_array($id,$public['permissions'],true)?'checked':''?>><?=$h($label)?></label><?php endforeach; ?>
</fieldset>
<button name="act" value="save_public_features"><?=$h($tr('save'))?></button>
</form>
</section>
<?php endif; ?>
<?php foreach(['role'=>'roles','group'=>'groups'] as $kind=>$plural): ?>
<section data-admin-pane="<?=$h($plural)?>" data-label="<?=$h($tr($plural))?>"><h3 class="workspace-fallback"><?=$h($tr($plural))?></h3><div data-admin-list="8" data-previous="<?=$h($tr('previous'))?>" data-next="<?=$h($tr('next'))?>">
<?php foreach([...$vm['access'][$plural],[$kind.'_id'=>'','title'=>'','revision'=>0,'permissions'=>[],'roles'=>[],'quota_bytes'=>0]] as $item): ?>
<details name="access-<?=$h($kind)?>"><summary><?=$h($item['title']?:$tr('add'))?></summary>
<form method="post" action="<?=$h($base)?>" class="core-field-form">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="revision" value="<?=$h($item['revision'])?>">
<label>ID<input name="<?=$h($kind)?>_id" value="<?=$h($item[$kind.'_id'])?>" required <?=$item['revision']?'readonly':''?>></label>
<label><?=$h($tr('title'))?><input name="title" value="<?=$h($item['title'])?>" required></label>
<?php if($kind==='role'): ?><fieldset><legend><?=$h($tr('permissions'))?></legend>
<?php foreach($vm['access']['permissions'] as $id=>$label): ?><label class="core-inline"><input type="checkbox" name="permissions[]" value="<?=$h($id)?>" <?=in_array($id,$item['permissions'],true)?'checked':''?>><?=$h($label)?></label><?php endforeach; ?></fieldset>
<?php else: ?><fieldset><legend><?=$h($tr('roles'))?></legend>
<?php foreach($vm['access']['role_options'] as $id=>$label): ?><label class="core-inline"><input type="checkbox" name="roles[]" value="<?=$h($id)?>" <?=in_array($id,$item['roles'],true)?'checked':''?>><?=$h($label)?></label><?php endforeach; ?></fieldset>
<label><?=$h($tr('quota_bytes'))?><input type="number" min="0" name="quota_bytes" value="<?=$h($item['quota_bytes'])?>" required></label>
<?php endif; ?>
<div class="core-inline"><button name="act" value="save_<?=$h($kind)?>"<?=cms_admin_icon_control('save',$tr('save'))?>><?=cms_admin_icon('save')?></button><?php if($item['revision']&&!in_array($item[$kind.'_id'],['member','members'],true)): ?><button name="act" value="delete_<?=$h($kind)?>" formnovalidate><?=$h($tr('delete'))?></button><?php endif; ?></div>
</form></details>
<?php endforeach; ?></div></section><?php endforeach; ?></div>
