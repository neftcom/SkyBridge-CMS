<?php
if (($status??'')!=='admin') {http_response_code(403);exit;}
$fullIds=array_values(array_filter($dates,static fn($id)=>sps_backup_id_scope($id)===array_keys(sps_backup_categories())));
$selectionIds=array_values(array_filter($dates,static fn($id)=>substr($id,10,2)==='-p'));
$url='core.php?view=backup_files';
$recoveryOptions=static function(array $ids,?string $selected=null): void {
    foreach($ids as $id) { ?><option value="<?=cms_h($id)?>" <?=$selected===$id?'selected':''?>><?=cms_h($id)?></option><?php }
};
?>
<details open><summary>Обновление и восстановление</summary>
<p>Проверка схемы, отдельные контрольные точки и восстановление в новый закрытый каталог. Рабочий сайт не заменяется автоматически.</p>
<form method="post" action="<?=$url?>"><?=sps_admin_csrf_input()?><button name="action" value="update-plan">Проверить обновления БД</button></form>
<?php if($updatePlan!==null): ?><p>Схема: <?=cms_h($updatePlan['from'])?> → <?=cms_h($updatePlan['target'])?> · <?=$updatePlan['changed']?'Требуется обслуживание':'Актуальна'?></p>
<details><summary>План и версии модулей</summary><pre><?=cms_h(json_encode($updatePlan,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))?></pre></details>
<?php if($updatePlan['changed']): ?><p>Сохраните полный архив, остановите HTTP и задачи записи. После проверки плана выполните на сервере:</p><pre>php system/cli/database-update.php apply <?=cms_h($updatePlan['id'])?> --offline</pre><?php endif; endif; ?>
<h3>Контрольные точки обновления БД</h3>
<?php if(!$points): ?><p>Контрольных точек пока нет.</p><?php else: ?>
<div class="structure-table"><table class="tables"><thead><tr><th>Точка</th><th>Размер</th><th>Состав</th><th>Действия</th></tr></thead><tbody>
<?php foreach($points as $point): ?><tr><td><?=cms_h($point['id'])?></td><td><?=cms_h($point['bytes'])?> B</td><td><?=$point['complete']?'Файлы присутствуют':'Неполная точка'?></td><td>
<form method="post" action="<?=$url?>" class="structure-actions"><?=sps_admin_csrf_input()?><input type="hidden" name="checkpoint" value="<?=cms_h($point['id'])?>">
<button name="action" value="checkpoint-verify"<?=cms_admin_icon_control('check','Проверить контрольную точку')?>><?=cms_admin_icon('check')?></button>
<button name="action" value="checkpoint-download"<?=cms_admin_icon_control('files','Скачать проверенную БД')?>><?=cms_admin_icon('files')?></button></form>
<details><summary>Восстановить БД отдельно</summary><form method="post" action="<?=$url?>"><?=sps_admin_csrf_input()?><input type="hidden" name="checkpoint" value="<?=cms_h($point['id'])?>"><label>Новый каталог <input name="restore_name" required pattern="[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}"></label>
<button name="action" value="checkpoint-stage"<?=cms_admin_icon_control('check','Подготовить копию БД')?>><?=cms_admin_icon('check')?></button></form></details>
</td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<h3>Проверка восстановленного дерева</h3>
<form method="post" action="<?=$url?>" class="settings-fields"><?=sps_admin_csrf_input()?>
<label>Имя подготовленного каталога <input name="restore_name" required pattern="[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}"></label>
<button name="action" value="stage-verify">Проверить опись и БД</button></form>
<h3>Восстановление полного архива</h3>
<?php if($fullIds): ?><form method="post" action="<?=$url?>" class="settings-fields"><?=sps_admin_csrf_input()?>
<label>Полный архив <select name="base_archive" required><?php $recoveryOptions($fullIds);?></select></label>
<label>Новый каталог <input name="restore_name" required pattern="[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}"></label>
<button name="action" value="restore-full">Подготовить дерево данных</button></form><?php else: ?><p>Нет полного архива.</p><?php endif; ?>
<h3>Выборочное восстановление</h3>
<?php if($fullIds&&$selectionIds): ?><form method="post" action="<?=$url?>" class="settings-fields"><?=sps_admin_csrf_input()?>
<label>Базовый полный архив <select name="base_archive" required><?php $recoveryOptions($fullIds,$recovery['base']??null);?></select></label>
<label>Выборочный архив <select name="selection_archive" required><?php $recoveryOptions($selectionIds,$recovery['selection']??null);?></select></label>
<label><input type="checkbox" name="trusted_same_site" value="1" required> Оба архива доверенные и принадлежат одному сайту; идентичность учетных записей проверена.</label>
<button name="action" value="merge-plan">Проверить план слияния</button></form><?php else: ?><p>Для слияния нужны полный и выборочный архивы.</p><?php endif; ?>
<?php if($recovery!==null): ?><details open><summary>Результат и конфликты</summary><pre><?=cms_h(json_encode($recovery,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))?></pre></details>
<?php if(!isset($recovery['status'])&&($recovery['report']['ready_for_merge_review']??false)): ?>
<form method="post" action="<?=$url?>" class="settings-fields"><?=sps_admin_csrf_input()?>
<?php foreach(['base_archive'=>$recovery['base'],'selection_archive'=>$recovery['selection'],'plan_id'=>$recovery['id']] as $key=>$value): ?><input type="hidden" name="<?=cms_h($key)?>" value="<?=cms_h($value)?>"><?php endforeach;?>
<label>Новый каталог <input name="restore_name" required pattern="[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}"></label>
<label><input type="checkbox" name="trusted_same_site" value="1" required> Подтверждаю проверенный план и происхождение архивов.</label><button name="action" value="merge-stage">Создать восстановленное дерево</button></form>
<?php endif; endif; ?>
</details>
