<?php
if (($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/site-text.php';
$routes=sps_site_text_files();
$route=$_GET['file'] ?? '/robots.txt';
if (!is_string($route) || !isset($routes[$route])) {http_response_code(404);exit;}
$url='setting.php?act=text-files&file='.rawurlencode($route);
$notice=isset($_GET['saved'])?'Файл сохранен.':'';
$value=sps_site_text_read(DR,$route);
$revision=sps_site_text_revision($value);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    sps_admin_post();
    try {
        if (!is_string($_POST['body'] ?? null)) throw new InvalidArgumentException('Нет текста файла.');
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
<form method="get" action="setting.php" class="storage-file-select">
<input type="hidden" name="act" value="text-files">
<label>Служебный файл<select name="file">
<?php foreach ($routes as $path=>$name): ?>
<option value="<?=sps_panel_h($path)?>" <?=$route===$path?'selected':''?>><?=sps_panel_h($name)?></option>
<?php endforeach;?>
</select></label><button type="submit">Открыть</button>
</form>
<?php if ($notice): ?><p role="status"><?=sps_panel_h($notice)?></p><?php endif;?>
<form method="post" action="<?=sps_panel_h($url)?>"><?=sps_admin_csrf_input()?>
<input type="hidden" name="revision" value="<?=sps_panel_h($revision)?>">
<label><?=sps_panel_h($route)?><textarea name="body" rows="13" spellcheck="false" style="width:100%;font-family:monospace"><?=sps_panel_h($value ?? '')?></textarea></label>
<button type="submit">Сохранить</button> <?php if (sps_site_text_read(DR,$route)!==null): ?><a href="<?=sps_panel_h($route)?>" target="_blank" rel="noopener">Открыть на сайте</a><?php endif;?>
</form></div>
