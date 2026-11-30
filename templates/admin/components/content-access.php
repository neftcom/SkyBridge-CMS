<?php require_once dirname(__DIR__,2).'/base-minimal/components/field-control.php'; ?>
<?php $a=$vm['scoped_access'];$action=$base.'&ctype='.rawurlencode($a['key']); ?>
<p><?=$h($tr('scope_help'))?></p>
<form method="get" class="core-inline"><input type="hidden" name="view" value="section_access"><label><?=$h($tr('content_types'))?><select name="ctype"><?php foreach($a['types'] as $k=>$t): ?><option value="<?=$h($k)?>" <?=$k===$a['key']?'selected':''?>><?=$h(cms_content_type_title($t))?> · <?=$h($k)?></option><?php endforeach; ?></select></label><button><?=$h($tr('find'))?></button></form>
<?php if($a['key']==='') return; ?>
<form action="<?=$h($action)?>" method="post" class="core-field-form"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'save_default','ctype'=>$a['key'],'revision'=>$a['policy']['revision'],'complete'=>'1'])?>
<label><?=$h($tr('scope_visibility'))?><select name="visibility"><?php foreach(['public','registered','assigned'] as $mode): ?><option value="<?=$h($mode)?>" <?=$mode===$a['policy']['visibility']?'selected':''?>><?=$h($tr('scope_visibility_'.$mode))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('scope_default'))?><?=cms_field_select('default_role',array_replace(array_fill_keys(['reader','member','blocked'],''),array_intersect_key($a['options'],array_fill_keys(['reader','member','blocked'],true))),$a['policy']['default_role'])?></label><button><?=$h($tr('save'))?></button></form>
<h3><?=$h($tr('roles'))?></h3>
<?php foreach([...$a['roles'],['role_key'=>'','title'=>'','label'=>$tr('add'),'grants'=>[]]] as $r): ?>
<details><summary><?=$h($r['label'])?></summary><form method="post" action="<?=$h($action)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'save_scope_role','ctype'=>$a['key'],'revision'=>$a['policy']['revision'],'complete'=>'1'])?>
<label>ID<input name="role_key" required value="<?=$h($r['role_key'])?>" <?=$r['role_key']!==''?'readonly':''?>></label>
<label><?=$h($tr('title'))?><input name="title" required value="<?=$h($r['role_key']===''?'':$r['title'])?>"></label>
<?php foreach($a['labels'] as $k=>$label): if($r['role_key']==='blocked'||(in_array($r['role_key'],['member','reader'],true)&&!in_array($k,['view','comment','submit'],true))) continue; ?>
<label class="core-inline"><input type="checkbox" name="permissions[]" value="<?=$h($k)?>" <?=in_array($k,$r['grants'],true)?'checked':''?>><?=$h($label)?></label><?php endforeach; ?>
<button><?=$h($tr('save'))?></button></form></details>
<?php endforeach; ?>
<h3><?=$h($tr('accounts'))?></h3>
<?php foreach([...$a['assignments'],['login'=>'','role_key'=>'']] as $row): ?>
<form method="post" action="<?=$h($action)?>" class="core-inline"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'assign_account','ctype'=>$a['key'],'revision'=>$a['policy']['revision'],'complete'=>'1'])?>
<label><?=$h($tr('username'))?><input name="login" required value="<?=$h($row['login'])?>" <?=$row['login']!==''?'readonly':''?>></label>
<label><?=$h($tr('roles'))?><?=cms_field_select('role_key',$a['options'],$row['role_key'],$tr('scope_inherit'))?></label><button><?=$h($tr('save'))?></button></form>
<?php endforeach; ?>
<h3><?=$h($tr('groups'))?></h3>
<?php foreach($a['groups'] as $group): ?>
<form method="post" action="<?=$h($action)?>" class="core-inline"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'assign_group','ctype'=>$a['key'],'revision'=>$a['policy']['revision'],'complete'=>'1','group_id'=>$group['group_id']])?>
<label><?=$h($group['title'])?><?=cms_field_select('role_key',$a['options'],($a['groupAssignments'][$group['group_id']]??''),$tr('scope_inherit'))?></label><button><?=$h($tr('save'))?></button></form>
<?php endforeach; ?>
