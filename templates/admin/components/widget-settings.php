<?php $widgets=$vm['widgets'];$labels=['auto'=>'structure_function_automatic','1'=>'yes','0'=>'no','deny'=>'blocked']; ?>
<p class="comment"><?=cms_h(cms_t('admin_widget_help'))?></p>
<form method="post" action="core.php?view=widgets" class="core-field-form"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'save_widgets','catalog'=>$widgets['token'],'complete'=>'1'])?>
<div class="structure-table"><table class="tables"><thead><tr><th scope="col"><?=cms_h(cms_t('admin_widgets'))?></th><th scope="col"><?=cms_h(cms_t('admin_site_defaults'))?></th></tr></thead><tbody>
<?php foreach($widgets['specs'] as $key=>$spec): $label=$spec['name']??cms_t($spec['label']); ?>
<tr><th scope="row"><?=cms_h($label)?></th><td><?php if(!$spec['site_modes']): ?><?=cms_h(cms_t('structure_function_automatic'))?><?php else: ?>
<select name="policy[<?=cms_h($key)?>]" aria-label="<?=cms_h($label)?>">
<?php foreach($spec['site_modes'] as $mode): ?><option value="<?=cms_h($mode)?>" <?=($widgets['policy'][$key]??'auto')===$mode?'selected':''?>><?=cms_h(cms_t($labels[$mode]))?></option><?php endforeach; ?></select><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<button type="submit"<?=cms_admin_icon_control('save',cms_t('save'))?>><?=cms_admin_icon('save')?></button></form>

<?php if(isset($vm['surfaces'])): $surfaces=$vm['surfaces'];$scope=$surfaces['scope']; ?>
<section class="content">
<h2><?=cms_h(cms_t('ui_surfaces_title'))?></h2>
<p class="comment"><?=cms_h(cms_t('ui_surfaces_help'))?></p>
<form method="get" action="core.php" class="core-field-form">
<?=cms_field_hidden(['view'=>'widgets'])?>
<label><?=cms_h(cms_t('ui_surface_scope'))?><select name="surface_scope">
<option value="site" <?=$scope==='site'?'selected':''?>><?=cms_h(cms_t('ui_scope_site'))?></option>
<?php foreach($surfaces['pages'] as $uid=>$label): ?><option value="<?=cms_h($uid)?>" <?=$scope===$uid?'selected':''?>><?=cms_h($label)?></option><?php endforeach; ?>
</select></label><button><?=cms_h(cms_t('component_value_open'))?></button>
</form>
<?php if($surfaces['rows']): ?>
<form method="post" action="core.php?view=widgets&amp;surface_scope=<?=cms_h($scope)?>" class="core-field-form">
<?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'save_surfaces','surface_scope'=>$scope,'surface_token'=>$surfaces['token']])?>
<div class="structure-table"><table class="tables"><thead><tr>
<th scope="col"><?=cms_h(cms_t('modules'))?></th><th scope="col"><?=cms_h(cms_t('ui_surface_context'))?></th>
<th scope="col"><?=cms_h(cms_t('ui_surface_zone'))?></th><th scope="col"><?=cms_h(cms_t('settings'))?></th>
<th scope="col"><?=cms_h(cms_t('ui_surface_position'))?></th>
</tr></thead><tbody>
<?php foreach($surfaces['rows'] as $key=>$row): $label=$row['label'];$zone=cms_t('ui_zone_'.str_replace('-','_',$row['zone']));$base='surfaces['.$key.']'; ?>
<tr><th scope="row"><?=cms_h(cms_mt($row['module'],'title',$row['module']))?> · <?=cms_h($label)?></th>
<td><?=cms_h(cms_t('ui_context_'.$row['context']))?></td><td><?=cms_h($zone)?></td>
<td><select name="<?=cms_h($base.'[mode]')?>" aria-label="<?=cms_h($label.' · '.$zone)?>">
<?php foreach(['inherit','on','off'] as $mode): ?><option value="<?=$mode?>" <?=$mode===$row['mode']?'selected':''?>><?=cms_h(cms_t('ui_mode_'.$mode).($mode==='inherit'?' ('.cms_t('ui_mode_'.$row['effective']).')':''))?></option><?php endforeach; ?>
</select></td><td><input type="number" min="0" step="1" name="<?=cms_h($base.'[position]')?>" aria-label="<?=cms_h(cms_t('ui_surface_position').' · '.$label.' · '.$zone)?>" value="<?=cms_h($row['position'])?>" required></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?=cms_field_hidden(['complete'=>'1'])?>
<button type="submit"<?=cms_admin_icon_control('save',cms_t('save'))?>><?=cms_admin_icon('save')?></button>
</form>
<?php else: ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
</section>
<?php endif; ?>
