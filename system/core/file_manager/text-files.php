<?php
if (($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/site-text.php';
$routes=sps_site_text_files();
$route=$_GET['file'] ?? '/robots.txt';
if (!is_string($route) || !isset($routes[$route])) {http_response_code(404);exit;}
$url='core.php?view=text_files&file='.rawurlencode($route);
$notice=isset($_GET['saved'])?cms_mt('file_manager','file_saved'):'';
$value=sps_site_text_read(DR,$route);
$revision=sps_site_text_revision($value);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    sps_admin_post();
    try {
        if (!is_string($_POST['body'] ?? null)) throw new InvalidArgumentException(cms_t('storage_no_text'));
        require_once DR.'/system/content-backup.php';
        $gate=sps_backup_lock(false);
        sps_site_text_save(DR,$route,$_POST['body'],$_POST['revision'] ?? null);
        header('Location: '.$url.'&saved=1',true,303);exit;
    } catch (Throwable $e) {
        http_response_code($e instanceof DomainException?409:($e instanceof InvalidArgumentException?422:500));
        $notice=$e->getMessage();$value=is_string($_POST['body'] ?? null)?$_POST['body']:'';
        $revision=is_string($_POST['revision'] ?? null)?$_POST['revision']:'';
    }
}
?>
<div class="content">
<form method="get" action="core.php" class="storage-file-select">
<input type="hidden" name="view" value="text_files">
<label><?=cms_h(cms_t('storage_service_file'))?><select name="file">
<?php foreach ($routes as $path=>$name): ?>
<option value="<?=cms_h($path)?>" <?=$route===$path?'selected':''?>><?=cms_h($name)?></option>
<?php endforeach;?>
</select></label><button type="submit"><?=cms_h(cms_t('component_value_open'))?></button>
</form>
<?php if ($notice): ?><p role="status"><?=cms_h($notice)?></p><?php endif;?>
<form method="post" action="<?=cms_h($url)?>"><?=sps_admin_csrf_input()?>
<input type="hidden" name="revision" value="<?=cms_h($revision)?>">
<label><?=cms_h($route)?><textarea name="body" rows="13" spellcheck="false" style="width:100%;font-family:monospace"><?=cms_h($value ?? '')?></textarea></label>
<button type="submit"><?=cms_h(cms_t('save'))?></button> <?php if (sps_site_text_read(DR,$route)!==null): ?><a href="<?=cms_h($route)?>" target="_blank" rel="noopener"><?=cms_h(cms_t('storage_open_site'))?></a><?php endif;?>
</form></div>
