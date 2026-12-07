<?php
if (($status??'')!=='admin'||!defined('DR')) {http_response_code(403);exit;}
require_once DR.'/system/core/admin.php';
require_once DR.'/system/core/backup-recovery.php';
require_once DR.'/system/core/diagnostics/monitor.php';
$notice='';$error=false;$points=[];$snapshots=[];$updatePlan=null;$report=null;$cfg=null;
$secure=sps_admin_transport_allowed(HTTPS,$_SERVER);
try {
    if (isset($_GET['download'])&&($_SERVER['REQUEST_METHOD']??'')==='GET') {
        if (!$secure) throw new DomainException(cms_t('https_required'));
        cms_admin_snapshot_download($_GET['download']);
    }
    if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
        sps_admin_post();
        if (!$secure) throw new DomainException(cms_t('https_required'));
        $action=$_POST['action']??'';
        if (isset($contentBackupGate)&&is_resource($contentBackupGate)) {fclose($contentBackupGate);$contentBackupGate=null;}
        if ($action==='snapshot') {cms_db_snapshot();$notice=cms_t('saved');}
        elseif ($action==='check'||$action==='full') $report=cms_db_maintenance_read($action==='full',$action==='full');
        elseif ($action==='save-optimize') {cms_diag_save_scope($_POST,'database');$notice=cms_t('saved');}
        elseif ($action==='update-plan') {
            $db=cms_db_open_existing();$db->exec('PRAGMA query_only=ON');$updatePlan=cms_db_update_plan($db);$db=null;
        } elseif (in_array($action,['checkpoint-verify','checkpoint-stage','checkpoint-download'],true)) {
            $id=cms_db_checkpoint_id($_POST['checkpoint']??null);cms_db_checkpoint_verify($id);
            if ($action==='checkpoint-download') {
                $path=cms_db_checkpoint_directory($id).'/site.sqlite3';
                while(ob_get_level()) if (!ob_end_clean()) throw new RuntimeException('Cannot start protected download.');
                require_once DR.'/system/storage/file-transport.php';
                // The authorized POST requests a download body, not a HEAD.
                if (!cms_file_http_serve_regular($path,['Content-Type'=>'application/vnd.sqlite3',
                    'Content-Disposition'=>cms_file_http_disposition('attachment',$id.'.sqlite3'),
                    'Cache-Control'=>'no-store','X-Content-Type-Options'=>'nosniff'],'GET')) http_response_code(404);
                exit;
            }
            if ($action==='checkpoint-stage') {
                $name=cms_recovery_name($_POST['restore_name']??null);
                cms_db_checkpoint_stage($id,$name);
                $notice=sprintf(cms_mt('file_manager','backup_checkpoint_restored'),$name);
            } else $notice=cms_mt('file_manager','backup_checkpoint_verified');
        } else throw new InvalidArgumentException(cms_t('request_rejected'));
    }
} catch(Throwable $e) {$error=true;$notice=cms_t('db_save_failed');http_response_code($e instanceof InvalidArgumentException?422:409);error_log('CMS database admin: '.get_class($e));}
try {$snapshots=cms_admin_snapshots();$points=cms_db_checkpoint_list();$cfg=cms_diag_settings();}
catch(Throwable $e) {$error=true;$notice=cms_t('db_save_failed');}
?>
<section class="content">
<?php if($notice!==''): ?><p role="<?=$error?'alert':'status'?>"><?=cms_h($notice)?></p><?php endif; ?>
<p>SQLite <?=cms_h(cms_sqlite_version()??'—')?> · <?=cms_h(cms_t('schema_target'))?> <?=CMS_DB_SCHEMA?></p>
<form method="post" action="core.php?view=backups" class="structure-actions"><?=sps_admin_csrf_input()?>
<button name="action" value="check" <?=$secure?'':'disabled'?>><?=cms_h(cms_t('settings_check'))?></button>
<button name="action" value="full" <?=$secure?'':'disabled'?>><?=cms_h(cms_t('db_check_full'))?></button>
<button name="action" value="snapshot" <?=$secure?'':'disabled'?>><?=cms_h(cms_t('snapshot'))?></button></form>
<?php if($report!==null): ?><div class="structure-table"><table class="tables"><tbody>
<?php foreach(['version'=>'schema_installed','integrity'=>'settings_check','foreign_keys'=>'db_check_relations','schema'=>'schema_status','bytes'=>'db_size_bytes','reusable_bytes'=>'db_reusable_bytes','journal'=>'admin_db_journal'] as $key=>$label): $value=$report[$key]??null; ?>
<tr><th scope="row"><?=cms_h(cms_t($label))?></th><td><?=cms_h($value===null?'—':(is_bool($value)?cms_t($value?'yes':'no'):(string)$value))?></td></tr><?php endforeach; ?>
</tbody></table></div><?php if(($m=cms_diag_db_module_counts($report['modules']??null))!==null): ?><p><?=cms_h(sprintf(cms_mt('diagnostics','db_module_counts'),...array_values($m)))?></p><?php endif; ?><?php endif; ?>
<div class="admin-disclosure-group" data-admin-disclosures aria-label="<?=cms_h(cms_t('admin_database'))?>">
<details <?=isset($_POST['action'])&&in_array($_POST['action'],['snapshot','check','full'],true)?'open':''?>><summary><?=cms_h(cms_t('snapshot'))?></summary>
<?php if(!$snapshots): ?><p><?=cms_h(cms_t('empty'))?></p><?php else: ?><div class="structure-table"><table class="tables"><tbody>
<?php foreach($snapshots as $s): ?><tr><td><?=cms_h($s['name'])?></td><td><?=$s['bytes']?> B</td><td><?php if($secure): ?><a href="core.php?view=backups&amp;download=<?=rawurlencode($s['name'])?>"<?=cms_admin_icon_control('download',cms_t('admin_download'))?>><?=cms_admin_icon('download')?></a><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</details>
<?php if($secure) require __DIR__.'/database-recovery.php'; ?>
<?php if($cfg!==null): ?><details><summary><?=cms_h(cms_t('admin_db_optimization'))?></summary>
<form method="post" action="core.php?view=backups" class="settings-fields"><?=sps_admin_csrf_input()?>
<input type="hidden" name="revision" value="<?=cms_h($cfg['revision'])?>">
<label><?=cms_h(cms_t('db_optimize_load'))?><input type="number" min="0" step="any" name="db_optimize_load" required value="<?=cms_h($cfg['db_optimize_load'])?>"></label>
<label><?=cms_h(cms_t('db_optimize_interval'))?><input type="number" min="1" name="db_optimize_interval" required value="<?=cms_h($cfg['db_optimize_interval'])?>"></label>
<label><?=cms_h(cms_mt('diagnostics','db_full_interval'))?><input type="number" min="0" name="db_full_interval" required value="<?=cms_h($cfg['db_full_interval'])?>"></label>
<p><?=cms_h(cms_t('db_optimize_help'))?></p>
<button name="action" value="save-optimize" <?=$secure?'':'disabled'?>><?=cms_h(cms_t('save'))?></button></form></details><?php endif; ?>
</div></section>
