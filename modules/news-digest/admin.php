<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once __DIR__.'/actions.php';
require_once __DIR__.'/content-import.php';
require_once __DIR__.'/queue-state.php';
require_once __DIR__.'/bot-connection.php';
$botResult=null;
$h='cms_h';$message='';$settingsView=in_array($act,['cfg','addcfg','sources','save_sources','filters','save_filters','prompts','save_prompts','bot','save_bot'],true);
$settingsTab=sps_admin_view_for_action($act);
$filter=sps_admin_digest_filter($_GET['filter'] ?? null);
if($_SERVER['REQUEST_METHOD']==='POST') {
    sps_admin_post();
    try {
        $action=$_POST['action'] ?? '';
        if($act==='addcfg' && $action==='settings')sps_digest_settings($_POST);
        elseif($act==='save_sources' && $action==='source-toggle')sps_digest_toggle_source($_POST['source'] ?? null,$_POST['enable'] ?? null);
        elseif($act==='save_sources' && $action==='source-add') {
            $type=$_POST['type'] ?? null;$address=$_POST['address'] ?? null;
            if (!is_string($type) || !in_array($type,['auto','rss','json','page','event','telegram','telegram-group','telegram-editor'],true)
                || !is_string($address) || trim($address)==='' || preg_match('/[\r\n]/',$address)) throw new InvalidArgumentException('Проверьте тип и адрес источника.');
            sps_digest_settings(['sources'=>$type.' '.trim($address),'append_sources'=>true]);
        }
        elseif($act==='save_sources' && $action==='sources-edit')sps_digest_settings(['sources'=>$_POST['sources'] ?? '']);
        elseif($act==='save_filters' && $action==='filters')sps_digest_save_policy($_POST);
        elseif($act==='save_prompts' && in_array($action,['prompt-save','prompt-reset'],true)) {
            $id=$_POST['prompt_id'] ?? '';
            if (!in_array($id,['digest','digest-draft'],true)) throw new InvalidArgumentException('Неизвестный промт.');
            $locale=cms_language($_POST['prompt_locale'] ?? null);
            sps_ai_prompt_save($id,$_POST['prompt_text'] ?? null,$_POST['revision'] ?? null,$action==='prompt-reset',$locale,$locale);
            header('Location: '.sps_admin_module_url('news-digest','prompts').'&prompt_lang='.rawurlencode($locale),true,303);exit;
        }
        elseif($act==='save_bot' && $action==='permissions')sps_digest_settings($_POST);
        elseif(in_array($act,['addcfg','save_bot'],true) && in_array($action,['bot-connect','bot-status','bot-disconnect','bot-remove','bot-disable-local'],true)) {
            $mode=substr($action,4);
            $origin=$mode==='connect'?($_POST['bot_origin'] ?? null):null;
            if ($mode==='connect' && !is_string($origin)) throw new InvalidArgumentException('Укажите HTTPS-адрес сайта.');
            $botResult=sps_digest_bot_control($mode,$mode==='connect'?($_POST['bot_token'] ?? ''):'',$origin);
        }
        elseif($act==='index' && $action==='core-import') {
            $target=$_POST['target']??null;
            if (!is_string($target)||!preg_match('/^([a-z][a-z0-9_-]{0,62}):([1-9][0-9]*)$/D',$target,$m))
                throw new InvalidArgumentException('Выберите актуальную структуру.');
            $mode=$_POST['transfer_mode']??null;
            if (!is_string($mode)) throw new InvalidArgumentException('Выберите режим переноса.');
            $result=sps_digest_transfer_to_core($_POST['id']??null,$_POST['candidate_revision']??null,$m[1],$m[2],
                $mode,($_POST['rights_confirmed']??null)==='1',$_POST['mapping']??'',$_POST['sets']??[],$_POST['source_locale']??null);
            header('Location: core.php?'.http_build_query(['view'=>'content_records','ctype'=>$result['type_key'],
                'entry_id'=>$result['entry_id']],'','&',PHP_QUERY_RFC3986),true,303);exit;
        }
        elseif($act==='index' && in_array($action,['manual-add','manual-draft'],true)) {
            $id=$action==='manual-add'?sps_digest_manual_import($_POST):($_POST['id'] ?? '');
            if (!is_string($id)) throw new InvalidArgumentException('Некорректный материал.');
            try {
                sps_digest_manual_draft($id);
                header('Location: '.sps_admin_digest_url('ready'),true,303);exit;
            } catch(Throwable $e) {
                http_response_code(422);
                $message='Источник сохранен. Проект пока не подготовлен: '.$e->getMessage();
            }
        }
        elseif($act==='index' && in_array($action,['dismiss','return'],true))sps_digest_moderate($_POST['id']??null,$action);
        else throw new RuntimeException('Неизвестное действие.');
        if ($message==='' && $botResult===null) {header('Location: '.($settingsView?sps_admin_module_url('news-digest',$settingsTab):sps_admin_digest_url($filter)),true,303);exit;}
    } catch(Throwable $e){http_response_code($e instanceof InvalidArgumentException?422:409);$message=$e->getMessage();}
}
$s=sps_digest_read(); $csrf='<input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'">';
if ($settingsView) {require __DIR__.'/settings-panel.php';return;}
$receipts=sps_digest_receipts();
$scoreProfile=sps_digest_profile($s['topics'],sps_ai_prompt('digest'),$s);
$blocked=sps_digest_blocked($s,$receipts);
$queues=sps_digest_queue_partition($s['items'],$receipts,static fn($item)=>($item['kind']??'')==='event'?sps_digest_source_ready($item,$s):sps_digest_draft_current($item,$s,$scoreProfile),
    static function($item,$id) use($s,$blocked,$scoreProfile) {
        if (isset($blocked[$id])) return 'Повтор материала';
        if (($reason=sps_digest_filter_reason($item,$s))!=='') return $reason;
        if (($item['kind']??'')==='event') return sps_digest_event_inactive($item,date('Y-m-d'))?'Событие завершилось, отменено или перенесено':'';
        if (!sps_digest_ai_allowed($item,$s)) return 'Только ручное ознакомление: нет действующего разрешения на ИИ';
        if (!sps_digest_manual($item) && ($item['review']['profile'] ?? '')===$scoreProfile && !sps_digest_review_supported($item))
            return 'ИИ не подтвердил профильность';
        return '';
    });
$items=sps_digest_sort_queue($queues[$filter],$s['sort_order']);
$importDb=cms_db();$importTypes=cms_content_types($importDb,true);$importSets=cms_content_sets($importDb);$importFields=[];
foreach($importTypes as $typeId=>$definition) $importFields[$typeId]=cms_content_fields($importDb,$typeId);
$description=match($filter) {
    'ready'=>'Материалы и метаданные, готовые для переноса в общий конструктор.',
    'transferred'=>'Материалы с квитанцией переноса. Публикацией и каталогами управляет конструктор.',
    'dismissed'=>'Материалы, отложенные редактором до публикации.',
    'excluded'=>'Исключённые правилами, ИИ или проверкой дублей. Исходные записи сохранены.',
    default=>'Полученные материалы, для которых еще нет актуального проекта новости.'
};
?>
<div class="content" id="news-digest" data-sources="<?=$h(json_encode(sps_digest_active_source_lines($s),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))?>">
<?php if($message): ?><p role="alert"><?=$h($message)?></p><?php endif; ?>
<input type="hidden" data-digest-csrf value="<?=$h($_SESSION['csrf'])?>">
<p id="digest-description"><?=$h($description)?> <strong>Материалов: <?=count($items)?></strong> · К обработке: <?=count($queues['pending'])?> · Исключено: <?=count($queues['excluded'])?></p>
<div class="digest-toolbar"><button type="button" id="digest-scan">Найти и подготовить новости</button> <label>Публикаций на источник <select id="digest-limit" aria-label="Публикаций на источник"><option value="5">5</option><option value="10" selected>10</option><option value="20">20</option><option value="50">50</option><option value="100">100</option><option value="all">Все полученные</option></select></label> <button type="button" id="digest-fetch">Загрузить без ИИ</button> <button type="button" id="digest-ai">Обработать накопленные</button> <button type="button" id="digest-stop" hidden>Остановить</button> <a href="module.php?module=news-digest&amp;act=cfg#digest-sorting">Настройки подбора</a></div>
<div role="status" id="digest-progress"></div>
<details id="digest-report-panel" hidden><summary>Отчет по источникам</summary><div id="digest-report" aria-live="polite"></div></details>
<p><a href="core.php?view=content_records">Редактор общего контента</a>. Проверка охватывает включённые источники и разделы; из Telegram только уже полученные записи. Если источник не сообщает даты, используется его порядок выдачи. «Все полученные» не означает весь исторический архив.</p>
<details class="digest-manual"<?=($message!=='' && ($_POST['action'] ?? '')==='manual-add')?' open':''?>><summary>Подготовить новость по ссылке или тексту</summary>
<form method="post" action="<?=$h(sps_admin_digest_url($filter))?>"><?=$csrf?>
<label>Ссылка на страницу (необязательно)<input type="url" name="manual_url" maxlength="2048" placeholder="https://..." value="<?=$h(is_string($_POST['manual_url'] ?? null)?$_POST['manual_url']:'')?>"></label>
<label>Текст источника (до 12 000 символов)<textarea name="manual_text" rows="6" maxlength="12000" placeholder="Вставьте текст, если сайт не открывается или источник не имеет ссылки."><?=$h(is_string($_POST['manual_text'] ?? null)?$_POST['manual_text']:'')?></textarea></label>
<label>Название исходного материала (необязательно)<input name="manual_title" maxlength="240" value="<?=$h(is_string($_POST['manual_title'] ?? null)?$_POST['manual_title']:'')?>"></label>
<label><input type="checkbox" name="manual_confirmed" value="1" required> Подтверждаю право передать этот материал подключенной модели.</label>
<p>При наличии текста используется он; иначе читается публичная HTTPS-страница. ИИ готовит проект, редактор проверяет и публикует его отдельно.</p>
<button type="submit" name="action" value="manual-add">Подготовить проект материала</button>
</form></details>

<div id="digest-results" data-filter="<?=$h($filter)?>" data-count="<?=count($items)?>">
<?php $pageNum=max(1,min(max(1,(int)ceil(count($items)/20)),(int)($_GET['page'] ?? 1)));
foreach(array_slice($items,($pageNum-1)*20,20,true) as $id=>$i):
    $transfer=$receipts[$id]??null;$aiReady=!$transfer&&sps_digest_draft_current($i,$s,$scoreProfile);
    $rawReady=!$transfer&&!isset($blocked[$id])&&sps_digest_source_ready($i,$s)&&in_array($filter,['pending','ready'],true); ?>
<article class="digest-entry"><h3><?php if($filter==='ready'&&$aiReady): ?><?=$h($i['draft']['title'])?><?php elseif ($i['url']!==''): ?><a href="<?=$h($i['url'])?>" target="_blank" rel="noopener"><?=$h($i['title'])?></a><?php else: ?><?=$h($i['title'])?><?php endif;?></h3>
<p><?=$h(strtoupper($i['kind'] ?? 'rss'))?> · <?=$h(parse_url($i['url'],PHP_URL_HOST))?> · <?=$h($i['date'])?></p>
<?php if($filter==='ready'&&$aiReady): ?><p><?=$h($i['draft']['summary'])?></p><?php endif; ?>
<?php if(($i['event_date']??'')!==''): ?><p>Дата из источника: <?=$h($i['event_date'])?> · <?=$h($i['event_status']??'')?></p><?php endif; ?>
<details><summary>Исходный материал</summary><?php if($i['url']!==''): ?><p><a href="<?=$h($i['url'])?>" target="_blank" rel="noopener"><?=$h($i['title'])?></a></p><?php endif; ?><p><?=$h($i['excerpt'])?></p></details>
<?php if($filter==='excluded'): ?><p class="comment"><?=$h($i['exclusion_reason'])?></p><?php endif; ?>
<?php if (($i['retrieval'] ?? '')==='crossref'): ?><p class="comment">Метаданные Crossref. <?=($i['source_text'] ?? '')!==''?'Доступна аннотация; полный текст не получен.':'Аннотация отсутствует; доступен заголовок.'?></p><?php endif; ?>
<?php if (!empty($i['source_changed_at'])): ?><p class="comment">Источник обновлен <?= $h(date('d.m.Y H:i',(int)$i['source_changed_at'])) ?>. При изменении содержания требуется новая оценка.</p><?php endif; ?>
<?php if($i['review']): ?>
<?php if (($i['review']['profile'] ?? '')!==$scoreProfile): ?><p class="comment">Прежняя оценка устарела. Требуется повторный тематический отбор.</p>
<?php else: ?><p><b>Оценка ИИ.</b> <?=$h($i['review']['summary'])?></p>
<?php foreach($i['review']['matches'] as $t=>$m): if(!isset($s['topics'][$t]))continue; ?><p><?=$h($s['topics'][$t]['name'])?> · <?=$h($m['score'])?>/100 · <?=$h($m['reason'])?><br><small>Подтверждение: <?=$h($m['evidence'] ?? '')?></small></p><?php endforeach; ?>
<?php foreach(($i['review']['excluded'] ?? []) as $t=>$reason): if(!isset($s['topics'][$t]))continue; ?><p class="comment"><?=$h($s['topics'][$t]['name'])?>: <?=$h($reason)?></p><?php endforeach; ?>
<?php endif; endif; ?>
<form method="post"><?=$csrf?><input type="hidden" name="id" value="<?=$h($id)?>">
<?php if(!$transfer): ?>
<?php if($i['dismissed']): ?><button name="action" value="return">Вернуть на рассмотрение</button><?php else: ?><button name="action" value="dismiss">Отложить</button><?php endif; ?>
<?php endif; ?>
</form>
<?php if($transfer): ?>
<?php if($transfer['entry_id']!==null): ?><p><a href="<?=$h('core.php?'.http_build_query(['view'=>'content_records','ctype'=>$transfer['type_key'],'entry_id'=>$transfer['entry_id']],'','&',PHP_QUERY_RFC3986))?>">Открыть материал в конструкторе</a> · <?=$h(cms_t('content_'.$transfer['state']))?></p>
<?php if(!hash_equals($transfer['evidence_sha256'],sps_digest_candidate_revision($i,'ai'))&&!hash_equals($transfer['evidence_sha256'],sps_digest_candidate_revision($i,'source'))): ?><p>Источник изменился после импорта; сохраненный материал не перезаписан.</p><?php endif; ?>
<?php else: ?><p>Материал удален; квитанция предотвращает повторный импорт.</p><?php endif; ?>
<?php elseif(($filter==='ready'&&$aiReady)||$rawReady): ?>
<?php if($aiReady): ?><details><summary>Черновик ИИ: <?=$h($i['draft']['title'])?></summary><p><?=$h($i['draft']['summary'])?></p><?php foreach($i['draft']['paragraphs'] as $paragraph): ?><p><?=$h($paragraph)?></p><?php endforeach; ?></details><?php endif; ?>
<?php if($importTypes): foreach(['ai'=>$aiReady&&$filter==='ready','source'=>$rawReady] as $mode=>$allowed): if(!$allowed)continue; ?>
<details>
<summary><?=$mode==='ai'?'Перенести подготовленный черновик':'Перенести исходные сведения без ИИ'?></summary>
<form method="post"><?=$csrf?><input type="hidden" name="id" value="<?=$h($id)?>">
<input type="hidden" name="transfer_mode" value="<?=$h($mode)?>"><input type="hidden" name="candidate_revision" value="<?=$h(sps_digest_candidate_revision($i,$mode))?>">
<label>Структура <select name="target" required><option value="">Выберите структуру</option>
<?php foreach($importTypes as $typeId=>$definition): ?><option value="<?=$h($typeId.':'.$definition['revision'])?>"><?=$h(cms_content_type_title($definition))?></option><?php endforeach; ?>
</select></label>
<details><summary>Сопоставление полей (необязательно)</summary>
<p>Укажите ключ поля выбранной структуры, затем = и ключ исходного значения: source_url, source_title, source_date, event_date, event_status, source_name, source_kind. Каждое сопоставление на отдельной строке. Типы проверяются ядром.</p>
<label>Сопоставления<textarea name="mapping" rows="3" placeholder="date=event_date"></textarea></label>
<?php foreach($importTypes as $typeId=>$definition): ?><details><summary><?=$h(cms_content_type_title($definition))?></summary><?php foreach($importFields[$typeId] as $key=>$field): if(!(int)$field['archived']): ?><p><code><?=$h($key)?></code> · <?=$h($field['title'])?> (<?=$h($field['field_type'])?>)</p><?php endif; endforeach; ?></details><?php endforeach; ?>
</details>
<?php if($importSets): ?><label>Каталоги / группы <select name="sets[]" multiple><?php foreach($importSets as $key=>$group): ?><option value="<?=$h($key)?>"><?=$h($group['title'])?></option><?php endforeach; ?></select></label><?php endif; ?>
<?php if($mode==='source'): ?><label>Язык исходных сведений <select name="source_locale">
<?php foreach(cms_languages() as $code=>$name): ?><option value="<?=$h($code)?>" <?=$code===cms_locale()?'selected':''?>><?=$h($name)?></option><?php endforeach; ?>
</select></label><label><input type="checkbox" name="rights_confirmed" value="1" required> Подтверждаю право использовать исходные сведения.</label><?php endif; ?>
<button name="action" value="core-import">Создать черновик в конструкторе</button>
</form></details>
<?php endforeach; else: ?><p>Создайте активную структуру в конструкторе.</p><?php endif; ?>
<?php elseif($filter==='excluded'): ?><p>Не предлагается к переносу.</p>
<?php elseif(!$i['dismissed']&&sps_digest_manual($i)): ?><form method="post"><?=$csrf?><input type="hidden" name="id" value="<?=$h($id)?>"><button name="action" value="manual-draft">Подготовить черновик ИИ</button></form>
<?php elseif(!sps_digest_ai_allowed($i,$s)): ?><p>Ссылка для ручного ознакомления. Нет действующего разрешения на обработку текста.</p>
<?php else: ?><p>Ожидает подготовки черновика.</p><?php endif; ?>
</article><?php endforeach; ?>
<?php if(!$items): ?><p>В этом списке пока нет материалов.</p><?php endif; ?>
<?php foreach ([-1=>'Назад',1=>'Дальше'] as $d=>$label): $next=$pageNum+$d;if($next>0&&$next<=ceil(count($items)/20)): ?><a href="?module=news-digest&amp;filter=<?=$h($filter)?>&amp;page=<?=$next?>"><?=$label?></a> <?php endif;endforeach; ?>
</div></div><script src="/modules/news-digest/admin.js?v=10" type="module"></script>
