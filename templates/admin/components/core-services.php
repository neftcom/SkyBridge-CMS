<?php $groups=[
    'admin_service_data'=>['database','files','backups','history'],
    'admin_service_content'=>['pages','navigation','site_builder','typed_pages','content','content_types','content_queries','content_views','forms','components','branding','discussions'],
    'admin_service_access'=>['users','access','section_access','paid_access','security','locale','hosts'],
    'admin_service_integration'=>['modules','wysiwyg','search','public_addresses','output_format','network','messaging','delivery','ai','events','scheduler','calculations']
]; ?>
<div class="structure-table"><table class="tables"><thead><tr><th><?=cms_h(cms_t('admin_services_short'))?></th><th>ID</th></tr></thead><tbody>
<?php foreach($groups as $label=>$ids): ?><tr><th colspan="2" scope="rowgroup"><?=cms_h(cms_t($label))?></th></tr>
<?php foreach($ids as $id): if(!isset($vm['services'][$id]))continue; ?><tr><td><?=cms_h(cms_t($vm['services'][$id]))?></td><td><code><?=cms_h($id)?></code></td></tr><?php endforeach; endforeach; ?></tbody></table></div>
<h3><?=cms_h(cms_t('core_components'))?></h3>
<div class="structure-table"><table class="tables"><thead><tr><th><?=cms_h(cms_t('name'))?></th><th><?=cms_h(cms_t('status'))?></th><th><?=cms_h(cms_t('settings_explanation'))?></th></tr></thead><tbody>
<?php foreach($vm['core_packages'] as $id=>$row): ?><tr><td><?=cms_h($row['title'])?></td><td><?=cms_h($vm['core_health_labels'][$row['state']]??$row['state'])?></td><td><?=cms_h(implode(', ',$row['extensions']))?>
<?php if($row['missing']): ?><details><summary><?=count($row['missing'])?></summary><ul><?php foreach($row['missing'] as $path): ?><li><code><?=cms_h($path)?></code></li><?php endforeach; ?></ul></details><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php
$inventory=$vm['thematic_blocks']??['blocks'=>[],'issues'=>[]];$lang=cms_ui_locale();
$label=static fn($id)=>cms_core_service_block_label($id,$lang);
$state=static fn($id)=>cms_core_service_block_state_label($id,$lang);
$yes=static fn($on)=>cms_t($on?'yes':'no');
?>
<h3><?=cms_h(cms_t('thematic_blocks'))?></h3>
<p><?=cms_h(cms_t('thematic_inventory_help'))?></p>
<?php if($inventory['issues']): ?><ul><?php foreach($inventory['issues'] as $id=>$problem): ?><li><code><?=cms_h($id)?></code> · <?=cms_h($state($problem))?></li><?php endforeach; ?></ul><?php endif; ?>
<div class="structure-table"><table class="tables"><thead><tr>
<th><?=cms_h(cms_t('name'))?></th><th><?=cms_h(cms_t('module_version'))?> / API</th>
<th><?=cms_h(cms_t('thematic_distribution'))?></th><th><?=cms_h(cms_t('thematic_site_selection'))?></th>
<th><?=cms_h(cms_t('status'))?></th><th><?=cms_h(cms_t('settings_explanation'))?></th>
</tr></thead><tbody>
<?php foreach($inventory['blocks'] as $id=>$row): ?><tr>
<td><strong><?=cms_h($label($id))?></strong><br><code><?=cms_h($id)?></code><br><?=cms_h(cms_core_service_block_label($id,$lang,true))?></td>
<td><?=cms_h($row['version'])?> / <?=cms_h($row['api'])?></td>
<td><?=cms_h($yes($row['deployed']))?><br><?=cms_h(cms_t('thematic_code'))?>: <?=cms_h($state($row['code']))?></td>
<td><?=cms_h($yes($row['site_selected']))?></td><td><?=cms_h($state($row['state']))?></td>
<td><details><summary><?=cms_h(cms_t('thematic_operations'))?> (<?=count($row['operation_versions'])?>)</summary><ul>
<?php foreach($row['operation_versions'] as $op=>$version): ?><li><code><?=cms_h('block.'.$id.'.'.$op)?></code> v<?=cms_h($version)?></li><?php endforeach; ?></ul></details>
<?php if($row['dependencies']): ?><details><summary><?=cms_h(cms_t('module_needs'))?> (<?=count($row['dependencies'])?>)</summary><ul>
<?php foreach($row['dependencies'] as $dep=>$pin): ?><li><?=cms_h($label($dep))?> · <code><?=cms_h($dep)?></code> · API <?=cms_h($pin['api'])?> · ≥ <?=cms_h($pin['min_version'])?> · <?=cms_h($state($row['dependency_states'][$dep]))?><br>
<?php foreach($pin['operations'] as $operation=>$version): ?><code><?=cms_h($operation)?> v<?=cms_h($version)?></code> <?php endforeach; ?></li><?php endforeach; ?></ul></details><?php endif; ?>
<?php if($row['consumers']): ?><details><summary><?=cms_h(cms_t('module_used_by'))?> (<?=count($row['consumers'])?>)</summary><ul>
<?php foreach($row['consumers'] as $module=>$requirement): ?><li><?=cms_h(cms_mt($module,'title',$module))?> · <code><?=cms_h($module)?></code> · API <?=cms_h($requirement['required']['api'])?> · ≥ <?=cms_h($requirement['required']['min_version'])?> · <?=cms_h($state($requirement['state']))?></li><?php endforeach; ?></ul></details><?php endif; ?>
</td></tr><?php endforeach; ?></tbody></table></div>
