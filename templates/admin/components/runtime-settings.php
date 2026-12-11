<?php $runtime=$vm['runtime'];$h='cms_h'; ?>
<div class="admin-status-summary">
<p><strong>PHP <?=$h($runtime['version'])?></strong> · <?=$h($runtime['sapi'])?></p>
<p><strong><?=$h($vm['database']['name'])?> <?=$h($vm['database']['version']??'—')?></strong> · <?=cms_h(cms_t('schema_ready'))?>: <?=$h($vm['database']['target'])?></p>
<p><?=cms_h(cms_t($runtime['core_ready']?'settings_runtime_ready':'settings_runtime_setup'))?> · <?=cms_h(cms_t($runtime['full_ready']?'schema_ready':'settings_check_needed'))?></p>
</div>
<p class="comment"><?=cms_h(cms_t('settings_runtime_help'))?></p>
<div class="admin-disclosure-group" data-admin-disclosures aria-label="<?=cms_h(cms_t('admin_runtime_short'))?>">
<?php foreach(['core'=>'admin_runtime_core','feature'=>'admin_runtime_features','advisory'=>'admin_runtime_advisory'] as $scope=>$label):
$checks=array_filter($runtime['checks'],static fn($r)=>$r['scope']===$scope);if(!$checks)continue; ?>
<details class="settings-advanced" <?=$scope==='core'?'open':''?>><summary><?=cms_h(cms_t($label))?> · <?=count($checks)?></summary>
<div class="structure-table"><table class="tables"><thead><tr><th><?=cms_h(cms_t('settings_check'))?></th><th><?=cms_h(cms_t('status'))?></th><th><?=cms_h(cms_t('settings_explanation'))?></th></tr></thead><tbody>
<?php foreach($checks as $check): ?><tr><td><?=$h($check['label'])?></td><td><?=$h(['ok'=>cms_t('schema_ready'),'warn'=>cms_t('settings_check_needed'),'error'=>cms_t('settings_setup_needed')][$check['status']])?></td><td><?=$h($check['detail'])?></td></tr><?php endforeach; ?>
</tbody></table></div></details><?php endforeach; ?></div>
<p class="comment"><?=cms_h(cms_t('settings_cli_help'))?> <code>php system/cli/runtime-check.php --release</code>. <?=cms_h(cms_t('settings_separate_checks'))?></p>
