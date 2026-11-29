<?php
if (($status ?? '')!=='admin') {http_response_code(403);exit;}
if ($storageView==='overview') {
    $folders=['config','pages','navigation','modules','media','users','history','logs','private','backups','temp','cache'];
    $free=@disk_free_space(sps_data_root());$total=@disk_total_space(sps_data_root());
    ?>
    <div class="content">
    <h2><?=cms_h(cms_t('storage_status'))?></h2><p><?=cms_h(cms_t('storage_root_help'))?></p>
    <?php if ($free!==false && $total!==false): ?><p><?=cms_h(sprintf(cms_t('storage_disk_space'),convert_size($free),convert_size($total)))?></p><?php endif; ?>
    <table class="tables"><thead><tr><th><?=cms_h(cms_t('storage_area'))?></th><th><?=cms_h(cms_t('status'))?></th></tr></thead><tbody>
    <?php foreach ($folders as $folder): $path=sps_data_path($folder); ?>
    <tr><td>data/<?=cms_h($folder)?>/</td><td><?=cms_h(is_dir($path)?(is_writable($path)?cms_t('storage_writable'):cms_t('storage_readonly')):cms_t('storage_on_demand'))?></td></tr>
    <?php endforeach; ?></tbody></table>
    <div class="page-editor-toolbar"><a href="files.php"><?=cms_h(cms_t('site_files'))?></a><a href="files.php?act=audit"><?=cms_h(cms_t('media_audit'))?></a><a href="files.php?act=trash"><?=cms_h(cms_t('trash'))?></a></div>
    <p><?=cms_h(cms_t('storage_other_tabs'))?></p>
    </div>
    <?php return;
}
require_once DR.'/system/media-resume.php';
$notice='';$policyPath=sps_data_path('config/file-policy.json');
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        sps_admin_post();
        $mb=filter_var($_POST['max_file_mib'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4096]]);
        if ($mb===false) throw new InvalidArgumentException(cms_t('storage_limit_range'));
        require_once DR.'/system/content-backup.php';
        $gate=sps_backup_lock(false);$lock=null;
        try {
            $lock=sps_storage_lock(sps_private_area('core').'/file-policy.lock',true);
            $state=sps_storage_json_read($policyPath);
            $revision=hash('sha256',json_encode($state,JSON_THROW_ON_ERROR));
            if (!is_string($_POST['revision'] ?? null) || !hash_equals($revision,$_POST['revision'])) {
                http_response_code(409);throw new DomainException(cms_t('settings_conflict'));
            }
            $state['max_file_bytes']=$mb*1048576;
            $state['uploads_enabled']=isset($_POST['uploads_enabled']);
            sps_storage_json_write($policyPath,$state);
        } finally {if (is_resource($lock)) fclose($lock);fclose($gate);}
        header('Location: core.php?view=file_upload&saved=1',true,303);exit;
    }
} catch(Throwable $e) {$notice=$e instanceof RuntimeException || $e instanceof InvalidArgumentException?$e->getMessage():cms_t('settings_save_failed');}
if (isset($_GET['saved'])) $notice=cms_t('settings_saved_notice');
$state=sps_storage_json_read($policyPath);
$policy=cms_file_policy();$limit=sps_media_total_limit();[$single,$batch]=sps_media_limits();
?>
<div class="content">
<?php if ($notice!==''): ?><p role="status"><?=cms_h($notice)?></p><?php endif; ?>
<form method="post" action="core.php?view=file_upload">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="revision" value="<?=cms_h(hash('sha256',json_encode($state,JSON_THROW_ON_ERROR)))?>">
<label><input type="checkbox" name="uploads_enabled" value="1" <?=$policy['uploads_enabled']?'checked':''?>> <?=cms_h(cms_t('storage_allow_upload'))?></label>
<p><?=cms_h(cms_t('storage_upload_help'))?></p>
<label><?=cms_h(cms_t('storage_max_file'))?> <input type="number" name="max_file_mib" min="1" max="4096" required value="<?=ceil($limit/1048576)?>"></label>
<p><?=cms_h(sprintf(cms_t('storage_upload_limits'),convert_size($single),convert_size($batch),convert_size(sps_resume_block_size())))?></p>
<button type="submit"><?=cms_h(cms_t('save'))?></button>
</form></div>
