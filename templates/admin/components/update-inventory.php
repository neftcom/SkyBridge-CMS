<?php $t=static fn($key)=>cms_h(cms_t($key)); ?>
<section class="content">
<h2><?=$t('package_catalog_installed')?></h2>
<?php foreach($inventory['issues'] as $issue): ?><p role="alert"><?=cms_h($issue)?></p><?php endforeach; ?>
<div class="table-scroll"><table class="tables"><thead><tr><th><?=$t('name')?></th><th><?=$t('module_version')?></th><th><?=$t('status')?></th></tr></thead><tbody>
<?php foreach($inventory['rows'] as $id=>$row): ?><tr><th scope="row"><?=cms_h($row['label'])?><small class="admin-secondary"><?=cms_h($id)?></small></th><td><?=cms_h($row['version']?:'—')?></td><td><?=cms_h($row['state'])?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if(!$inventory['rows']): ?><p role="status"><?=$t('empty')?></p><?php endif; ?>
<p><?=$t('up_extension_help')?></p>
<?php $packageCatalog=$inventory['catalog'];require __DIR__.'/package-catalog.php'; ?>
</section>
