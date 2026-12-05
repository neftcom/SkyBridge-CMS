<?php
if (($status??'')!=='admin'||!defined('DR')) {http_response_code(403);exit;}
require_once __DIR__.'/monitor.php';
$h='cms_h';$notice='';$error=false;$secure=sps_admin_transport_allowed(HTTPS,$_SERVER);
try {
    if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
        sps_admin_post();
        if (!$secure) throw new DomainException('Откройте панель управления по HTTPS.');
        if (($_POST['action']??null)==='save') cms_diag_save_scope($_POST,'monitor');
        elseif (($_POST['action']??null)==='run') cms_diag_run(true);
        else throw new InvalidArgumentException('Unknown diagnostic action.');
        header('Location: core.php?view=diagnostics&saved=1',true,303);exit;
    }
    if (isset($_GET['saved'])) $notice=cms_t('saved');
} catch(Throwable $e) {
    if (($_SERVER['REQUEST_METHOD']??'')==='POST') http_response_code($e instanceof InvalidArgumentException?422:($e instanceof DomainException?409:503));
    $error=true;$notice='Не удалось выполнить операцию диагностики.';
}
$cfg=null;$ids=[];$report=null;$page=1;$pages=1;
try {
    $cfg=cms_diag_settings();$ids=cms_diag_history_ids();
    $pages=max(1,(int)ceil(count($ids)/20));
    $page=min($pages,max(1,filter_var($_GET['p']??1,FILTER_VALIDATE_INT)?:1));
    $id=$_GET['snapshot']??($ids[0]??null);
    if ($id!==null) $report=cms_diag_snapshot($id);
} catch(Throwable $e) {$error=true;$notice='Часть данных диагностики недоступна.';}
$labels=[
    'php_version'=>'Версия PHP','sqlite_version'=>'Версия SQLite','disk_free_percent'=>'Свободное место на разделе данных, %',
    'host_load_1m'=>'Нагрузка окружения за 1 минуту (load average)','host_memory_used_percent'=>'Память окружения, использовано, %',
    'db_private_mode'=>'Закрытые права файла БД','db_quick_check'=>'Быстрая проверка SQLite (quick_check)',
    'db_full_check'=>cms_t('db_check_full'),'db_foreign_keys'=>cms_t('db_check_relations'),'db_schema'=>cms_t('schema_status'),'db_version'=>cms_t('schema_installed'),'db_optimization'=>cms_t('db_optimization_last'),
    'db_bytes'=>cms_t('db_size_bytes'),'db_reusable_bytes'=>cms_t('db_reusable_bytes'),
    'data_guard_present'=>'Наличие файла защиты data/.htaccess (не HTTP-проверка)',
    'php_display_errors'=>'Вывод ошибок PHP в веб-ответ','php_error_sample'=>'Категории в последних 64 КиБ доступного журнала PHP (не счетчик за период)',
    'backup_age_hours'=>'Возраст последнего архива по времени файла, часы (не проверка содержимого)',
    'module_manifest_errors'=>'Ошибки обнаружения манифестов','advisory_feed'=>'Сверка с актуальными бюллетенями CVE',
    'http_probe'=>'Внешние проверки HTTP и защиты каталогов','backup_integrity'=>'Проверка содержимого архивов',
    'source_integrity'=>'Сверка файлов с доверенной контрольной описью','previous_snapshot'=>'Чтение предыдущего снимка',
    'php_syntax'=>cms_mt('diagnostics','php_syntax'),'js_syntax'=>cms_mt('diagnostics','js_syntax'),
    'browser_source_candidates'=>cms_mt('diagnostics','browser_candidates'),'http_csp'=>cms_mt('diagnostics','http_csp'),
    'browser_trusted_types'=>cms_mt('diagnostics','browser_trusted_types')
];
$states=['ok'=>'Проверено / показатель получен','warning'=>'Внимание','error'=>'Ошибка','unavailable'=>'Не проверено / недоступно'];
$valueText=static function(string $key,$v): string {
    if ($v===null) return '—';
    if (is_bool($v)) return cms_t($v?'yes':'no');
    if ($key==='db_optimization'&&is_int($v)) return gmdate('Y-m-d H:i:s',$v).' UTC';
    if ($key==='source_integrity'&&($counts=cms_diag_source_counts($v))!==null)
        return 'Проверено: '.$counts['checked'].'; изменено: '.$counts['changed'].'; отсутствует: '.$counts['missing'].'; лишних: '.$counts['unexpected'].'; не прочитано: '.$counts['unreadable'];
    if ($key==='php_error_sample'&&is_array($v)) {
        $parts=[];foreach(['fatal'=>'Критические','warning'=>'Предупреждения','notice'=>'Уведомления','deprecated'=>'Устаревшие вызовы'] as $id=>$label)
            if (is_int($v[$id]??null)) $parts[]=$label.': '.$v[$id];
        return implode('; ',$parts);
    }
    if (in_array($key,['php_syntax','js_syntax'],true)&&is_array($v))
        return sprintf(cms_mt('diagnostics','syntax_counts'),(int)($v['checked']??0),(int)($v['total']??0),count($v['failed']??[]),count($v['unavailable']??[]));
    if ($key==='browser_source_candidates'&&is_array($v))
        return sprintf(cms_mt('diagnostics','browser_counts'),(int)($v['scanned']??0),count($v['files']??[]),count($v['unreadable']??[]));
    if ($key==='advisory_feed') return 'См. бюллетени ниже';
    return is_scalar($v)?(string)$v:'—';
};
?>
<section class="content">
<?php if($notice!==''): ?><p role="<?=$error?'alert':'status'?>"><?=$h($notice)?></p><?php endif; ?>
<p>Локальные проверки работают без ИИ. Состояние «не проверено» не означает отсутствие ошибок или уязвимостей. Показатели CLI и веб-сервера могут отличаться, а данные ОС на общем хостинге не обязательно относятся к выделенным ресурсам сайта.</p>
<?php if($cfg!==null): ?>
<details<?=!$cfg['enabled']?' open':''?>><summary>Настройки мониторинга</summary>
<form method="post" class="settings-fields" action="core.php?view=diagnostics">
<?=sps_admin_csrf_input()?><input type="hidden" name="revision" value="<?=$h($cfg['revision'])?>">
<label><input type="checkbox" name="enabled" value="1" <?=$cfg['enabled']?'checked':''?>> Автоматический мониторинг (требуется планировщик хостинга)</label>
<label>Интервал, минут <input type="number" name="interval" min="1" required value="<?=$h($cfg['interval'])?>"></label>
<label><input type="checkbox" name="ai" value="1" <?=$cfg['ai']?'checked':''?>> Анализировать изменения с помощью подключенного ИИ</label>
<label><input type="checkbox" name="nvd" value="1" <?=$cfg['nvd']?'checked':''?>> Сверять версии PHP и SQLite с базой CVE NIST NVD</label>
<label><input type="checkbox" name="source" value="1" <?=$cfg['source']?'checked':''?>> Сверять файлы программы с доверенной описью</label>
<label><input type="checkbox" name="backup" value="1" <?=$cfg['backup']?'checked':''?>> Проверять содержимое последнего архива (может занять время)</label>
<p>Опись устанавливается владельцем через CLI из отдельно проверенного манифеста поставки. Нет описи — нет результата проверки.</p>
<p>NVD получает только названия компонентов и номера версий (и обычные сетевые метаданные). Результат по каждой версии кэшируется до суток, при сбое повтор через час. Совпадения требуют проверки применимости с учетом исправлений дистрибутива. Первая страница до 50 идентификаторов на компонент; общее число и неполное покрытие показаны явно. Не является полным сканированием сервера.</p>
<p>ИИ получает только сводные показатели. Для передачи необходимо разрешение diagnostics/health-analysis в разделе ИИ. Исходные журналы, ключи и данные пользователей не передаются. Анализ не выполняет исправления.</p>
<button name="action" value="save"<?=$secure?'':' disabled'?>>Сохранить</button>
</form></details>
<form method="post" action="core.php?view=diagnostics"><?=sps_admin_csrf_input()?><button name="action" value="run"<?=$secure?'':' disabled'?>><?=cms_h(cms_t('settings_check'))?></button></form>
<?php endif; ?>
<p>Для автоматической проверки настройте на хостинге запуск <code>php system/cli/diagnostics.php</code> от пользователя сайта, например каждую минуту. Интервал и отключение учитывает сама CMS; переключатель не устанавливает cron.</p>
<p><?=cms_h(cms_mt('diagnostics','source_checks_help'))?> <code>php system/cli/diagnostics.php source-checks</code></p>
<?php if($report!==null): ?>
<p><a href="core.php?view=diagnostics&amp;diagnostic_export=<?=$h($id)?>"><?=cms_h(cms_mt('diagnostics','export_report'))?></a></p>
<?php $totals=cms_diag_status_counts(array_intersect_key($report['facts'],$labels)+array_fill_keys(array_keys($labels),['status'=>'unavailable'])); ?>
<div class="core-grid"><?php foreach($totals as $state=>$count): ?><p><strong><?=$h($count)?></strong> · <?=$h($states[$state])?></p><?php endforeach; ?></div>
<h3>Снимок: <?=$h(gmdate('Y-m-d H:i:s',$report['checked_at']))?> UTC · <?=$h($report['scope'])?></h3>
<table><thead><tr><th>Проверка</th><th>Состояние</th><th>Показатель</th></tr></thead><tbody>
<?php foreach($labels as $key=>$label): $row=$report['facts'][$key]??['status'=>'unavailable','value'=>null];$v=$row['value']??null; ?>
<tr><td><?=$h($label)?></td><td><?=$h($states[$row['status']]??'Не проверено')?></td><td><?=$h($valueText($key,$v))?></td></tr>
<?php endforeach; ?>
</tbody></table>
<?php foreach(['php_syntax','js_syntax'] as $syntax): $v=$report['facts'][$syntax]['value']??null;if(!is_array($v))continue; ?>
<?php foreach(['failed','unavailable'] as $state): if(empty($v[$state])||!is_array($v[$state]))continue; ?>
<details><summary><?=$h($labels[$syntax])?> · <?=$h($states[$state==='failed'?'error':'unavailable'])?> (<?=count($v[$state])?>)</summary><ul>
<?php foreach($v[$state] as $path): if(is_string($path)): ?><li><?=$h($path)?></li><?php endif;endforeach; ?>
</ul></details><?php endforeach;endforeach; ?>
<?php $candidates=$report['facts']['browser_source_candidates']['value']['files']??[];if(is_array($candidates)&&$candidates): ?>
<details><summary><?=cms_h(cms_mt('diagnostics','browser_candidates'))?> (<?=count($candidates)?>)</summary><table><tbody>
<?php foreach($candidates as $path=>$counts): ?><tr><td><?=$h($path)?></td><td><?=$h(json_encode($counts,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))?></td></tr><?php endforeach; ?>
</tbody></table></details><?php endif; ?>
<?php $source=$report['facts']['source_integrity']['value']??null;
if (cms_diag_source_counts($source)!==null): ?>
<?php foreach(['changed'=>'Измененные файлы','missing'=>'Отсутствующие файлы','unexpected'=>'Лишние файлы','unreadable'=>'Недоступные файлы'] as $key=>$label): if (!$source[$key]) continue; ?>
<details><summary><?=$h($label)?> (<?=count($source[$key])?>)</summary><ul>
<?php foreach($source[$key] as $path): if (is_string($path)): ?><li><?=$h($path)?></li><?php endif; endforeach; ?>
</ul></details><?php endforeach; endif; ?>
<?php $advisories=cms_diag_nvd_public($report['facts']['advisory_feed']['value']??null);
if ($advisories): ?>
<h3>Бюллетени NVD: возможные совпадения</h3>
<?php foreach($advisories as $component=>$item): ?>
<p><strong><?=$h($component)?> <?=$h($item['version']??'—')?></strong>:
<?=$h($item['total']===null?'Не удалось проверить':('Совпадений: '.$item['total']))?><?=$item['state']==='partial'?' (неполный список)':''?>.</p>
<?php foreach($item['ids'] as $cve): ?>
<a href="https://nvd.nist.gov/vuln/detail/<?=$h($cve)?>" target="_blank" rel="noopener noreferrer"><?=$h($cve)?></a>
<?php endforeach; ?>
<?php endforeach; ?>
<p>Источник: NIST National Vulnerability Database. NVD не подтверждает наличие уязвимости в конкретной установке.</p>
<?php endif; ?>
<h3>Анализ ИИ</h3>
<?php $aiLabels=['disabled'=>'Выключен','unchanged'=>'Нет значимых изменений; повторный запрос не отправлен','not-authorized'=>'Нет действующего разрешения','failed'=>'Анализ не получен','ok'=>'Получено заключение']; ?>
<p><?=$h($aiLabels[$report['ai_status']]??'Неизвестно')?></p>
<?php if(is_string($report['ai_summary']??null)): ?><p style="white-space:pre-wrap"><?=$h($report['ai_summary'])?></p><?php endif; ?>
<?php if($report['ai_status']==='unchanged'): ?><p>Предыдущее заключение доступно в истории.</p><?php endif; ?>
<?php endif; ?>
<h3>История проверок (<?=count($ids)?>)</h3>
<?php foreach(array_slice($ids,($page-1)*20,20) as $item): ?>
<p><a href="core.php?view=diagnostics&amp;p=<?=$page?>&amp;snapshot=<?=$h($item)?>" <?=($id??null)===$item?'aria-current="page"':''?>><?=$h(substr($item,0,4).'-'.substr($item,4,2).'-'.substr($item,6,2).' '.substr($item,8,2).':'.substr($item,10,2).':'.substr($item,12,2).' UTC · '.substr($item,15))?></a></p>
<?php endforeach; ?>
<?php if($page>1): ?><a href="core.php?view=diagnostics&amp;p=<?=$page-1?>">Назад</a><?php endif; ?>
<?php if($page<$pages): ?><a href="core.php?view=diagnostics&amp;p=<?=$page+1?>">Далее</a><?php endif; ?>
</section>
