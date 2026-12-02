<?php if (($status??'')!=='admin') {http_response_code(403);exit;} $url='core.php?view=backups'; ?>
<details open><summary><?=cms_h(cms_mt('file_manager','backup_update_restore'))?></summary>
<p><?=cms_h(cms_mt('file_manager','backup_recovery_help'))?></p>
<form method="post" action="<?=$url?>"><?=sps_admin_csrf_input()?><button name="action" value="update-plan"><?=cms_h(cms_mt('file_manager','backup_check_updates'))?></button></form>
<?php if($updatePlan!==null): ?><p><?=cms_h(sprintf(cms_mt('file_manager','backup_schema_transition'),$updatePlan['from'],$updatePlan['target'],$updatePlan['changed']?cms_mt('file_manager','backup_maintenance_needed'):cms_mt('file_manager','backup_schema_current')))?></p>
<details><summary><?=cms_h(cms_mt('file_manager','backup_module_versions'))?></summary><pre><?=cms_h(json_encode($updatePlan,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))?></pre></details>
<?php if($updatePlan['changed']): ?><p><?=cms_h(cms_mt('file_manager','backup_update_offline'))?></p><?php endif; endif; ?>
<h3><?=cms_h(cms_mt('file_manager','backup_checkpoints'))?></h3>
<?php if(!$points): ?><p><?=cms_h(cms_mt('file_manager','backup_no_checkpoints'))?></p><?php else: ?>
<div class="structure-table"><table class="tables"><thead><tr><th><?=cms_h(cms_mt('file_manager','backup_checkpoint'))?></th><th><?=cms_h(cms_t('component_size'))?></th><th><?=cms_h(cms_mt('file_manager','backup_contents'))?></th><th><?=cms_h(cms_t('structure_actions'))?></th></tr></thead><tbody>
<?php foreach($points as $point): ?><tr><td><?=cms_h($point['id'])?></td><td><?=cms_h($point['bytes'])?> B</td><td><?=cms_h($point['complete']?cms_mt('file_manager','backup_files_present'):cms_mt('file_manager','backup_incomplete_checkpoint'))?></td><td>
<form method="post" action="<?=$url?>" class="structure-actions"><?=sps_admin_csrf_input()?><input type="hidden" name="checkpoint" value="<?=cms_h($point['id'])?>">
<button name="action" value="checkpoint-verify"<?=cms_admin_icon_control('check',cms_mt('file_manager','backup_verify_checkpoint'))?>><?=cms_admin_icon('check')?></button>
<button name="action" value="checkpoint-download"<?=cms_admin_icon_control('files',cms_mt('file_manager','backup_download_db'))?>><?=cms_admin_icon('files')?></button></form>
<details><summary><?=cms_h(cms_mt('file_manager','backup_restore_db_separate'))?></summary><form method="post" action="<?=$url?>"><?=sps_admin_csrf_input()?><input type="hidden" name="checkpoint" value="<?=cms_h($point['id'])?>"><label><?=cms_h(cms_mt('file_manager','backup_new_directory'))?> <input name="restore_name" required pattern="[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}"></label>
<button name="action" value="checkpoint-stage"<?=cms_admin_icon_control('check',cms_mt('file_manager','backup_prepare_db'))?>><?=cms_admin_icon('check')?></button></form></details>
</td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</details>
