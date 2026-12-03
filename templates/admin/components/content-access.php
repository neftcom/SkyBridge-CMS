<?php require_once dirname(__DIR__,2).'/base-minimal/components/field-control.php'; ?>
<?php $a=$vm['scoped_access'];$target=$a['local']?['placement_id'=>$a['placement']]:['ctype'=>$a['key']];$action=$base.'&'.http_build_query($target);$pager=' data-admin-list="8" data-previous="'.$h($tr('previous')).'" data-next="'.$h($tr('next')).'"'; ?>
<?php if(empty($vm['panel_section'])): ?>
<form method="get" class="core-inline"><input type="hidden" name="view" value="section_access"><label><?=$h($tr('content_types'))?><select name="ctype"><?php foreach($a['types'] as $k=>$t): ?><option value="<?=$h($k)?>" <?=$k===$a['key']?'selected':''?>><?=$h(cms_content_type_title($t))?> · <?=$h($k)?></option><?php endforeach; ?></select></label><button type="submit"<?=cms_admin_icon_control('search',$tr('find'))?>><?=cms_admin_icon('search')?></button></form><?php endif; ?>
<?php if(!empty($a['placements'])): ?><form method="get" action="core.php" class="core-inline"><input type="hidden" name="view" value="section_access"><label><?=$h($tr('admin_placements'))?><select name="placement_id"><?php foreach($a['placements'] as $id=>$name): ?><option value="<?=$id?>" <?=$id===$a['placement']?'selected':''?>><?=$h($name)?></option><?php endforeach; ?></select></label><button type="submit"<?=cms_admin_icon_control('search',$tr('find'))?>><?=cms_admin_icon('search')?></button></form><?php endif; ?>
<?php if($a['key']===''&&!$a['placement']) return; ?>
<div data-admin-workspace="scope-access" data-admin-label="<?=$h($tr('section_tabs'))?>"><section data-admin-pane="policy" data-label="<?=$h($tr('settings'))?>">
<p><?=$h($tr($a['local']?'placement_access_help':'scope_help'))?></p>
<form action="<?=$h($action)?>" method="post" class="core-field-form"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'save_default',...$target,'revision'=>$a['policy']['revision'],'complete'=>'1'])?>
<?php if($a['local']): ?><label><?=$h($tr('settings'))?><?=cms_field_select('policy_mode',['inherit'=>$tr('scope_inherit'),'local'=>$tr('placement_access_own')],$a['policy']['mode'])?></label><?php endif; ?>
<label><?=$h($tr('scope_visibility'))?><select name="visibility"><?php foreach(['public','registered','assigned'] as $mode): ?><option value="<?=$h($mode)?>" <?=$mode===$a['policy']['visibility']?'selected':''?>><?=$h($tr('scope_visibility_'.$mode))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('scope_default'))?><?=cms_field_select('default_role',array_replace(array_fill_keys(['reader','member','blocked'],''),array_intersect_key($a['options'],array_fill_keys(['reader','member','blocked'],true))),$a['policy']['default_role'])?></label><button type="submit"<?=cms_admin_icon_control('save',$tr('save'))?>><?=cms_admin_icon('save')?></button></form>
</section><?php if(!$a['local']||$a['policy']['mode']==='local'): ?><section data-admin-pane="roles" data-label="<?=$h($tr('roles'))?>"><h3 class="workspace-fallback"><?=$h($tr('roles'))?></h3><div<?=$pager?>>
<?php foreach([...$a['roles'],['role_key'=>'','title'=>'','label'=>$tr('add'),'grants'=>[]]] as $r): ?>
<details name="scope-roles"><summary><?=$h($r['label'])?></summary><form method="post" action="<?=$h($action)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'save_scope_role',...$target,'revision'=>$a['policy']['revision'],'complete'=>'1'])?>
<label>ID<input name="role_key" required value="<?=$h($r['role_key'])?>" <?=$r['role_key']!==''?'readonly':''?>></label>
<label><?=$h($tr('title'))?><input name="title" required value="<?=$h($r['role_key']===''?'':$r['title'])?>"></label>
<?php foreach($a['labels'] as $k=>$label): if($r['role_key']==='blocked'||(in_array($r['role_key'],['member','reader'],true)&&!in_array($k,['view','comment','submit'],true))) continue; ?>
<label class="core-inline"><input type="checkbox" name="permissions[]" value="<?=$h($k)?>" <?=in_array($k,$r['grants'],true)?'checked':''?>><?=$h($label)?></label><?php endforeach; ?>
<button type="submit"<?=cms_admin_icon_control('save',$tr('save'))?>><?=cms_admin_icon('save')?></button></form></details>
<?php endforeach; ?>
</div></section><section data-admin-pane="accounts" data-label="<?=$h($tr('accounts'))?>"><h3 class="workspace-fallback"><?=$h($tr('accounts'))?></h3><div<?=$pager?>>
<?php foreach([...$a['assignments'],['login'=>'','role_key'=>'']] as $row): ?>
<form method="post" action="<?=$h($action)?>" class="core-inline"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'assign_account',...$target,'revision'=>$a['policy']['revision'],'complete'=>'1'])?>
<label><?=$h($tr('username'))?><input name="login" required value="<?=$h($row['login'])?>" <?=$row['login']!==''?'readonly':''?>></label>
<label><?=$h($tr('roles'))?><?=cms_field_select('role_key',$a['options'],$row['role_key'],$tr('scope_inherit'))?></label><button type="submit"<?=cms_admin_icon_control('save',$tr('save'))?>><?=cms_admin_icon('save')?></button></form>
<?php endforeach; ?>
</div></section><section data-admin-pane="groups" data-label="<?=$h($tr('groups'))?>"><h3 class="workspace-fallback"><?=$h($tr('groups'))?></h3><div<?=$pager?>>
<?php foreach($a['groups'] as $group): ?>
<form method="post" action="<?=$h($action)?>" class="core-inline"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'assign_group',...$target,'revision'=>$a['policy']['revision'],'complete'=>'1','group_id'=>$group['group_id']])?>
<label><?=$h($group['title'])?><?=cms_field_select('role_key',$a['options'],($a['groupAssignments'][$group['group_id']]??''),$tr('scope_inherit'))?></label><button type="submit"<?=cms_admin_icon_control('save',$tr('save'))?>><?=cms_admin_icon('save')?></button></form>
<?php endforeach; ?>
</div></section><?php endif; ?></div>
