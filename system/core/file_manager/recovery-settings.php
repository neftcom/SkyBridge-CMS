<?php
if (($status??'')!=='admin') {http_response_code(403);exit;}
$fullIds=array_values(array_filter($dates,static fn($id)=>sps_backup_id_scope($id)===array_keys(sps_backup_categories())));
$selectionIds=array_values(array_filter($dates,static fn($id)=>substr($id,10,2)==='-p'));
$url='core.php?view=backup_files';
$recoveryOptions=static function(array $ids,?string $selected=null): void {
    foreach($ids as $id) { ?><option value="<?=cms_h($id)?>" <?=$selected===$id?'selected':''?>><?=cms_h($id)?></option><?php }
};
?>
<details open><summary><?=cms_h(cms_mt('file_manager','backup_update_restore'))?></summary>
<p><?=cms_h(cms_mt('file_manager','backup_recovery_help'))?></p>
<form method="post" action="<?=$url?>"><?=sps_admin_csrf_input()?><button name="action" value="update-plan"><?=cms_h(cms_mt('file_manager','backup_check_updates'))?></button></form>
<?php if($updatePlan!==null): ?><p><?=cms_h(sprintf(cms_mt('file_manager','backup_schema_transition'),$updatePlan['from'],$updatePlan['target'],$updatePlan['changed']?cms_mt('file_manager','backup_maintenance_needed'):cms_mt('file_manager','backup_schema_current')))?></p>
<details><summary><?=cms_h(cms_mt('file_manager','backup_module_versions'))?></summary><pre><?=cms_h(json_encode($updatePlan,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))?></pre></details>
<?php if($updatePlan['changed']): ?><p><?=cms_h(cms_mt('file_manager','backup_update_offline'))?></p><pre>php system/cli/database-update.php apply <?=cms_h($updatePlan['id'])?> --offline</pre><?php endif; endif; ?>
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
<h3><?=cms_h(cms_mt('file_manager','backup_verify_tree'))?></h3>
<form method="post" action="<?=$url?>" class="settings-fields"><?=sps_admin_csrf_input()?>
<label><?=cms_h(cms_mt('file_manager','backup_prepared_dir'))?> <input name="restore_name" required pattern="[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}"></label>
<button name="action" value="stage-verify"><?=cms_h(cms_mt('file_manager','backup_verify_inventory'))?></button></form>
<h3><?=cms_h(cms_mt('file_manager','backup_full_restore'))?></h3>
<?php if($fullIds): ?><form method="post" action="<?=$url?>" class="settings-fields"><?=sps_admin_csrf_input()?>
<label><?=cms_h(cms_mt('file_manager','backup_full_archive'))?> <select name="base_archive" required><?php $recoveryOptions($fullIds);?></select></label>
<label><?=cms_h(cms_mt('file_manager','backup_new_directory'))?> <input name="restore_name" required pattern="[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}"></label>
<button name="action" value="restore-full"><?=cms_h(cms_mt('file_manager','backup_prepare_tree'))?></button></form><?php else: ?><p><?=cms_h(cms_mt('file_manager','backup_no_full_archive'))?></p><?php endif; ?>
<h3><?=cms_h(cms_mt('file_manager','backup_selective_restore'))?></h3>
<?php if($fullIds&&$selectionIds): ?><form method="post" action="<?=$url?>" class="settings-fields"><?=sps_admin_csrf_input()?>
<label><?=cms_h(cms_mt('file_manager','backup_base_archive'))?> <select name="base_archive" required><?php $recoveryOptions($fullIds,$recovery['base']??null);?></select></label>
<label><?=cms_h(cms_mt('file_manager','backup_selection_archive'))?> <select name="selection_archive" required><?php $recoveryOptions($selectionIds,$recovery['selection']??null);?></select></label>
<label><input type="checkbox" name="trusted_same_site" value="1" required> <?=cms_h(cms_mt('file_manager','backup_confirm_identity'))?></label>
<button name="action" value="merge-plan"><?=cms_h(cms_mt('file_manager','backup_merge_plan'))?></button></form><?php else: ?><p><?=cms_h(cms_mt('file_manager','backup_both_required'))?></p><?php endif; ?>
<?php if($recovery!==null): ?><details open><summary><?=cms_h(cms_mt('file_manager','backup_merge_result'))?></summary><pre><?=cms_h(json_encode($recovery,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))?></pre></details>
<?php if(!isset($recovery['status'])&&($recovery['report']['ready_for_merge_review']??false)): ?>
<form method="post" action="<?=$url?>" class="settings-fields"><?=sps_admin_csrf_input()?>
<?php foreach(['base_archive'=>$recovery['base'],'selection_archive'=>$recovery['selection'],'plan_id'=>$recovery['id']] as $key=>$value): ?><input type="hidden" name="<?=cms_h($key)?>" value="<?=cms_h($value)?>"><?php endforeach;?>
<label><?=cms_h(cms_mt('file_manager','backup_new_directory'))?> <input name="restore_name" required pattern="[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}"></label>
<label><input type="checkbox" name="trusted_same_site" value="1" required> <?=cms_h(cms_mt('file_manager','backup_confirm_plan'))?></label><button name="action" value="merge-stage"><?=cms_h(cms_mt('file_manager','backup_create_restored'))?></button></form>
<?php endif; endif; ?>
</details>
