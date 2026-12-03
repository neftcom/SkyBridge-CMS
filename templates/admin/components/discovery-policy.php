<?php $d=$vm['discovery'];$siteSpecs=array_filter($d['specs'],static fn($s)=>!empty($s['site_modes'])); ?>
<?php if($siteSpecs): ?><details open><summary><?=cms_h(cms_t('admin_site_defaults'))?></summary>
<form method="post" class="core-field-form" action="core.php?view=<?=cms_h($d['view'])?>">
<?=sps_admin_csrf_input()?><?=cms_field_hidden(['act'=>'save_discovery','discovery_action'=>'site','complete'=>'1','catalog'=>$d['catalog_token']])?>
<?php $labels=['auto'=>'content_auto','1'=>'yes','0'=>'no','deny'=>'blocked'];foreach($siteSpecs as $key=>$spec): ?>
<label><?=cms_h($spec['name']??cms_t($spec['label']))?><select name="policy[<?=cms_h($key)?>]"><?php foreach($spec['site_modes'] as $mode): ?><option value="<?=cms_h($mode)?>" <?=($d['policy'][$key]??'auto')===$mode?'selected':''?>><?=cms_h(cms_t($labels[$mode]))?></option><?php endforeach; ?></select></label>
<?php endforeach; ?><button type="submit"><?=cms_h(cms_t('save'))?></button></form></details><?php endif; ?>