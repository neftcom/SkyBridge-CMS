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
                $notice='Опись, схема и целостность восстановленного дерева проверены.';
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
                    $notice='Контрольная точка БД восстановлена в отдельном каталоге '.$name.'.';
                } else $notice='Контрольная точка БД проверена.';
                $recovery=null; // Do not display the full checkpoint manifest.
            } elseif ($action==='restore-full') {
                $recovery=cms_recovery_stage_full(sps_backup_id($_POST['base_archive']??null),cms_recovery_name($_POST['restore_name']??null));
                $notice='Подготовлено отдельное дерево данных. Рабочий сайт не изменен.';
            } else {
                if (($_POST['trusted_same_site']??null)!=='1') throw new DomainException('Подтвердите доверенное происхождение обоих архивов из одного сайта.');
                $base=sps_backup_id($_POST['base_archive']??null);$selection=sps_backup_id($_POST['selection_archive']??null);
                $recovery=$action==='merge-plan'?cms_recovery_selection($base,$selection):
                    cms_recovery_selection($base,$selection,cms_recovery_name($_POST['restore_name']??null),(string)($_POST['plan_id']??''));
                $notice=$action==='merge-plan'?'Выполнена пробная проверка слияния в отдельной копии.':'Выборочные данные восстановлены в отдельном дереве сайта.';
            }
        } elseif (in_array($action,['save-selection','create-selection'],true)) {
            if (($_POST['complete']??null)!=='1') throw new InvalidArgumentException('Incomplete backup selection form.');
            $raw=$_POST['scope_json']??'';
            if (!is_string($raw)) throw new InvalidArgumentException('Invalid scope data.');
            $scope=cms_backup_scope($raw!==''?json_decode($raw,true,32,JSON_THROW_ON_ERROR):($_POST['scope']??null));
            if ($action==='save-selection') {
                $enabled=$_POST['enabled']??'0';
                if (!in_array($enabled,['0','1'],true)) throw new InvalidArgumentException('Недопустимый режим.');
                sps_backup_policy_save($enabled==='1',$policy['include'],sps_backup_retention($_POST['keep_dates']??null),$scope);
                $_SESSION['backup_notice']='Выборочная политика сохранена.';
            } else {
                $id=sps_backup_create_selected(true,$scope);
                $manifest=sps_backup_verify_archive($dir.'/'.$id.'.zip');
                $_SESSION['backup_notice']='Выборочная копия проверена. Внешних зависимостей: '.$manifest['external_count'].'. Отсутствующих вложений: '.$manifest['missing_media_count'].'.';
            }
            header('Location: core.php?view=backup_files',true,303);exit;
        }
        elseif (in_array($action,['save','create'],true)) {
            $include=sps_backup_selection($_POST['include'] ?? null);
            if ($action==='save') {
                $enabled=$_POST['enabled'] ?? '0';
                if (!in_array($enabled,['0','1'],true)) throw new InvalidArgumentException('Недопустимый режим копирования.');
                $keep=array_key_exists('keep_dates',$_POST)?sps_backup_retention($_POST['keep_dates']):$policy['keep_dates'];
                sps_backup_policy_save($enabled==='1',$include,$keep);
                $_SESSION['backup_notice']='Настройки резервного копирования сохранены.';
            } else {
                sps_backup_create(true,$include);
                $_SESSION['backup_notice']='Копия выбранных материалов создана и проверена.';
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
                $notice='Сопоставление с текущей базой выполнено. Изменения не внесены.';
            } elseif ($action==='verify') {
                $manifest=sps_backup_verify_archive($dir.'/'.$day.'.zip');
                $notice='Архив проверен. Элементов описи: '.count($manifest['files']).'. Все контрольные суммы совпали.';
                if (($manifest['version']??null)===2) $notice.=' Внешних зависимостей: '.$manifest['external_count'].'. Отсутствующих вложений: '.$manifest['missing_media_count'].'.';
            } else {
                $stage=$dir.'/.verify-'.bin2hex(random_bytes(12));
                $manifest=sps_backup_unpack($dir.'/'.$day.'.zip',$stage);
                sps_backup_remove_tree($stage);$notice=($manifest['version']??null)===2?'Выборочный пакет распакован и проверен в отдельном каталоге. В рабочую БД данные не внесены. Внешних зависимостей: '.$manifest['external_count'].'. Отсутствующих вложений: '.$manifest['missing_media_count'].'.':'Пробное восстановление прошло успешно. Все контрольные суммы совпали.';
            }
        } finally {fclose($lock);}
        } else throw new RuntimeException('Неизвестное действие.');
    }
    if (isset($_SESSION['backup_notice'])) {$notice=(string)$_SESSION['backup_notice'];unset($_SESSION['backup_notice']);}
} catch(Throwable $e) {http_response_code($e instanceof InvalidArgumentException?422:409);$failed=true;$notice=$e instanceof RuntimeException || $e instanceof InvalidArgumentException?$e->getMessage():'Не удалось обработать копию.';}
?>
<div class="content"><?php if ($notice): ?><p role="<?=$failed?'alert':'status'?>"><?=htmlspecialchars($notice,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></p><?php endif; ?>
<p><?=!$dates?'Сохраненных копий пока нет.':'Последняя проверенная копия — '.htmlspecialchars(date('d.m.Y H:i',filemtime($dir.'/'.$dates[0].'.zip')))?></p>
<?php $total=0;foreach ($dates as $day) {$size=@filesize($dir.'/'.$day.'.zip');if ($size!==false) $total+=$size;} ?>
<p>Архивов: <?=count($dates)?> · Общий объем: <?=sps_panel_h(convert_size($total))?>.</p>
<?php if ($preview!==null): ?><h2>План восстановления</h2><dl>
<?php foreach(['absent'=>'Отсутствуют','identical'=>'Совпадают','conflict'=>'Конфликты','incompatible'=>'Несовместимая схема','dependencies_missing'=>'Нет внешней зависимости','attachment_conflicts'=>'Конфликты вложений'] as $key=>$label): ?><dt><?=sps_panel_h($label)?></dt><dd><?=sps_panel_h($preview[$key])?></dd><?php endforeach; ?>
</dl><p>Это диагностика, не автоматический импорт.</p>
<?php if(!empty($preview['issues'])): ?><details><summary>Конфликты и необходимые действия</summary><pre><?=cms_h(json_encode($preview['issues'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))?></pre></details><?php endif; endif; ?>
<?php require __DIR__.'/recovery-settings.php'; ?>
<h2>Аварийное копирование сайта и файлов</h2>
<p>Полный снимок SQLite включает учетные данные, ключи интеграций и другие закрытые сведения. Храните архив только в защищенном месте.</p>
<form class="settings-fields" method="post" action="core.php?view=backup_files">
<?=sps_admin_csrf_input()?>
<p><label><input type="checkbox" name="enabled" value="1"<?=$policy['enabled']&&!isset($policy['scope'])?' checked':''?>> Автоматическое ежедневное копирование</label></p>
<fieldset><legend>Состав резервной копии</legend>
<?php foreach(sps_backup_categories() as $key=>$label): ?>
<p><label><input type="checkbox" name="include[]" value="<?=sps_panel_h($key)?>"<?=in_array($key,$policy['include'],true)?' checked':''?>> <?=sps_panel_h($label)?></label></p>
<?php endforeach; ?>
</fieldset>
<label>Число последних дат для каждого набора файлов (0 — хранить все) <input type="number" min="0" step="1" name="keep_dates" required value="<?=sps_panel_h($policy['keep_dates'])?>"></label>
<p class="comment">Очистка старых архивов выполняется только после создания и проверки новой копии того же набора. Сохранение настроек само по себе ничего не удаляет.</p>
<p class="comment">Сохраненные настройки используются для автоматического запуска. Ручная копия использует отмеченные сейчас категории, не меняя настройки. Частичная копия может содержать ссылки на файлы, не включенные в нее.</p>
<button type="submit" name="action" value="save">Сохранить настройки</button>
<button type="submit" name="action" value="create">Создать копию сейчас</button>
</form>
<details><summary>Когда создаются копии</summary><p>По умолчанию автоматическое копирование выключено. После включения копия создается при первом посещении главной панели за день или по команде планировщика <code>php <?=htmlspecialchars(DR.'/system/cli/content-backup.php',ENT_QUOTES,'UTF-8')?> daily</code>. Число хранимых дат задается выше отдельно для каждого состава копии. Полная копия не удаляется при создании частичной. Каждая ручная копия имеет отдельный идентификатор и не удаляется ежедневной ротацией. Полная копия может содержать пароли в виде хешей, ключи интеграций и обращения. Выборочная копия по модулям тоже может содержать секретные настройки. Не передавайте архив третьим лицам.</p></details>
<?php require __DIR__.'/backup-selection-settings.php'; ?>
<?php if ($dates): ?><h2>Сохраненные копии</h2><table class="tables"><thead><tr><th>Дата и состав</th><th>Размер</th><th>Действия</th></tr></thead><tbody>
<?php foreach ($dates as $day): $bytes=@filesize($dir.'/'.$day.'.zip'); ?><tr><td><?=sps_panel_h(substr($day,0,10))?><br><small><?=preg_match('/-m[a-f0-9]{16}$/D',$day)?'Ручная · '.sps_panel_h(substr($day,-8)).' · ':''?><?=sps_panel_h(substr($day,10,2)==='-p'?'Выборочная копия · '.substr($day,12,12):implode('; ',array_intersect_key(sps_backup_categories(),array_flip(sps_backup_id_scope($day)))))?></small>
<?php if (substr($day,10,2)==='-p'&&($summary=sps_backup_archive_summary($dir.'/'.$day.'.zip'))): ?>
<details><summary>Состав: <?=count($summary['scope'])?> групп · <?=sps_panel_h($summary['rows'])?> строк</summary>
<ul><?php foreach($summary['scope'] as $item): ?><li><?=sps_panel_h($item)?></li><?php endforeach; ?></ul>
<p>Внешних зависимостей: <?=sps_panel_h($summary['external'])?>. Отсутствующих вложений: <?=sps_panel_h($summary['missing'])?>.</p>
<p>Сведения из описи; целостность проверяется отдельным действием.</p></details>
<?php endif; ?></td>
<td><?=$bytes===false?'Недоступен':sps_panel_h(convert_size($bytes))?></td><td><a href="backup-download.php?day=<?=rawurlencode($day)?>">Скачать ZIP</a>
<?=sps_admin_button('core.php?view=backup_files',['action'=>'verify','day'=>$day],'Проверить архив')?>
<?=sps_admin_button('core.php?view=backup_files',['action'=>'check','day'=>$day],'Пробное восстановление')?>
<?php if(substr($day,10,2)==='-p') echo sps_admin_button('core.php?view=backup_files',['action'=>'preview','day'=>$day],'Сравнить с текущей БД'); ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div>
