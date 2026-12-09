<?php
// Included only by the authenticated owner controllers. All text is escaped.
$catalogQuery=$packageCatalog['kind']==='modules'?['group'=>'diagnostics']:['kind'=>$packageCatalog['kind']];
$catalogAction=$packageCatalog['kind']==='modules'?'modules.php':'update.php';
?>
<section class="core-field-form" aria-label="<?=cms_h(cms_t('package_catalog_title'))?>">
<h3><?=cms_h(cms_t('package_catalog_title'))?></h3>
<form method="get" action="<?=cms_h($catalogAction)?>">
<?php foreach($catalogQuery as $name=>$value): ?><input type="hidden" name="<?=cms_h($name)?>" value="<?=cms_h($value)?>"><?php endforeach; ?>
<input type="hidden" name="catalog" value="1"><button type="submit"><?=cms_h(cms_t('up_check'))?></button></form>
<p class="comment"><?=cms_h(cms_t('package_catalog_help'))?></p>
<?php if($packageCatalog['state']==='error'): ?><p role="alert"><?=cms_h(cms_t('unavailable'))?></p>
<?php elseif($packageCatalog['state']==='ready'): ?>
<?php if(!$packageCatalog['rows']): ?><p role="status"><?=cms_h(cms_t('empty'))?></p>
<?php else: ?><div class="table-scroll"><table class="tables"><thead><tr>
<th scope="col"><?=cms_h(cms_t('name'))?></th><th scope="col"><?=cms_h(cms_t('description'))?></th>
<th scope="col"><?=cms_h(cms_t('package_catalog_available'))?></th><th scope="col"><?=cms_h(cms_t('package_catalog_installed'))?></th>
<th scope="col"><?=cms_h(cms_t('component_size'))?></th><th scope="col"><?=cms_h(cms_t('structure_actions'))?></th>
</tr></thead><tbody>
<?php $currentGroup=null;foreach($packageCatalog['rows'] as $offer): ?>
<?php if($packageCatalog['kind']==='modules'&&$currentGroup!==$offer['group']): $currentGroup=$offer['group']; ?><tr><th colspan="6" scope="colgroup"><?=cms_h(cms_module_group_label($currentGroup))?></th></tr><?php endif; ?>
<tr>
<th scope="row"><?=cms_h($offer['title'])?><small class="admin-secondary"><?=cms_h($offer['id'])?></small></th>
<td><?=cms_h($offer['purpose'])?><small class="admin-secondary"><?=cms_h($offer['description'])?></small></td>
<td><?=cms_h($offer['version'])?><small class="admin-secondary">API <?=cms_h($offer['core_api'])?></small>
<?php if(isset($offer['upstream_version'])): ?><small class="admin-secondary"><?=cms_h($offer['upstream_version'].' · '.$offer['license'])?></small><?php endif; ?></td>
<td><?=cms_h($offer['installed']?:'—')?></td><td><?=cms_h($offer['bytes'])?> B</td>
<td><?php if($offer['compatible']): ?><a href="<?=cms_h($offer['url'])?>" rel="noreferrer"><?=cms_h(cms_t('admin_download'))?></a>
<?php else: ?><span><?=cms_h(cms_t('unavailable'))?></span><?php endif; ?>
<?php if($packageCatalog['kind']==='vendor'&&$offer['compatible']): ?>
<?php if(($offer['prepare_state']??null)==='ready'): ?>
<form method="post" action="/vid/update.php?kind=vendor#vendor-preparation">
    <?=sps_admin_csrf_input()?>
    <input type="hidden" name="vendor_action" value="prepare_catalog">
    <input type="hidden" name="id" value="<?=cms_h($offer['id'])?>">
    <input type="hidden" name="version" value="<?=cms_h($offer['version'])?>">
    <input type="hidden" name="sha256" value="<?=cms_h($offer['sha256'])?>">
    <label><?=cms_h(cms_t('password'))?> <input type="password" name="password" autocomplete="current-password" required></label>
    <button type="submit"><?=cms_h(cms_t('up_vendor_prepare_action'))?></button>
</form>
<?php else: ?><small class="admin-secondary"><?=cms_h(cms_t(($offer['prepare_state']??null)==='unpinned'?'up_vendor_prepare_pin':'up_vendor_prepare_unregistered'))?></small><?php endif; ?>
<?php endif; ?>
<details><summary>SHA-256</summary><code style="overflow-wrap:anywhere"><?=cms_h($offer['sha256'])?></code></details></td>
</tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php endif; ?>
</section>
