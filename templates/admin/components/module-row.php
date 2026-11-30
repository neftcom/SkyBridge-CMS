<?php
$active=$row['requested']===true;$ready=$active&&$row['installed'];$label=$labels[$row['state']];
$toggle=$row['optional']&&$row['installed']&&$row['requested']!==null&&($active||(!$row['missing']&&!$row['extensions']));
$url=sps_admin_module_group_url($group);$info='modules.php?act=info&module='.rawurlencode($id);
$settings=$ready?sps_admin_module_settings_url($id):null;
?>
<li><div><a href="<?=cms_h($info)?>"><?=cms_h($row['title'])?></a> <small><?=cms_h($label)?></small></div>
<div class="module-state">
<?php if($toggle): echo sps_admin_button($url,['module'=>$id,'act'=>'switch','enable'=>$active?'0':'1'],$active?cms_t('module_disable'):cms_t('module_enable'),false,sps_admin_visibility_icon($active));
else: echo sps_admin_state_icon($ready,$label);endif; ?>
<a href="<?=cms_h($settings??$info)?>"<?=cms_admin_icon_control('setting',cms_t('settings').' — '.$row['title'])?>><?=cms_admin_icon('setting')?></a>
<?php if($row['optional']&&$row['installed']): ?><details class="cms-icon-delete"><summary<?=cms_admin_icon_control('trash',cms_t('delete').' — '.$row['title'])?>><?=cms_admin_icon('trash')?></summary>
<?php if($active): ?><p><?=cms_h(cms_t('module_remove_off'))?></p><?php else: ?>
<form method="post" action="<?=cms_h($url)?>"><?=sps_admin_csrf_input()?><input type="hidden" name="act" value="remove"><input type="hidden" name="module" value="<?=cms_h($id)?>">
<label><input type="checkbox" name="confirm" value="1" required> <?=cms_h(cms_t('module_remove_confirm'))?></label>
<button type="submit"<?=cms_admin_icon_control('check',cms_t('delete'))?>><?=cms_admin_icon('check')?></button></form><?php endif; ?></details><?php endif; ?>
</div></li>
