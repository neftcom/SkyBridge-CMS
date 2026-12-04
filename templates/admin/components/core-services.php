<?php $groups=[
    'admin_service_data'=>['database','files','backups','history'],
    'admin_service_content'=>['pages','navigation','site_builder','typed_pages','content','content_types','content_queries','content_views','forms','components','branding','discussions'],
    'admin_service_access'=>['users','access','section_access','security','locale','hosts'],
    'admin_service_integration'=>['modules','wysiwyg','search','public_addresses','output_format','messaging','delivery','ai','events','scheduler']
]; ?>
<div class="structure-table"><table class="tables"><thead><tr><th><?=cms_h(cms_t('admin_services_short'))?></th><th>ID</th></tr></thead><tbody>
<?php foreach($groups as $label=>$ids): ?><tr><th colspan="2" scope="rowgroup"><?=cms_h(cms_t($label))?></th></tr>
<?php foreach($ids as $id): if(!isset($vm['services'][$id]))continue; ?><tr><td><?=cms_h(cms_t($vm['services'][$id]))?></td><td><code><?=cms_h($id)?></code></td></tr><?php endforeach; endforeach; ?></tbody></table></div>
<h3><?=cms_h(cms_t('core_components'))?></h3>
<div class="structure-table"><table class="tables"><thead><tr><th><?=cms_h(cms_t('name'))?></th><th><?=cms_h(cms_t('status'))?></th><th><?=cms_h(cms_t('settings_explanation'))?></th></tr></thead><tbody>
<?php foreach($vm['core_packages'] as $id=>$row): ?><tr><td><?=cms_h($row['title'])?></td><td><?=cms_h($vm['core_health_labels'][$row['state']]??$row['state'])?></td><td><?=cms_h(implode(', ',$row['extensions']))?>
<?php if($row['missing']): ?><details><summary><?=count($row['missing'])?></summary><ul><?php foreach($row['missing'] as $path): ?><li><code><?=cms_h($path)?></code></li><?php endforeach; ?></ul></details><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div>