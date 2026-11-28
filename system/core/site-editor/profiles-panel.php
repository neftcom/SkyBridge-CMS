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
<p><?=$p['verified']?'Подключение проверено':'Требуется проверка'?> · ключ сохранен</p>
<div class="sps-ai-actions">
<?php if (!$active && $p['ready']): ?><form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><button name="action" value="profile-select">Сделать основным</button></form><?php endif; ?>
<form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><input type="hidden" name="enabled" value="<?=$p['enabled']?'0':'1'?>"><button name="action" value="profile-toggle"><?=$p['enabled']?'Выключить':'Включить'?></button></form>
<form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><button name="action" value="profile-test">Проверить</button></form>
</div>
<?php if ($secureInput): ?>
<details><summary>Изменить ключ</summary><form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><label>Новый API-ключ <input name="api_key" type="password" autocomplete="new-password" spellcheck="false" required></label><button name="action" value="profile-replace">Проверить и сохранить</button></form></details>
<details><summary>Изменить модель</summary><form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><label>Идентификатор модели <input name="model" value="<?=$h($p['model'])?>" required></label><button name="action" value="profile-model">Проверить и сохранить</button></form></details>
<details><summary>Удалить подключение</summary><form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><button name="action" value="profile-remove" onclick="return confirm('Удалить это подключение и ключ?')">Удалить</button></form></details>
<?php endif; ?>
</article>
<?php endforeach; ?></div><?php endif; ?>
<?php if ($secureInput): ?><details class="sps-ai-add" id="ai-add-profile"<?=(!$profiles['legacy']['configured'] && !$profiles['profiles'])?' open':''?>><summary>Добавить подключение ИИ</summary>
<form method="post" action="core.php?view=ai_connections"><?=sps_admin_csrf_input()?>
<p><label>Сервис <select name="provider"><?php foreach(sps_ai_profile_providers() as $id=>$provider): ?><option value="<?=$h($id)?>"><?=$h($provider['label'])?></option><?php endforeach; ?></select></label></p>
<p><label>Идентификатор модели API <input name="model" placeholder="Точное имя модели из кабинета API" list="sps-ai-model-suggestions" required maxlength="192"></label><datalist id="sps-ai-model-suggestions"><?php foreach (SPS_DEEPSEEK_MODELS as $model): ?><option value="<?=$h($model)?>"><?php endforeach; ?></datalist></p>
<p><label>API-ключ <input name="api_key" type="password" autocomplete="new-password" spellcheck="false" required></label></p>
<p class="comment">Проверяется доступ к списку моделей. Выбирайте модель с поддержкой JSON-ответов. Новое подключение не заменяет действующее основное.</p>
<button name="action" value="profile-add">Проверить и добавить</button></form></details><?php endif; ?>
