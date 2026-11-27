<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
$base='module.php?module=news-digest';
?>
<div class="content digest-settings">
<?php if($message): ?><p role="alert"><?=$h($message)?></p><?php endif; ?>
<?php if($settingsTab==='cfg'): ?>
<h2>Настройки подбора новостей</h2>
<p>Источники → разделы и ключевые слова → оценка ИИ → черновик → согласование редактором. Автоматической публикации нет.</p>
<form method="post" action="<?=$h($base.'&act=cfg')?>" class="settings-fields"><?=$csrf?><input type="hidden" name="act" value="addcfg">
<h3 id="digest-sorting">Тематический отбор и сортировка</h3>
<p><label>Порядок материалов в редакционной очереди <select name="sort_order">
<?php foreach (sps_digest_sort_options() as $value=>$label): ?>
<option value="<?=$h($value)?>" <?=$s['sort_order']===$value?'selected':''?>><?=$h($label)?></option>
<?php endforeach; ?></select></label></p>
<p>Порядок влияет только на отображение списка. Темы и критерии ниже определяют отбор материалов ИИ. Автоматически допускаются только прямые профильные совпадения от 85/100 с дословным подтверждением в источнике.</p>
<table><thead><tr><th>Адрес каталога</th><th>Тема</th><th>Критерии для ИИ</th><th></th></tr></thead><tbody>
<?php $topics=$s['topics'];$topics['']=['name'=>'','criteria'=>''];$n=0;foreach($topics as $id=>$t): ?>
<tr><td><input name="topics[<?=$n?>][id]" value="<?=$h($id)?>" <?=($id!==''?'readonly':'placeholder="novaya-tema"')?>></td>
<td><input name="topics[<?=$n?>][name]" value="<?=$h($t['name'])?>"></td>
<td><textarea name="topics[<?=$n?>][criteria]"><?=$h($t['criteria'])?></textarea></td>
<td><?php if($id!==''): ?><label><input type="checkbox" name="topics[<?=$n?>][remove]"> Удалить тему</label><?php endif; ?></td></tr>
<?php ++$n;endforeach; ?></tbody></table><button name="action" value="settings">Сохранить настройки</button></form>

<?php elseif($settingsTab==='sources'): ?>
<h2>Источники новостей</h2>
<p>Выключенный источник сохраняет адрес и настройки. Новые записи не загружаются, ранее полученные не предлагаются ИИ.</p>
<table class="digest-source-table"><thead><tr><th>Источник</th><th>Тип</th><th>Вкл / выкл</th></tr></thead><tbody>
<?php
$sourceRows=[];
foreach($s['sources'] as $url) $sourceRows[]=[$url,$s['source_types'][$url] ?? 'auto'];
foreach(['telegram_channels'=>'telegram','telegram_groups'=>'telegram-group','telegram_editors'=>'telegram-editor'] as $key=>$type)
    foreach($s[$key] as $value) $sourceRows[]=[$value,$type];
foreach($sourceRows as [$url,$type]):
    $on=!sps_digest_source_disabled($s,$url);
?>
<tr><td><?=$h($url)?><?php if($on && in_array($url,$s['sources'],true) && !sps_digest_source_active($s,$url,$type)): ?><small> · Раздел выключен</small><?php endif; ?></td><td><?=$h($type)?></td><td><?=sps_admin_button($base.'&act=sources',['act'=>'save_sources','action'=>'source-toggle','source'=>$url,'enable'=>$on?'0':'1'],$on?'Включен — выключить':'Выключен — включить',false,sps_admin_visibility_icon($on))?></td></tr>
<?php endforeach; ?>
</tbody></table>
<h3>Добавить источник</h3>
<form method="post" action="<?=$h($base.'&act=sources')?>" class="settings-fields"><?=$csrf?><input type="hidden" name="act" value="save_sources">
<div class="settings-grid"><label>Тип<select name="type">
<?php foreach(['auto'=>'Авто (RSS / JSON)','rss'=>'RSS','json'=>'JSON','page'=>'Список документов (HTML)','event'=>'Мероприятия','telegram'=>'Канал Telegram','telegram-group'=>'Группа Telegram','telegram-editor'=>'Редактор Telegram'] as $k=>$label): ?><option value="<?=$h($k)?>"><?=$h($label)?></option><?php endforeach; ?>
</select></label><label>Адрес HTTPS, @канал или числовой ID<input name="address" required></label></div>
<button name="action" value="source-add">Добавить</button></form>
<details><summary>Расширенное редактирование списка</summary><p>Одна строка: тип и адрес. Для временного отключения пользуйтесь значками выше. Удаление строки убирает источник из конфигурации.</p>
<form method="post" action="<?=$h($base.'&act=sources')?>"><?=$csrf?><input type="hidden" name="act" value="save_sources"><label>Список<textarea name="sources" rows="8"><?=$h(implode("\n",sps_digest_source_lines($s)))?></textarea></label><button name="action" value="sources-edit">Сохранить список</button></form></details>
<details class="settings-advanced" id="digest-source-check"><summary>Диагностика сохраненных источников</summary>
<p>Проверка выполняется на сервере сайта. Она не импортирует материалы и не вызывает ИИ. Несохраненные изменения списка источников не учитываются.</p>
<input type="hidden" data-probe-csrf value="<?=$h($_SESSION['csrf'])?>">
<div class="page-editor-toolbar"><button type="button" data-probe-all>Проверить все источники</button><button type="button" data-probe-stop hidden>Остановить</button></div>
<div role="status" data-probe-summary></div>
<?php foreach ($s['sources'] as $source): if (!sps_digest_source_active($s,$source,$s['source_types'][$source] ?? 'auto')) continue; ?><div class="digest-probe-row" data-probe-source="<?=$h($source)?>">
<div><span><?=$h($source)?></span><small data-probe-status>Не проверен</small></div>
<button type="button" data-probe-one>Проверить</button><details data-probe-details hidden><summary>Подробности</summary><div data-probe-log></div></details>
</div><?php endforeach; ?>
</details><script type="module" src="/modules/news-digest/source-check.js?v=1"></script>

<?php elseif($settingsTab==='filters'): $policy=sps_digest_policy($s); ?>
<h2>Разделы и ключевые слова</h2>
<form method="post" action="<?=$h($base.'&act=filters')?>" class="settings-fields"><?=$csrf?><input type="hidden" name="act" value="save_filters">
<fieldset><legend>Разделы автоматического поиска</legend><div class="digest-section-grid">
<?php foreach(sps_digest_sections_labels() as $key=>$label): ?><label><input type="checkbox" name="sections[]" value="<?=$h($key)?>" <?=!empty($policy['sections'][$key])?'checked':''?>> <?=$h($label)?></label><?php endforeach; ?>
</div></fieldset><p>При отключении ГОСТ или СП соответствующие страницы Росстандарта не запрашиваются. В смешанных лентах раздел определяется по адресу, заголовку и описанию.</p>
<div class="settings-grid"><label>Искать слова и фразы<textarea name="include_words" rows="12"><?=$h(implode("\n",$policy['include']))?></textarea></label>
<label>Исключать слова и фразы<textarea name="exclude_words" rows="12"><?=$h(implode("\n",$policy['exclude']))?></textarea></label></div>
<p>Одна фраза на строку. * в конце слова означает начало слова (например, геомехан*). Регистр не учитывается. Исключения имеют приоритет. Пустой список поиска отключает обязательное совпадение; ИИ продолжает тематический отбор.</p>
<label>Совпадение <select name="keyword_mode"><option value="any" <?=$policy['mode']==='any'?'selected':''?>>Хотя бы одна фраза</option><option value="all" <?=$policy['mode']==='all'?'selected':''?>>Все фразы</option></select></label>
<button name="action" value="filters">Сохранить фильтры</button></form>
<?php elseif($settingsTab==='prompts'): ?>
<h2>Промты ИИ</h2><p>Общие требования к доказательности и формату ответа сохраняются. Изменение промта делает прежние оценки или черновики неактуальными.</p>
<?php foreach(['digest','digest-draft'] as $id): $prompt=sps_ai_prompt($id); ?>
<section><h3><?=$h($prompt['title'])?></h3><details><summary>Основной промт и обязательные правила</summary><pre class="digest-prompt"><?=$h($prompt['standard']."\n\n".sps_ai_prompt_contract($prompt['contract']))?></pre></details>
<form method="post" action="<?=$h($base.'&act=prompts')?>" class="settings-fields"><?=$csrf?><input type="hidden" name="act" value="save_prompts"><input type="hidden" name="prompt_id" value="<?=$h($id)?>"><input type="hidden" name="revision" value="<?=$h($prompt['revision'])?>">
<label>Дополнительные инструкции<textarea name="extra" rows="8"><?=$h($prompt['extra'])?></textarea></label><div class="page-editor-toolbar"><button name="action" value="prompt-save">Сохранить промт</button><button name="action" value="prompt-reset">Сбросить дополнения</button></div></form></section>
<?php endforeach; ?><p><a href="setting.php?act=ai">Подключение модели ИИ</a></p>
<?php elseif($settingsTab==='bot'): ?>
<h3>Telegram — бот сбора новостей</h3>
<?php try { $botCfg=sps_bot_digest_config(); ?>
<?php if($botResult!==null): ?><p role="status"><?=$h(!empty($botResult['local_only'])?'Прием локально выключен; удаленный webhook не проверялся.':($botResult['other_webhook']?'У бота другой webhook.':($botResult['connected']?'Прием подтвержден Telegram.':'Прием отключен.')))?> <?=$h($botResult['bot'])?> · ожидающих: <?=$h($botResult['pending'])?></p><?php endif; ?>
<p>Используйте отдельного бота, не бота публикаций. Секрет webhook создается автоматически. <?=$botCfg['token']!==''?'Токен настроен.':'Токен не настроен.'?></p>
<form method="post" action="module.php?module=news-digest&amp;act=bot" class="settings-fields"><?=$csrf?><input type="hidden" name="act" value="save_bot">
<div class="settings-grid"><label>Токен бота<input type="password" name="bot_token" autocomplete="new-password" maxlength="512" placeholder="<?=$botCfg['token']!==''?'Введите только для замены':'Токен BotFather'?>"></label>
<label>Публичный HTTPS-адрес сайта<input type="url" name="bot_origin" value="<?=$h($botCfg['origin'])?>" required></label></div>
<div class="page-editor-toolbar"><button name="action" value="bot-connect">Подключить / сохранить</button> <button name="action" value="bot-status" formnovalidate>Проверить</button> <button name="action" value="bot-disconnect" formnovalidate>Отключить</button> <button name="action" value="bot-remove" formnovalidate>Удалить токен</button> <button name="action" value="bot-disable-local" formnovalidate>Выключить прием локально</button></div></form>
<?php } catch(Throwable $error) {echo '<p role="alert">Настройки бота недоступны.</p>';} ?>

<h3>Разрешения на обработку Telegram</h3><p>Без разрешения сохраняется только ссылка. Обычная переписка не импортируется. Список каналов, групп и редакторов находится во вкладке «Источники».</p>
<form method="post" action="<?=$h($base.'&act=bot')?>" class="settings-fields"><?=$csrf?><input type="hidden" name="act" value="save_bot">
<p><label>Разрешенные для редакционного ИИ-анализа источники Telegram<br><textarea name="telegram_ai_permissions" rows="4" cols="68" placeholder="ID исходного канала | ID группы или channel | ГГГГ-ММ-ДД | основание"><?=$h(sps_digest_telegram_permissions_text($s))?></textarea></label></p>
<p>Укажите числовой ID исходного канала и конкретного чата-сборщика (или channel для прямого приема), дату окончания разрешения и его основание. Удаление строки отзывает разрешение. После изменения разрешения повторно перешлите материал.</p>
<label><input type="checkbox" name="telegram_ai_confirmed" value="1"> Подтверждаю, что для указанных источников и контекстов получены необходимые разрешения на обработку, включая передачу текста подключенной модели.</label>
<button name="action" value="permissions">Сохранить разрешения</button></form>
<?php endif; ?><p><a href="<?=$h(sps_admin_digest_url('ready'))?>">К подготовленным новостям</a></p></div>
