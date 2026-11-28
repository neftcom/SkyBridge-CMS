<p><?=$h($tr('access_help'))?></p>
<?php foreach(['role'=>'roles','group'=>'groups'] as $kind=>$plural): ?>
<h3><?=$h($tr($plural))?></h3>
<?php foreach([...$vm['access'][$plural],[$kind.'_id'=>'','title'=>'','revision'=>0,'permissions'=>[],'roles'=>[],'quota_bytes'=>0]] as $item): ?>
<details <?=$item['revision']?'':'open'?>><summary><?=$h($item['title']?:$tr('add'))?></summary>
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
<div class="core-inline"><button name="act" value="save_<?=$h($kind)?>"><?=$h($tr('save'))?></button><?php if($item['revision']&&!in_array($item[$kind.'_id'],['member','members'],true)): ?><button name="act" value="delete_<?=$h($kind)?>" formnovalidate><?=$h($tr('delete'))?></button><?php endif; ?></div>
</form></details>
<?php endforeach; endforeach; ?>
