<?php $t=static fn($key)=>cms_h(cms_t($key)); ?>
<section class="content">
<h2><?=$t('package_catalog_installed')?></h2>
<?php foreach($inventory['issues'] as $issue): ?><p role="alert"><?=cms_h($issue)?></p><?php endforeach; ?>
<div class="table-scroll"><table class="tables"><thead><tr><th><?=$t('name')?></th><th><?=$t('module_version')?></th><th><?=$t('status')?></th><?php if($inventory['kind']==='vendor'): ?><th><?=$t('up_vendor_consumers')?></th><?php endif; ?></tr></thead><tbody>
<?php foreach($inventory['rows'] as $id=>$row): ?><tr><th scope="row"><?=cms_h($row['label'])?><small class="admin-secondary"><?=cms_h($id)?></small><?php if(isset($row['directory'])): ?><small class="admin-secondary"><code><?=cms_h($row['directory'])?></code></small><?php endif; ?></th><td><?=cms_h($row['version']?:'—')?><?php if(!empty($row['upstream_version'])): ?><small class="admin-secondary"><?=$t('up_vendor_upstream')?>: <?=cms_h($row['upstream_version'])?></small><?php endif; ?><?php if(!empty($row['expected_version'])): ?><small class="admin-secondary"><?=$t('admin_vendor_target')?>: <?=cms_h($row['expected_version'])?></small><?php endif; ?></td><td><?=cms_h($row['state'])?><?php if(!empty($row['receipt_build'])): ?><small class="admin-secondary"><?=cms_h($row['receipt_build'])?></small><?php endif; ?><?php if(!empty($row['diagnostic'])): ?><small class="admin-secondary"><?=cms_h($row['diagnostic'])?></small><?php endif; ?></td><?php if($inventory['kind']==='vendor'): ?><td><?=cms_h(implode('; ',$row['consumers']??[])?:'—')?></td><?php endif; ?></tr><?php endforeach; ?>
</tbody></table></div>
<?php if(!$inventory['rows']): ?><p role="status"><?=$t('empty')?></p><?php endif; ?>
<p><?=$t('up_extension_help')?></p>
<?php $packageCatalog=$inventory['catalog'];require __DIR__.'/package-catalog.php'; ?>
</section>
