<?php
if (($status ?? '')!=='admin' || !defined('DR')) {http_response_code(403);exit;}
$profileFields=static function(string $id): string {
    return sps_admin_csrf_input().'<input type="hidden" name="connection_id" value="'.htmlspecialchars($id,ENT_QUOTES,'UTF-8').'">';
};
?>
<?php if ($profiles['profiles']): ?><div class="sps-ai-cards">
<?php foreach ($profiles['profiles'] as $id=>$p): $active=$profiles['active']===$id; ?>
<article class="sps-ai-card" id="<?=$h($id)?>">
<div class="sps-ai-card-heading"><h3><?=$h($p['label'])?></h3><span class="sps-ai-state" data-enabled="<?=$p['enabled']?'yes':'no'?>"><?=$p['enabled']?'Включен':'Выключен'?></span></div>
<p>Модель: <strong><?=$h($p['model'])?></strong> · <?=$active?'Основное подключение':'Дополнительное подключение'?></p>
<p><?=$p['verified']?'Список моделей проверен':'Требуется проверка'?> · <?=$p['server_key']?'настройки хостинга':'ключ сохранен'?></p>
<?php $features=cms_ai_adapter($p);$options=cms_ai_option_schema($p); ?>
<p>Возможности адаптера: <?=$features===null?'не определены':'JSON'?><?php foreach($options as $spec): ?> · <?=$h($spec['label'])?><?php endforeach; ?><?php if (!empty($features['web'])): ?> · поиск и чтение страниц<?php endif; ?>.</p>
<div class="sps-ai-actions">
<?php if (!$active && $p['ready']): ?><form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><button name="action" value="profile-select">Сделать основным</button></form><?php endif; ?>
<form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><input type="hidden" name="enabled" value="<?=$p['enabled']?'0':'1'?>"><button name="action" value="profile-toggle"><?=$p['enabled']?'Выключить':'Включить'?></button></form>
<form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><button name="action" value="profile-test">Проверить</button></form>
</div>
<?php if ($secureInput): ?>
<?php if ($options||!empty($p['option_conflict'])): ?><details><summary>Расширенные параметры</summary><form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?>
<?php if ($options): foreach($options as $name=>$spec): ?><label><?=$h($spec['label'])?> <select name="options[<?=$h($name)?>]"><?php foreach($spec['values'] as $choice): ?><option value="<?=$h($choice)?>"<?=($p['options'][$name]??$spec['default'])===$choice?' selected':''?>><?=$h($choice)?></option><?php endforeach; ?></select></label><?php endforeach; else: ?><input type="hidden" name="reset_options" value="1"><?php endif; ?>
<button name="action" value="profile-options">Проверить и сохранить</button><p class="comment">Изменение параметров требует повторного назначения разрешений.</p></form></details><?php endif; ?>
<?php if (!$p['server_key']): ?>
<details><summary>Изменить ключ</summary><form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><label>Новый API-ключ <input name="api_key" type="password" autocomplete="new-password" spellcheck="false" required></label><button name="action" value="profile-replace">Проверить и сохранить</button></form></details>
<details><summary>Изменить модель</summary><form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><label>Идентификатор модели <input name="model" value="<?=$h($p['model'])?>" required></label><button name="action" value="profile-model">Проверить и сохранить</button></form></details>
<details><summary>Удалить подключение</summary><form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><button name="action" value="profile-remove" onclick="return confirm('Удалить это подключение и ключ?')">Удалить</button></form></details>
<?php elseif(sps_ai_host_settings()===null): ?><form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><button name="action" value="profile-remove">Удалить недоступное подключение хостинга</button></form><?php else: ?><p class="comment">Адрес, модель и ключ изменяются в настройках хостинга.</p><?php endif; ?>
<?php endif; ?>
</article>
<?php endforeach; ?></div><?php endif; ?>
<?php if ($secureInput): ?><details class="sps-ai-add" id="ai-add-profile"<?=(!$profiles['profiles'])?' open':''?>><summary>Добавить подключение ИИ</summary>
<form method="post" action="core.php?view=ai_connections"><?=sps_admin_csrf_input()?>
<p><label>Сервис <select name="provider"><?php foreach(sps_ai_profile_providers() as $id=>$provider): ?><option value="<?=$h($id)?>"><?=$h($provider['label'])?></option><?php endforeach; ?></select></label></p>
<p><label>Идентификатор модели API <input name="model" placeholder="Точное имя модели из кабинета API" list="sps-ai-model-suggestions" required maxlength="192"></label><datalist id="sps-ai-model-suggestions"><?php foreach (sps_ai_profile_providers() as $provider) foreach($provider['models'] as $model): ?><option value="<?=$h($model)?>"><?php endforeach; ?></datalist></p>
<p><label>API-ключ <input name="api_key" type="password" autocomplete="new-password" spellcheck="false" required></label></p>
<p class="comment">Проверяется доступ к списку моделей. Выбирайте модель с поддержкой JSON-ответов. Возможности адаптера не означают, что все операции уже проверены. Новое подключение не заменяет действующее основное.</p>
<button name="action" value="profile-add">Проверить и добавить</button></form></details><?php endif; ?>
