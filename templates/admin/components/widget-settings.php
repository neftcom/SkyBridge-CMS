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
