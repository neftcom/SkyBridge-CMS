<?php
if (($status ?? '')!=='admin') {http_response_code(403);exit;}
if ($storageView==='overview') {
    $folders=['config','pages','navigation','modules','media','users','history','logs','private','backups','temp','cache'];
    $free=@disk_free_space(sps_data_root());$total=@disk_total_space(sps_data_root());
    ?>
    <div class="content">
    <h2>Состояние хранилища</h2><p>Единый каталог данных: <strong>data/</strong>. Публичные ссылки на вложения: /files/…</p>
    <?php if ($free!==false && $total!==false): ?><p>Свободное место на разделе: <strong><?=sps_panel_h(convert_size($free))?></strong> из <?=sps_panel_h(convert_size($total))?>. Это объем всего дискового раздела, не квота аккаунта хостинга.</p><?php endif; ?>
    <table class="tables"><thead><tr><th>Область</th><th>Состояние</th></tr></thead><tbody>
    <?php foreach ($folders as $folder): $path=sps_data_path($folder); ?>
    <tr><td>data/<?=sps_panel_h($folder)?>/</td><td><?=is_dir($path)?(is_writable($path)?'Доступна для записи':'Только чтение'):'Создается по необходимости'?></td></tr>
    <?php endforeach; ?></tbody></table>
    <div class="page-editor-toolbar"><a href="files.php">Файлы сайта</a><a href="files.php?act=audit">Связи и дубли</a><a href="files.php?act=trash">Корзина</a></div>
    <p>Настройки загрузки, служебных файлов и резервного копирования находятся в соседних вкладках.</p>
    </div>
    <?php return;
}
require_once DR.'/system/media-resume.php';
$notice='';$policyPath=sps_module_data('file_manager').'/config.json';
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        sps_admin_post();
        $mb=filter_var($_POST['max_file_mib'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4096]]);
        if ($mb===false) throw new InvalidArgumentException('Укажите предел от 1 до 4096 МиБ.');
        require_once DR.'/system/content-backup.php';
        $gate=sps_backup_lock(false);$lock=null;
        try {
            $lock=sps_storage_lock(sps_module_data('file_manager').'/write.lock',true);
            $state=sps_storage_json_read($policyPath);
            $revision=hash('sha256',json_encode($state,JSON_THROW_ON_ERROR));
            if (!is_string($_POST['revision'] ?? null) || !hash_equals($revision,$_POST['revision'])) {
                http_response_code(409);throw new DomainException('Настройки изменились. Проверьте новые значения.');
            }
            $state['max_file_bytes']=$mb*1048576;
            $state['uploads_enabled']=isset($_POST['uploads_enabled']);
            sps_storage_json_write($policyPath,$state);
        } finally {if (is_resource($lock)) fclose($lock);fclose($gate);}
        header('Location: setting.php?act=storage&view=upload&saved=1',true,303);exit;
    }
} catch(Throwable $e) {$notice=$e instanceof RuntimeException || $e instanceof InvalidArgumentException?$e->getMessage():'Не удалось сохранить настройки.';}
if (isset($_GET['saved'])) $notice='Настройки сохранены.';
$state=sps_storage_json_read($policyPath);
$policy=cms_file_policy();$limit=sps_media_total_limit();[$single,$batch]=sps_media_limits();
?>
<div class="content">
<?php if ($notice!==''): ?><p role="status"><?=sps_panel_h($notice)?></p><?php endif; ?>
<form method="post" action="setting.php?act=storage&amp;view=upload">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="revision" value="<?=sps_panel_h(hash('sha256',json_encode($state,JSON_THROW_ON_ERROR)))?>">
<label><input type="checkbox" name="uploads_enabled" value="1" <?=$policy['uploads_enabled']?'checked':''?>> Разрешить загрузку файлов администраторам</label>
<p>Настройка действует на все модули, включая редакторы, галереи и дозагрузку. Пользовательская загрузка не предоставляется без отдельного разрешения ядра.</p>
<label>Максимальный размер файла с дозагрузкой, МиБ <input type="number" name="max_file_mib" min="1" max="4096" required value="<?=ceil($limit/1048576)?>"></label>
<p>Обычная загрузка: <?=sps_panel_h(convert_size($single))?>. Размер запроса: <?=sps_panel_h(convert_size($batch))?>. Фрагмент дозагрузки: <?=sps_panel_h(convert_size(sps_resume_block_size()))?>.</p>
<button type="submit">Сохранить</button>
</form></div>
