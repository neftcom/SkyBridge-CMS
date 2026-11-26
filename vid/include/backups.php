<?php
if (($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/content-backup.php';
$notice='';$dates=[];$failed=false;$policy=['enabled'=>false,'include'=>array_keys(sps_backup_categories())];
try {
    $dir=sps_private_area('backups');
    $dates=sps_backup_list($dir);
    // A damaged policy must not enable automatic jobs or prevent the
    // administrator from replacing it with an explicitly saved valid one.
    try {$policy=sps_backup_policy();}
    catch (Throwable $error) {
        if ($_SERVER['REQUEST_METHOD']!=='POST' || ($_POST['action'] ?? '')!=='save') throw $error;
    }
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        sps_admin_post();
        $action=$_POST['action'] ?? '';
        if (in_array($action,['save','create'],true)) {
            $include=sps_backup_selection($_POST['include'] ?? null);
            if ($action==='save') {
                $enabled=$_POST['enabled'] ?? '0';
                if (!in_array($enabled,['0','1'],true)) throw new InvalidArgumentException('Недопустимый режим копирования.');
                sps_backup_policy_save($enabled==='1',$include);
                $_SESSION['backup_notice']='Настройки резервного копирования сохранены.';
            } else {
                sps_backup_create(true,$include);
                $_SESSION['backup_notice']='Копия выбранных материалов создана и проверена.';
            }
            $retry=sps_data_path('logs/backup-retry.dat');
            if (is_file($retry) && ($action==='save' || $include===$policy['include'])) unlink($retry);
            header('Location: setting.php?act=backups',true,303);exit;
        }
        if ($action!=='check') throw new RuntimeException('Неизвестное действие.');
        $day=sps_backup_id($_POST['day'] ?? '');
        $stage=$dir.'/.verify-'.bin2hex(random_bytes(12));
        sps_backup_unpack($dir.'/'.$day.'.zip',$stage);
        sps_backup_remove_tree($stage);$notice='Пробное восстановление прошло успешно. Все контрольные суммы совпали.';
    }
    if (isset($_SESSION['backup_notice'])) {$notice=(string)$_SESSION['backup_notice'];unset($_SESSION['backup_notice']);}
} catch(Throwable $e) {http_response_code($e instanceof InvalidArgumentException?422:409);$failed=true;$notice=$e instanceof RuntimeException || $e instanceof InvalidArgumentException?$e->getMessage():'Не удалось обработать копию.';}
?>
<div class="header"><h2>Резервные копии</h2></div>
<div class="content"><?php if ($notice): ?><p role="<?=$failed?'alert':'status'?>"><?=htmlspecialchars($notice,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></p><?php endif; ?>
<p><?=!$dates?'Сохраненных копий пока нет.':'Последняя проверенная копия — '.htmlspecialchars(date('d.m.Y H:i',filemtime($dir.'/'.$dates[0].'.zip')))?></p>
<form method="post" action="setting.php?act=backups">
<?=sps_admin_csrf_input()?>
<p><label><input type="checkbox" name="enabled" value="1"<?=$policy['enabled']?' checked':''?>> Автоматическое ежедневное копирование</label></p>
<fieldset><legend>Состав резервной копии</legend>
<?php foreach(sps_backup_categories() as $key=>$label): ?>
<p><label><input type="checkbox" name="include[]" value="<?=sps_panel_h($key)?>"<?=in_array($key,$policy['include'],true)?' checked':''?>> <?=sps_panel_h($label)?></label></p>
<?php endforeach; ?>
</fieldset>
<p class="comment">Сохраненные настройки используются для автоматического запуска. Ручная копия использует отмеченные сейчас категории, не меняя настройки. Частичная копия может содержать ссылки на файлы, не включенные в нее.</p>
<button type="submit" name="action" value="save">Сохранить настройки</button>
<button type="submit" name="action" value="create">Создать копию сейчас</button>
</form>
<details><summary>Когда создаются копии</summary><p>По умолчанию автоматическое копирование выключено. После включения копия создается при первом посещении главной панели за день или по команде планировщика <code>php <?=htmlspecialchars(DR.'/system/cli/content-backup.php',ENT_QUOTES,'UTF-8')?> daily</code>. Хранятся семь последних дат; разные наборы за одну дату хранятся отдельно. Пароли, ключи интеграций и обращения не входят в копию.</p></details>
<?php if ($dates): ?><ul><?php foreach ($dates as $day): ?><li><?=sps_panel_h(substr($day,0,10))?> · <?=sps_panel_h(implode('; ',array_intersect_key(sps_backup_categories(),array_flip(sps_backup_id_scope($day)))))?> · <a href="backup-download.php?day=<?=rawurlencode($day)?>">Скачать ZIP</a>
<?=sps_admin_button('setting.php?act=backups',['action'=>'check','day'=>$day],'Проверить восстановление')?></li><?php endforeach;?></ul><?php endif;?></div>
