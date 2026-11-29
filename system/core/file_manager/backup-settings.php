<?php
if (($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/core/backup-recovery.php';
$notice='';$preview=null;$recovery=null;$updatePlan=null;$dates=[];$points=[];$failed=false;$policy=['enabled'=>false,'include'=>array_keys(sps_backup_categories()),'keep_dates'=>7];
try {
    $dir=sps_private_area('backups');
    $dates=sps_backup_list($dir);$points=cms_db_checkpoint_list();
    // A damaged policy must not enable automatic jobs or prevent the
    // administrator from replacing it with an explicitly saved valid one.
    try {$policy=sps_backup_policy();}
    catch (Throwable $error) {
        if ($_SERVER['REQUEST_METHOD']!=='POST' || !in_array($_POST['action']??'',['save','save-selection'],true)) throw $error;
    }
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        sps_admin_post();
        // core.php normally holds a shared content gate for writes. Backups
        // take their own exclusive gate after the archive mutex; never upgrade
        // the inherited lock or invert that ordering in this controller.
        if (isset($contentBackupGate)&&is_resource($contentBackupGate)) {fclose($contentBackupGate);$contentBackupGate=null;}
        $action=$_POST['action'] ?? '';
        if (in_array($action,['checkpoint-verify','checkpoint-stage','checkpoint-download','update-plan','restore-full','merge-plan','merge-stage','stage-verify'],true)) {
            if ($action==='stage-verify') {
                $recovery=cms_recovery_verify_stage(cms_recovery_name($_POST['restore_name']??null));
                $notice=cms_mt('file_manager','backup_tree_verified');
            } elseif ($action==='update-plan') {
                $db=cms_db_open_existing();$db->exec('PRAGMA query_only=ON');$updatePlan=cms_db_update_plan($db);$db=null;
            } elseif (str_starts_with($action,'checkpoint-')) {
                $id=cms_db_checkpoint_id($_POST['checkpoint']??null);
                $recovery=cms_db_checkpoint_verify($id);
                if ($action==='checkpoint-download') {
                    // A checkpoint is a sensitive database, never a public URL.
                    $path=cms_db_checkpoint_directory($id).'/site.sqlite3';
                    while(ob_get_level()) if (!ob_end_clean()) throw new RuntimeException('Cannot start protected download.');
                    header('Content-Type: application/vnd.sqlite3');
                    header('Content-Disposition: attachment; filename="'.$id.'.sqlite3"');
                    header('Content-Length: '.filesize($path));header('Cache-Control: no-store');
                    header('X-Content-Type-Options: nosniff');readfile($path);exit;
                }
                if ($action==='checkpoint-stage') {
                    $name=cms_recovery_name($_POST['restore_name']??null);
                    cms_db_checkpoint_stage($id,$name);
                    $notice=sprintf(cms_mt('file_manager','backup_checkpoint_restored'),$name);
                } else $notice=cms_mt('file_manager','backup_checkpoint_verified');
                $recovery=null; // Do not display the full checkpoint manifest.
            } elseif ($action==='restore-full') {
                $recovery=cms_recovery_stage_full(sps_backup_id($_POST['base_archive']??null),cms_recovery_name($_POST['restore_name']??null));
                $notice=cms_mt('file_manager','backup_stage_ready');
            } else {
                if (($_POST['trusted_same_site']??null)!=='1') throw new DomainException(cms_mt('file_manager','backup_trust_required'));
                $base=sps_backup_id($_POST['base_archive']??null);$selection=sps_backup_id($_POST['selection_archive']??null);
                $recovery=$action==='merge-plan'?cms_recovery_selection($base,$selection):
                    cms_recovery_selection($base,$selection,cms_recovery_name($_POST['restore_name']??null),(string)($_POST['plan_id']??''));
                $notice=$action==='merge-plan'?cms_mt('file_manager','backup_merge_checked'):cms_mt('file_manager','backup_selection_restored');
            }
        } elseif (in_array($action,['save-selection','create-selection'],true)) {
            if (($_POST['complete']??null)!=='1') throw new InvalidArgumentException('Incomplete backup selection form.');
            $raw=$_POST['scope_json']??'';
            if (!is_string($raw)) throw new InvalidArgumentException('Invalid scope data.');
            $scope=cms_backup_scope($raw!==''?json_decode($raw,true,32,JSON_THROW_ON_ERROR):($_POST['scope']??null));
            if ($action==='save-selection') {
                $enabled=$_POST['enabled']??'0';
                if (!in_array($enabled,['0','1'],true)) throw new InvalidArgumentException(cms_mt('file_manager','backup_mode_invalid'));
                sps_backup_policy_save($enabled==='1',$policy['include'],sps_backup_retention($_POST['keep_dates']??null),$scope);
                $_SESSION['backup_notice']=cms_mt('file_manager','backup_policy_saved');
            } else {
                $id=sps_backup_create_selected(true,$scope);
                $manifest=sps_backup_verify_archive($dir.'/'.$id.'.zip');
                $_SESSION['backup_notice']=cms_mt('file_manager','backup_selection_verified').' '.sprintf(cms_mt('file_manager','backup_external_counts'),$manifest['external_count'],$manifest['missing_media_count']);
            }
            header('Location: core.php?view=backup_files',true,303);exit;
        }
        elseif (in_array($action,['save','create'],true)) {
            $include=sps_backup_selection($_POST['include'] ?? null);
            if ($action==='save') {
                $enabled=$_POST['enabled'] ?? '0';
                if (!in_array($enabled,['0','1'],true)) throw new InvalidArgumentException(cms_mt('file_manager','backup_mode_invalid'));
                $keep=array_key_exists('keep_dates',$_POST)?sps_backup_retention($_POST['keep_dates']):$policy['keep_dates'];
                sps_backup_policy_save($enabled==='1',$include,$keep);
                $_SESSION['backup_notice']=cms_mt('file_manager','backup_settings_saved');
            } else {
                sps_backup_create(true,$include);
                $_SESSION['backup_notice']=cms_mt('file_manager','backup_created');
            }
            $retry=sps_data_path('logs/backup-retry.dat');
            if (is_file($retry) && ($action==='save' || $include===$policy['include'])) unlink($retry);
            header('Location: core.php?view=backup_files',true,303);exit;
        }
        elseif (in_array($action,['check','verify','preview'],true)) {
        $day=sps_backup_id($_POST['day'] ?? '');
        $lock=sps_storage_lock($dir.'/backup.lock',false);
        try {
            if ($action==='preview') {
                $preview=sps_backup_preview_selected($dir.'/'.$day.'.zip');
                $notice=cms_mt('file_manager','backup_compare_done');
            } elseif ($action==='verify') {
                $manifest=sps_backup_verify_archive($dir.'/'.$day.'.zip');
                $notice=sprintf(cms_mt('file_manager','backup_verified'),count($manifest['files']));
                if (($manifest['version']??null)===2) $notice.=' '.sprintf(cms_mt('file_manager','backup_external_counts'),$manifest['external_count'],$manifest['missing_media_count']);
            } else {
                $stage=$dir.'/.verify-'.bin2hex(random_bytes(12));
                $manifest=sps_backup_unpack($dir.'/'.$day.'.zip',$stage);
                sps_backup_remove_tree($stage);$notice=($manifest['version']??null)===2?cms_mt('file_manager','backup_trial_selection').' '.sprintf(cms_mt('file_manager','backup_external_counts'),$manifest['external_count'],$manifest['missing_media_count']):cms_mt('file_manager','backup_trial_ok');
            }
        } finally {fclose($lock);}
        } else throw new RuntimeException(cms_t('request_rejected'));
    }
    if (isset($_SESSION['backup_notice'])) {$notice=(string)$_SESSION['backup_notice'];unset($_SESSION['backup_notice']);}
} catch(Throwable $e) {http_response_code($e instanceof InvalidArgumentException?422:409);$failed=true;$notice=$e instanceof RuntimeException || $e instanceof InvalidArgumentException?$e->getMessage():cms_mt('file_manager','backup_failed');}
?>
<div class="content"><?php if ($notice): ?><p role="<?=$failed?'alert':'status'?>"><?=htmlspecialchars($notice,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></p><?php endif; ?>
<p><?=cms_h(!$dates?cms_mt('file_manager','backup_empty'):sprintf(cms_mt('file_manager','backup_latest'),date('d.m.Y H:i',filemtime($dir.'/'.$dates[0].'.zip'))))?></p>
<?php $total=0;foreach ($dates as $day) {$size=@filesize($dir.'/'.$day.'.zip');if ($size!==false) $total+=$size;} ?>
<p><?=cms_h(sprintf(cms_mt('file_manager','backup_archive_summary'),count($dates),convert_size($total)))?></p>
<?php if ($preview!==null): ?><h2><?=cms_h(cms_mt('file_manager','backup_restore_plan'))?></h2><dl>
<?php foreach(['absent'=>cms_mt('file_manager','backup_absent'),'identical'=>cms_mt('file_manager','backup_identical'),'conflict'=>cms_mt('file_manager','backup_conflicts'),'incompatible'=>cms_mt('file_manager','backup_incompatible'),'dependencies_missing'=>cms_mt('file_manager','backup_dependency_missing'),'attachment_conflicts'=>cms_mt('file_manager','backup_attachment_conflicts')] as $key=>$label): ?><dt><?=cms_h($label)?></dt><dd><?=cms_h($preview[$key])?></dd><?php endforeach; ?>
</dl><p><?=cms_h(cms_mt('file_manager','backup_diagnostic_only'))?></p>
<?php if(!empty($preview['issues'])): ?><details><summary><?=cms_h(cms_mt('file_manager','backup_issues'))?></summary><pre><?=cms_h(json_encode($preview['issues'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))?></pre></details><?php endif; endif; ?>
<?php require __DIR__.'/recovery-settings.php'; ?>
<h2><?=cms_h(cms_mt('file_manager','backup_emergency'))?></h2>
<p><?=cms_h(cms_mt('file_manager','backup_secret_warning'))?></p>
<form class="settings-fields" method="post" action="core.php?view=backup_files">
<?=sps_admin_csrf_input()?>
<p><label><input type="checkbox" name="enabled" value="1"<?=$policy['enabled']&&!isset($policy['scope'])?' checked':''?>> <?=cms_h(cms_mt('file_manager','backup_daily'))?></label></p>
<fieldset><legend><?=cms_h(cms_mt('file_manager','backup_composition'))?></legend>
<?php foreach(sps_backup_categories() as $key=>$label): ?>
<p><label><input type="checkbox" name="include[]" value="<?=cms_h($key)?>"<?=in_array($key,$policy['include'],true)?' checked':''?>> <?=cms_h($label)?></label></p>
<?php endforeach; ?>
</fieldset>
<label><?=cms_h(cms_mt('file_manager','backup_keep_dates'))?> <input type="number" min="0" step="1" name="keep_dates" required value="<?=cms_h($policy['keep_dates'])?>"></label>
<p class="comment"><?=cms_h(cms_mt('file_manager','backup_retention_help'))?></p>
<p class="comment"><?=cms_h(cms_mt('file_manager','backup_manual_help'))?></p>
<button type="submit" name="action" value="save"><?=cms_h(cms_t('save'))?></button>
<button type="submit" name="action" value="create"><?=cms_h(cms_mt('file_manager','backup_create_now'))?></button>
</form>
<details><summary><?=cms_h(cms_mt('file_manager','backup_schedule'))?></summary><p><?=cms_h(cms_mt('file_manager','backup_schedule_help'))?> <code>php <?=htmlspecialchars(DR.'/system/cli/content-backup.php',ENT_QUOTES,'UTF-8')?> daily</code>. <?=cms_h(cms_mt('file_manager','backup_schedule_retention'))?></p></details>
<?php require __DIR__.'/backup-selection-settings.php'; ?>
<?php if ($dates): ?><h2><?=cms_h(cms_mt('file_manager','backup_saved_copies'))?></h2><table class="tables"><thead><tr><th><?=cms_h(cms_mt('file_manager','backup_date_composition'))?></th><th><?=cms_h(cms_t('component_size'))?></th><th><?=cms_h(cms_t('structure_actions'))?></th></tr></thead><tbody>
<?php foreach ($dates as $day): $bytes=@filesize($dir.'/'.$day.'.zip'); ?><tr><td><?=cms_h(substr($day,0,10))?><br><small><?=preg_match('/-m[a-f0-9]{16}$/D',$day)?cms_h(cms_mt('file_manager','backup_manual')).' · '.cms_h(substr($day,-8)).' · ':''?><?=cms_h(substr($day,10,2)==='-p'?cms_mt('file_manager','backup_selective').' · '.substr($day,12,12):implode('; ',array_intersect_key(sps_backup_categories(),array_flip(sps_backup_id_scope($day)))))?></small>
<?php if (substr($day,10,2)==='-p'&&($summary=sps_backup_archive_summary($dir.'/'.$day.'.zip'))): ?>
<details><summary><?=cms_h(sprintf(cms_mt('file_manager','backup_scope_rows'),count($summary['scope']),$summary['rows']))?></summary>
<ul><?php foreach($summary['scope'] as $item): ?><li><?=cms_h($item)?></li><?php endforeach; ?></ul>
<p><?=cms_h(sprintf(cms_mt('file_manager','backup_external_counts'),$summary['external'],$summary['missing']))?></p>
<p><?=cms_h(cms_mt('file_manager','backup_inventory_help'))?></p></details>
<?php endif; ?></td>
<td><?=cms_h($bytes===false?cms_mt('file_manager','backup_archive_unavailable'):convert_size($bytes))?></td><td><a href="backup-download.php?day=<?=rawurlencode($day)?>"><?=cms_h(cms_mt('file_manager','backup_zip_download'))?></a>
<?=sps_admin_button('core.php?view=backup_files',['action'=>'verify','day'=>$day],cms_mt('file_manager','backup_verify_archive'))?>
<?=sps_admin_button('core.php?view=backup_files',['action'=>'check','day'=>$day],cms_mt('file_manager','backup_trial_restore'))?>
<?php if(substr($day,10,2)==='-p') echo sps_admin_button('core.php?view=backup_files',['action'=>'preview','day'=>$day],cms_mt('file_manager','backup_compare_db')); ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div>
