<?php $d=$vm['discovery']; ?>
<h3><?=cms_h(cms_t('site_builder_sections'))?></h3>
<div class="structure-table"><table class="tables"><thead><tr><th><?=cms_h(cms_t('name'))?></th><th><?=cms_h(cms_t('status'))?></th><th><?=cms_h(cms_t('settings'))?></th></tr></thead><tbody>
<?php foreach($d['structures'] as $id=>$row): ?><tr><td><?=cms_h($row['title'])?><small class="admin-secondary"><?=cms_h($row['address'])?></small></td>
<td><?=cms_h(cms_t($row['active']?'enabled':'structure_off'))?></td><td>
<form method="post" class="core-field-form" action="core.php?view=<?=cms_h($d['view'])?>">
<?=sps_admin_csrf_input()?><?=cms_field_hidden(['act'=>'save_discovery','discovery_action'=>'structure','complete'=>'1','discovery_section'=>$id,'token'=>$row['token'],'catalog'=>$d['catalog_token']])?>
<?php $editable=false;foreach($d['specs'] as $key=>$spec):
if($row['matrix']['blocked'][$key]!==null): ?><span><?=cms_h(cms_t($row['matrix']['blocked'][$key]))?></span><?php else: $editable=true; ?>
<select name="features[<?=cms_h($key)?>]" aria-label="<?=cms_h(($spec['name']??cms_t($spec['label'])).' — '.$row['title'])?>">
<?php foreach($spec['section_modes'] as $mode): ?><option value="<?=cms_h($mode)?>" <?=($row['matrix']['modes'][$key]??'')===$mode?'selected':''?>><?=cms_h(cms_t(['auto'=>'content_auto','0'=>'no','1'=>'yes'][$mode]))?><?=$mode==='auto'?' · '.cms_h(cms_t($row['matrix']['states'][$key]?'yes':'no')):''?></option><?php endforeach; ?></select>
<?php endif; endforeach; if($editable): ?><button type="submit"<?=cms_admin_icon_control('save',cms_t('save'))?>><?=cms_admin_icon('save')?></button><?php endif; ?></form></td></tr><?php endforeach; ?>
</tbody></table></div>