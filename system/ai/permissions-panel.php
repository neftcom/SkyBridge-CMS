<?php
if (($status??'')!=='admin'||!defined('DR')) {http_response_code(403);exit;}
?>
<section id="ai-permissions"><h2>Разрешения на использование ИИ</h2>
<p>Манифест запрашивает доступ, но не выдает его. Назначьте основной ИИ всем поддерживаемым задачам одним подтверждением либо настройте отдельные разрешения. Новые задачи запрещены по умолчанию. Смена модели, адреса, ключа или расширенных параметров требует повторного подтверждения.</p>
<?php try {
    $saved=sps_ai_saved();$requests=cms_ai_requests();$grants=cms_ai_grants($saved);$connections=cms_ai_connections($saved);
    $master=cms_ai_master_enabled($saved); ?>
<form method="post" action="core.php?view=ai_connections#ai-permissions" class="settings-fields">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="execution_epoch" value="<?=cms_h(cms_ai_epoch($saved))?>">
<p>Общее состояние ИИ: <strong><?=$master?'Разрешенные назначения активны':'Все вызовы запрещены'?></strong></p>
<input type="hidden" name="master_enabled" value="<?=$master?'0':'1'?>">
<button name="action" value="master-save"<?=$secureInput?'':' disabled'?>><?=$master?'Остановить все вызовы ИИ':'Включить разрешенные назначения'?></button></form>
<?php $dataLabels=['editorial'=>'Редактируемый материал','public-source'=>'Вопрос и открытые материалы','licensed-source'=>'Разрешенные источники','private-own'=>'Собственный диалог','explicit-message'=>'Явно отправленное сообщение','diagnostic-summary'=>'Обезличенные сводные показатели диагностики сайта и окружения'];
    $primary=sps_ai_profile_state($saved)['active'];$primaryConn=$connections[$primary]??null;
    if ($requests&&is_array($primaryConn)&&!empty($primaryConn['ready'])&&!empty($primaryConn['verified'])): ?>
<form method="post" action="core.php?view=ai_connections#ai-permissions" class="settings-fields">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="primary_revision" value="<?=cms_h(cms_ai_primary_revision($requests,$connections,$primary,cms_ai_epoch($saved)))?>">
<h3>Один ИИ для поддерживаемых задач</h3>
<p>Основное подключение: <strong><?=cms_h(($primaryConn['label']??$primary).' · '.$primaryConn['model'])?></strong></p>
<ul><?php foreach($requests as $id=>$tasks) foreach($tasks as $task=>$decl): ?>
<li><?=cms_h($id.'/'.$task)?> — <?=cms_h($decl['description'])?> · <?=cms_h($dataLabels[$decl['data']]??'—')?><?=cms_ai_task_supported($primaryConn,$task)?'':' · не поддерживается (без назначения)'?></li>
<?php endforeach; ?></ul>
<p>Поддерживаемые задачи получат разрешение; неподдерживаемые останутся без назначения. Предыдущие назначения, включая исключения, будут заменены. Задачи, добавленные позже, не получают доступ автоматически. Общее включение ИИ, права пользователей и согласия не меняются.</p>
<label><input type="checkbox" name="confirm_primary" value="1" required> Подтверждаю перечисленные задачи и классы данных</label>
<button name="action" value="primary-save"<?=$secureInput?'':' disabled'?>>Назначить основной ИИ поддерживаемым задачам</button>
</form>
<?php elseif($requests): ?><p>Для единого назначения выберите, включите и проверьте основное подключение.</p><?php endif;
    foreach($grants as $id=>$tasks) foreach($tasks as $task=>$grant) $requests[$id][$task]??=null;
    foreach($requests as $id=>$tasks): ?>
<h3><?=cms_h($id)?></h3>
<?php foreach($tasks as $task=>$decl):
    $grant=$grants[$id][$task]??null;
    $binding=cms_ai_binding($id,$task,$decl,$grant,$connections,cms_ai_module_active($id));
    $state=$binding!==null?($master?'Разрешено':'Разрешение есть, ИИ выключен'):($grant===null?'Запрещено':'Приостановлено — требуется проверка');
?>
<form class="settings-fields" method="post" action="core.php?view=ai_connections#ai-permissions">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="module_id" value="<?=cms_h($id)?>">
<input type="hidden" name="ai_task" value="<?=cms_h($task)?>">
<input type="hidden" name="permission_revision" value="<?=cms_h(cms_ai_permission_revision($grant))?>">
<input type="hidden" name="choice_revision" value="<?=cms_h(cms_ai_choice_revision($decl,$connections))?>">
<p><strong><?=cms_h($task)?></strong> · <?=cms_h($state)?></p>
<p><?=cms_h($decl['description']??'Запрос удален из манифеста')?> · <?=cms_h($dataLabels[$decl['data']??'']??'—')?></p>
<label>Разрешенное подключение <select name="ai_profile"><option value="deny">Запретить / отозвать</option>
<?php if($decl!==null) foreach($connections as $key=>$c): if(empty($c['ready'])||!cms_ai_task_supported($c,$task)) continue; ?>
<option value="<?=cms_h($key)?>"<?=$binding!==null&&($grant['profile']??null)===$key?' selected':''?>><?=cms_h(($c['label']??$key).' · '.$c['model'])?></option>
<?php endforeach; ?>
</select></label>
<button name="action" value="permission-save"<?=$secureInput?'':' disabled'?>>Сохранить разрешение</button>
</form>
<?php endforeach;endforeach;
} catch(Throwable $e) { ?><p role="alert">Каталог разрешений недоступен. Запросы к ИИ не разрешаются.</p><?php } ?>
<p>API-ключи остаются в ядре. Пользовательские согласия, ограничения источников и права доступа проверяются дополнительно.</p>
</section>
