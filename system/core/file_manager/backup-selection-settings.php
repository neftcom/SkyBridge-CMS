<?php
if (($status??'')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/core/backup-selection.php';
$selected=$policy['scope']??[];
$labels=['all'=>'Всё','definition'=>'Определения полей и права','records'=>'Записи и переводы','comments'=>'Записи и обсуждения','history'=>'Записи и история','media'=>'Записи и вложения','placements'=>'Размещения и страницы','access'=>'Назначения прав','receipts'=>'Записи и квитанции'];
try {$catalog=cms_db_exists()?cms_backup_catalog(cms_db()):null;}
catch(Throwable $error) {$catalog=null;error_log('CMS: backup inventory unavailable');}
$shown=[];
$pick=static function(string $key,string $label) use($selected,&$shown): void {
    $shown[$key]=true;
    ?><label style="display:inline-block;margin:.25rem .7rem .25rem 0"><input type="checkbox" name="scope[]" value="<?=sps_panel_h($key)?>"<?=in_array($key,$selected,true)?' checked':''?>> <?=sps_panel_h($label)?></label><?php
};
?>
<h2>Выборочное копирование структур и модулей</h2>
<p>Выбирайте структуры, группы или отдельные виды данных. В копию входят выбранные записи всех состояний и необходимые определения; внешние ссылки сохраняются без копирования чужих записей. Это логический пакет, а не полный снимок сайта.</p>
<?php if ($catalog===null): ?><p role="status">Каталог резервирования недоступен. Сначала инициализируйте хранилище и проверьте его состояние.</p><?php else: ?>
<form class="settings-fields" method="post" action="core.php?view=backup_files" data-backup-selection>
<?=sps_admin_csrf_input()?>
<p><label><input type="checkbox" name="enabled" value="1"<?=$policy['enabled']&&isset($policy['scope'])?' checked':''?>> Ежедневно создавать выбранный логический пакет</label></p>
<p>Действующий режим: <?=isset($policy['scope'])?'выборочный':'аварийный'?>.</p>
<label>Число последних дат для одинакового выбора (0 — все) <input name="keep_dates" type="number" min="0" step="1" required value="<?=sps_panel_h($policy['keep_dates'])?>"></label>
<fieldset><legend>Структуры конструктора</legend>
<?php foreach($catalog['types'] as $type=>$t): ?>
<details><summary><?=sps_panel_h($t['title'].' · '.$type)?></summary>
<div><?php foreach($labels as $part=>$label) $pick('content/'.$type.'/*/'.$part,$label); ?></div>
<?php foreach($t['sets'] as $key=>$set): ?>
<details><summary><?=sps_panel_h($set['title'].' · '.$key)?></summary>
<?php foreach(array_diff_key($labels,['definition'=>true,'access'=>true]) as $part=>$label) $pick('content/'.$type.'/'.$key.'/'.$part,$label); ?>
</details><?php endforeach; ?>
</details><?php endforeach; ?>
</fieldset>
<fieldset><legend>Каталоги и категории всех типов</legend>
<?php foreach($catalog['sets'] as $key=>$set): ?>
<details><summary><?=sps_panel_h($set['title'].' · '.$key.($set['parent']?' ← '.$set['parent']:''))?></summary>
<?php foreach(array_diff_key($labels,['access'=>true]) as $part=>$label) $pick('content/*/'.$key.'/'.$part,$label); ?>
</details><?php endforeach; ?>
</fieldset>
<fieldset><legend>Страницы и их группы данных</legend>
<?php foreach($catalog['pages'] as $uid=>$page): ?><details><summary><?=sps_panel_h($page['name'].' · /'.$page['slug'])?></summary>
<?php foreach(['all'=>'Всё','definition'=>'Содержание и переводы','placements'=>'Размещения','media'=>'Файлы страницы','history'=>'История страницы'] as $part=>$label) $pick('page/'.$uid.'/'.$part,$label); ?>
</details><?php endforeach; ?>
</fieldset>
<fieldset><legend>Модульная система</legend>
<?php foreach($catalog['modules'] as $id=>$m): ?>
<details><summary><?=sps_panel_h($id.($m['deployed']?'':' (сохраненные данные)').' · '.$m['storage'].' · schema '.($m['version']??'—'))?></summary>
<p>Сервисы: <?=sps_panel_h(implode(', ',$m['uses'])?:'—')?>. Зависимости: <?=sps_panel_h(implode(', ',$m['requires'])?:'—')?>.</p>
<div><?php if(cms_backup_module_scope_error($m,['module',$id,'all'])===null) $pick('module/'.$id.'/all','Весь вклад модуля');
else echo '<p class="comment">Хранилище модуля не инициализировано; доступны общие размещения и связи.</p>';
$pick('module/'.$id.'/placements','Размещения');$pick('module/'.$id.'/media','Вложения');
foreach($m['shared'] as $shared) $pick('module/'.$id.'/'.$shared,$shared==='imports'?'Импортированные записи и квитанции':'Квитанции доставки'); ?></div>
<?php foreach($m['groups']??[] as $group=>$definition): ?><details><summary><?=sps_panel_h($group)?> (<?=count($definition['items'])?>)</summary>
<?php foreach($definition['items'] as $hash=>$item) $pick('module/'.$id.'/group/'.$group.'/'.$hash,($item['label']!==''?$item['label'].' · ':'').$item['id']); ?>
</details><?php endforeach; ?>
<?php foreach($m['records'] as $hash=>$key) $pick('module/'.$id.'/record/'.$hash,$key);
if ($m['storage']!=='records') foreach($m['tables'] as $table) $pick('module/'.$id.'/table/'.$table,$table); ?>
</details><?php endforeach; ?>
</fieldset>
<?php if ($stale=array_diff_key(array_fill_keys($selected,true),$shown)): ?><p role="alert">Сохраненный выбор содержит удаленные группы: <?=sps_panel_h(implode(', ',array_keys($stale)))?>. Обновите политику явно.</p><?php endif; ?>
<p>Архив содержит закрытые данные и может содержать секреты модулей. Полный аварийный бэкап остается отдельным. Пробное восстановление проверяет и распаковывает пакет, но не изменяет текущую БД.</p>
<input type="hidden" name="scope_json" value="">
<input type="hidden" name="complete" value="1">
<button name="action" value="save-selection">Сохранить выбор для ежедневного копирования</button>
<button name="action" value="create-selection">Создать выборочную копию</button>
</form>
<script type="module" src="/templates/admin/assets/backup-selection.js"></script>
<?php endif; ?>
