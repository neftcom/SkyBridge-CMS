<?php
if (($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/content-backup.php';
$notice='';$dates=[];
try {
    $dir=sps_private_area('backups');
    $dates=sps_backup_list($dir);
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        sps_admin_post();
        $action=$_POST['action'] ?? '';
        if ($action==='create') {sps_backup_create(true);if (is_file(sps_data_root().'/logs/backup-retry.dat')) unlink(sps_data_root().'/logs/backup-retry.dat');header('Location: setting.php?act=backups&created=1',true,303);exit;}
        if ($action!=='check') throw new RuntimeException('Неизвестное действие.');
        $day=sps_backup_day($_POST['day'] ?? '');
        $stage=$dir.'/.verify-'.bin2hex(random_bytes(12));
        sps_backup_unpack($dir.'/'.$day.'.zip',$stage);
        sps_backup_remove_tree($stage);$notice='Пробное восстановление прошло успешно. Все контрольные суммы совпали.';
    }
    if (isset($_GET['created'])) $notice='Копия создана и проверена.';
} catch(Throwable $e) {$notice=$e instanceof RuntimeException?$e->getMessage():'Не удалось проверить копию.';}
?>
<div class="header"><h1>Резервные копии</h1></div><div class="menu_page"><a href="setting.php" class="link">Настройки</a></div>
<div class="content"><?php if ($notice): ?><p role="status"><?=htmlspecialchars($notice,ENT_QUOTES,'UTF-8')?></p><?php endif; ?>
<p><?=!$dates?'Сохраненных копий пока нет.':'Последняя проверенная копия — '.htmlspecialchars(date('d.m.Y H:i',filemtime($dir.'/'.$dates[0].'.zip')))?></p>
<p>Страницы, публикации, история правок, меню, служебные тексты и загруженные файлы. Хранятся семь последних дней с копиями.</p>
<details><summary>Когда создаются копии</summary><p>При первом посещении главной панели администратором за день. Для работы в дни без входов добавьте в планировщик хостинга ежедневную команду <code>php <?=htmlspecialchars(DR.'/system/cli/content-backup.php',ENT_QUOTES,'UTF-8')?> daily</code>.</p></details>
<?=sps_admin_button('setting.php?act=backups',['action'=>'create'],'Создать копию сейчас')?>
<?php if ($dates): ?><ul><?php foreach ($dates as $day): ?><li><?=htmlspecialchars($day)?> · <a href="backup-download.php?day=<?=rawurlencode($day)?>">Скачать ZIP</a>
<?=sps_admin_button('setting.php?act=backups',['action'=>'check','day'=>$day],'Проверить восстановление')?></li><?php endforeach;?></ul><?php endif;?></div>
