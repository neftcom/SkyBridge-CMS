<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

if (($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once __DIR__.'/actions.php';
require_once __DIR__.'/queue-state.php';
require_once __DIR__.'/bot-connection.php';
$botResult=null;
$h='sps_news_h';$message='';$settingsView=in_array($act,['cfg','addcfg'],true);
$filter=sps_admin_digest_filter($_GET['filter'] ?? null);
if($_SERVER['REQUEST_METHOD']==='POST') {
    sps_admin_post();
    try {
        $action=$_POST['action'] ?? '';
        if($act==='addcfg' && $action==='settings')sps_digest_settings($_POST);
        elseif($act==='addcfg' && in_array($action,['bot-connect','bot-status','bot-disconnect','bot-remove','bot-disable-local'],true)) {
            $mode=substr($action,4);
            $origin=$mode==='connect'?($_POST['bot_origin'] ?? null):null;
            if ($mode==='connect' && !is_string($origin)) throw new InvalidArgumentException('Укажите HTTPS-адрес сайта.');
            $botResult=sps_digest_bot_control($mode,$mode==='connect'?($_POST['bot_token'] ?? ''):'',$origin);
        }
        elseif($act==='index' && in_array($action,['manual-add','manual-draft'],true)) {
            $id=$action==='manual-add'?sps_digest_manual_import($_POST):($_POST['id'] ?? '');
            if (!is_string($id)) throw new InvalidArgumentException('Некорректный материал.');
            try {
                sps_digest_manual_draft($id);
                header('Location: module.php?module=newstape&act=add_block&candidate='.rawurlencode($id),true,303);exit;
            } catch(Throwable $e) {
                http_response_code(422);
                $message='Источник сохранен. Проект пока не подготовлен: '.$e->getMessage();
            }
        }
        elseif($act==='index' && in_array($action,['publish','dismiss','return'],true))sps_digest_moderate($_POST['id'],$action,$_POST['chosen'] ?? [],$_POST['note'] ?? '');
        else throw new RuntimeException('Неизвестное действие.');
        if ($message==='' && $botResult===null) {header('Location: '.($settingsView?sps_admin_module_url('news-digest','cfg'):sps_admin_digest_url($filter)),true,303);exit;}
    } catch(Throwable $e){http_response_code($e instanceof InvalidArgumentException?422:409);$message=$e->getMessage();}
}
$s=sps_digest_read(); $csrf='<input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'">';
if ($settingsView): ?>
<div class="content">
<?php if($message): ?><p role="alert"><?=$h($message)?></p><?php endif; ?>
<h2>Темы и источники</h2>
<h3>Telegram — бот сбора новостей</h3>
<?php try { $botCfg=sps_bot_digest_config(); ?>
<?php if($botResult!==null): ?><p role="status"><?=$h(!empty($botResult['local_only'])?'Прием локально выключен; удаленный webhook не проверялся.':($botResult['other_webhook']?'У бота другой webhook.':($botResult['connected']?'Прием подтвержден Telegram.':'Прием отключен.')))?> <?=$h($botResult['bot'])?> · ожидающих: <?=$h($botResult['pending'])?></p><?php endif; ?>
<p>Используйте отдельного бота, не бота публикаций. Секрет webhook создается автоматически. <?=$botCfg['token']!==''?'Токен настроен.':'Токен не настроен.'?></p>
<form method="post" action="module.php?module=news-digest&amp;act=cfg" class="settings-fields"><?=$csrf?><input type="hidden" name="act" value="addcfg">
<div class="settings-grid"><label>Токен бота<input type="password" name="bot_token" autocomplete="new-password" maxlength="512" placeholder="<?=$botCfg['token']!==''?'Введите только для замены':'Токен BotFather'?>"></label>
<label>Публичный HTTPS-адрес сайта<input type="url" name="bot_origin" value="<?=$h($botCfg['origin'])?>" required></label></div>
<div class="page-editor-toolbar"><button name="action" value="bot-connect">Подключить / сохранить</button> <button name="action" value="bot-status" formnovalidate>Проверить</button> <button name="action" value="bot-disconnect" formnovalidate>Отключить</button> <button name="action" value="bot-remove" formnovalidate>Удалить токен</button> <button name="action" value="bot-disable-local" formnovalidate>Выключить прием локально</button></div></form>
<?php } catch(Throwable $error) {echo '<p role="alert">Настройки бота недоступны.</p>';} ?>
<form method="post" action="module.php?module=news-digest&amp;act=cfg"><?=$csrf?><input type="hidden" name="act" value="addcfg"><p><label>Источники: rss URL, json URL, page URL (список документов), event URL (анонсы), auto URL или telegram @канал; для группы — telegram-group ID и telegram-editor ID, по одному в строке<br><textarea name="sources" rows="4" cols="68"><?=$h(implode("\n",sps_digest_source_lines($s)))?></textarea></label></p><p>Telegram: отдельный бот получает ссылки на публикации из настроенных каналов или пересылок авторизованных редакторов в выделенной группе. Разрешенные Telegram-источники обрабатываются на сайте так же, как RSS и JSON. Без действующего разрешения сохраняется только ссылка. Личные сообщения и произвольная переписка группы не импортируются.</p>
<p><label>Разрешенные для редакционного ИИ-анализа источники Telegram<br><textarea name="telegram_ai_permissions" rows="4" cols="68" placeholder="ID исходного канала | ID группы или channel | ГГГГ-ММ-ДД | основание"><?=$h(sps_digest_telegram_permissions_text($s))?></textarea></label></p>
<p>Укажите числовой ID исходного канала и конкретного чата-сборщика (или channel для прямого приема), дату окончания разрешения и его основание. Удаление строки отзывает разрешение. После изменения разрешения повторно перешлите материал.</p>
<label><input type="checkbox" name="telegram_ai_confirmed" value="1"> Подтверждаю, что для указанных источников и контекстов получены необходимые разрешения на обработку, включая передачу текста подключенной модели.</label>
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
<details class="settings-advanced" id="digest-source-check"><summary>Диагностика сохраненных источников</summary>
<p>Проверка выполняется на сервере сайта. Она не импортирует материалы и не вызывает ИИ. Несохраненные изменения списка источников не учитываются.</p>
<input type="hidden" data-probe-csrf value="<?=$h($_SESSION['csrf'])?>">
<div class="page-editor-toolbar"><button type="button" data-probe-all>Проверить все источники</button><button type="button" data-probe-stop hidden>Остановить</button></div>
<div role="status" data-probe-summary></div>
<?php foreach ($s['sources'] as $source): ?><div class="digest-probe-row" data-probe-source="<?=$h($source)?>">
<div><span><?=$h($source)?></span><small data-probe-status>Не проверен</small></div>
<button type="button" data-probe-one>Проверить</button><details data-probe-details hidden><summary>Подробности</summary><div data-probe-log></div></details>
</div><?php endforeach; ?>
</details><script type="module" src="/modules/news-digest/source-check.js?v=1"></script>
<p><a href="setting.php?act=ai#ai-prompts">Подключение ИИ и промты</a></p>
<p><a href="module.php?module=news-digest">К подбору новостей</a></p></div>
<?php return; endif;
$published=sps_digest_published_news();
$scoreProfile=sps_digest_profile($s['topics'],sps_ai_prompt('digest'));
$queues=sps_digest_queue_partition($s['items'],$published,static fn($item)=>sps_digest_draft_current($item,$s,$scoreProfile));
$items=sps_digest_sort_queue($queues[$filter],$s['sort_order']);
$description=match($filter) {
    'ready'=>'Актуальные проекты новостей, подготовленные для проверки и согласования редактором.',
    'published'=>'Опубликованные новости и их размещение в тематических каталогах.',
    'dismissed'=>'Материалы, отложенные редактором до публикации.',
    default=>'Полученные материалы, для которых еще нет актуального проекта новости.'
};
?>
<div class="content" id="news-digest" data-sources="<?=$h(json_encode(sps_digest_source_lines($s),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))?>">
<?php if($message): ?><p role="alert"><?=$h($message)?></p><?php endif; ?>
<input type="hidden" data-digest-csrf value="<?=$h($_SESSION['csrf'])?>">
<p id="digest-description"><?=$h($description)?> <strong>Материалов: <?=count($items)?></strong></p>
<div class="digest-toolbar"><button type="button" id="digest-fetch">Обновить источники</button> <button type="button" id="digest-ai">Отобрать и подготовить черновики</button> <label>Публикаций на источник <select id="digest-limit" aria-label="Публикаций на источник"><option value="5">5</option><option value="10" selected>10</option><option value="20">20</option><option value="50">50</option><option value="100">100</option><option value="all">Все полученные</option></select></label> <button type="button" id="digest-scan">Проверить источники и подготовить</button> <button type="button" id="digest-stop" hidden>Остановить</button> <a href="module.php?module=news-digest&amp;act=cfg#digest-sorting">Настройки отбора и сортировки</a></div>
<div role="status" id="digest-progress"></div>
<details id="digest-report-panel" hidden><summary>Отчет по источникам</summary><div id="digest-report" aria-live="polite"></div></details>
<p><a href="module.php?module=events">Анонсы мероприятий</a>. Проверка охватывает весь список источников; из Telegram только уже полученные записи. Если источник не сообщает даты, используется его порядок выдачи. «Все полученные» не означает весь исторический архив.</p>
<details class="digest-manual"<?=($message!=='' && ($_POST['action'] ?? '')==='manual-add')?' open':''?>><summary>Подготовить новость по ссылке или тексту</summary>
<form method="post" action="<?=$h(sps_admin_digest_url($filter))?>"><?=$csrf?>
<label>Ссылка на страницу (необязательно)<input type="url" name="manual_url" maxlength="2048" placeholder="https://..." value="<?=$h(is_string($_POST['manual_url'] ?? null)?$_POST['manual_url']:'')?>"></label>
<label>Текст источника (до 12 000 символов)<textarea name="manual_text" rows="6" maxlength="12000" placeholder="Вставьте текст, если сайт не открывается или источник не имеет ссылки."><?=$h(is_string($_POST['manual_text'] ?? null)?$_POST['manual_text']:'')?></textarea></label>
<label>Название исходного материала (необязательно)<input name="manual_title" maxlength="240" value="<?=$h(is_string($_POST['manual_title'] ?? null)?$_POST['manual_title']:'')?>"></label>
<label><input type="checkbox" name="manual_confirmed" value="1" required> Подтверждаю право передать этот материал подключенной модели.</label>
<p>При наличии текста используется он; иначе читается публичная HTTPS-страница. ИИ готовит проект, редактор проверяет и публикует его отдельно.</p>
<button type="submit" name="action" value="manual-add">Подготовить проект новости</button>
</form></details>

<div id="digest-results" data-filter="<?=$h($filter)?>" data-count="<?=count($items)?>">
<?php $pageNum=max(1,min(max(1,(int)ceil(count($items)/20)),(int)($_GET['page'] ?? 1)));
foreach(array_slice($items,($pageNum-1)*20,20,true) as $id=>$i): ?>
<article class="digest-entry"><h3><?php if ($i['url']!==''): ?><a href="<?=$h($i['url'])?>" target="_blank" rel="noopener"><?=$h($i['title'])?></a><?php else: ?><?=$h($i['title'])?><?php endif;?></h3>
<p><?=$h(strtoupper($i['kind'] ?? 'rss'))?> · <?=$h(parse_url($i['url'],PHP_URL_HOST))?> · <?=$h($i['date'])?></p><p><?=$h($i['excerpt'])?></p>
<?php if (($i['retrieval'] ?? '')==='crossref'): ?><p class="comment">Метаданные Crossref. <?=($i['source_text'] ?? '')!==''?'Доступна аннотация; полный текст не получен.':'Аннотация отсутствует; доступен заголовок.'?></p><?php endif; ?>
<?php if (!empty($i['source_changed_at'])): ?><p class="comment">Источник обновлен <?= $h(date('d.m.Y H:i',(int)$i['source_changed_at'])) ?>. При изменении содержания требуется новая оценка.</p><?php endif; ?>
<?php if($i['review']): ?>
<?php if (($i['review']['profile'] ?? '')!==$scoreProfile): ?><p class="comment">Прежняя оценка устарела. Требуется повторный тематический отбор.</p>
<?php else: ?><p><b>Оценка ИИ.</b> <?=$h($i['review']['summary'])?></p>
<?php foreach($i['review']['matches'] as $t=>$m): if(!isset($s['topics'][$t]))continue; ?><p><?=$h($s['topics'][$t]['name'])?> · <?=$h($m['score'])?>/100 · <?=$h($m['reason'])?><br><small>Подтверждение: <?=$h($m['evidence'] ?? '')?></small></p><?php endforeach; ?>
<?php foreach(($i['review']['excluded'] ?? []) as $t=>$reason): if(!isset($s['topics'][$t]))continue; ?><p class="comment"><?=$h($s['topics'][$t]['name'])?>: <?=$h($reason)?></p><?php endforeach; ?>
<?php endif; endif; ?>
<form method="post"><?=$csrf?><input type="hidden" name="id" value="<?=$h($id)?>">
<?php foreach($s['topics'] as $t=>$topic): ?><label><input type="checkbox" name="chosen[]" value="<?=$h($t)?>" <?=in_array($t,$i['published'],true)?'checked':''?>> <?=$h($topic['name'])?></label> <?php endforeach; ?>
<p><label>Заметка для каталога<br><textarea name="note" rows="2" cols="68"><?=$h($i['note'] ?? $i['review']['summary'] ?? '')?></textarea></label></p>
<?php if(isset($published[$id])): ?><button name="action" value="publish">Сохранить в выбранных каталогах</button><?php endif; ?>
<?php if(isset($published[$id])): ?>
<?php if($i['published']): ?><button name="action" value="return">Убрать из каталогов</button><?php endif; ?>
<?php elseif($i['dismissed']||$i['published']): ?><button name="action" value="return">Вернуть на рассмотрение</button><?php else: ?><button name="action" value="dismiss">Отложить</button><?php endif; ?>
<?php if(isset($published[$id])): ?><a href="?module=newstape">Новость опубликована</a>
<?php elseif(isset($queues['ready'][$id])): ?>
<details><summary>Черновик ИИ: <?=$h($i['draft']['title'])?></summary><p><?=$h($i['draft']['summary'])?></p><?php foreach ($i['draft']['paragraphs'] as $paragraph): ?><p><?=$h($paragraph)?></p><?php endforeach; ?></details>
<p><a class="button" href="?module=newstape&amp;act=add_block&amp;candidate=<?=$h($id)?>">Проверить, исправить и согласовать</a></p>
<?php elseif(!$i['dismissed'] && sps_digest_manual($i)): ?><p>Материал редактора. Тематический отбор не требуется.</p><button name="action" value="manual-draft">Подготовить проект новости</button>
<?php elseif(!sps_digest_ai_allowed($i,$s)): ?><p>Ссылка для ручного ознакомления. Нет действующего разрешения на обработку текста или требуется повторная пересылка.</p><?php elseif(empty($i['review']) || ($i['review']['profile'] ?? '')!==$scoreProfile): ?><p>Ожидает актуальной оценки ИИ.</p><?php elseif(!sps_digest_review_supported($i)): ?><p>Не отобрано: нет достаточной подтвержденной профильной связи.</p><?php else: ?><p>Ожидает подготовки актуального черновика.</p><?php endif; ?>
</form></article><?php endforeach; ?>
<?php if(!$items): ?><p>В этом списке пока нет материалов.</p><?php endif; ?>
<?php foreach ([-1=>'Назад',1=>'Дальше'] as $d=>$label): $next=$pageNum+$d;if($next>0&&$next<=ceil(count($items)/20)): ?><a href="?module=news-digest&amp;filter=<?=$h($filter)?>&amp;page=<?=$next?>"><?=$label?></a> <?php endif;endforeach; ?>
</div></div><script src="/modules/news-digest/admin.js?v=7" type="module"></script>
