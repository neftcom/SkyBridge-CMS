<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/storage/media-trash.php';
function sps_file_maintenance_nav(string $active): void {
    echo '<nav class="panel-subtabs" aria-label="Файлы сайта">';
    foreach (['index'=>'Файлы','audit'=>'Связи и дубли','trash'=>'Корзина'] as $act=>$label)
        echo '<a href="files.php'.($act==='index'?'':'?act='.$act).'"'.($active===$act?' aria-current="page"':'').'>'.$label.'</a>';
    echo '</nav>';
}
function sps_file_audit_view(): void {
    require_once DR.'/system/content-backup.php';
    $gate=sps_backup_lock(true);
    try {$report=sps_usage_report(DR);}
    finally {fclose($gate);}
    echo '<h2>Связи и дубли</h2><p>Файлов: '.$report['files'].' · Объем: '.sps_panel_h(convert_size($report['bytes']))
        .' · Найдены ссылки: '.$report['referenced'].' · Без найденных ссылок: '.count($report['candidates'])
        .' · Групп дублей: '.count($report['duplicates']).' · Возможных отсутствующих файлов: '.count($report['missing']).'</p>';
    echo '<p>Проверяются текущие материалы, скрытые записи, настройки, история и черновики. Внешние закладки и динамические ссылки могут не обнаруживаться. Ничего не удаляется автоматически.</p>';
    if ($report['errors']) {
        echo '<p role="alert">Проверка неполная. Нельзя считать список кандидатов полным.</p><ul>';
        foreach($report['errors'] as $error) echo '<li>'.sps_panel_h($error).'</li>';
        echo '</ul>';
    }
    echo '<details open><summary>Файлы без найденных ссылок ('.count($report['candidates']).')</summary><ul>';
    foreach($report['candidates'] as $relative) {
        $folder=dirname($relative);$url='files.php?dir='.rawurlencode('../data/media'.($folder==='.'?'':'/'.$folder));
        echo '<li><a href="'.sps_panel_h($url).'">'.sps_panel_h($relative).'</a></li>';
    }
    echo '</ul></details><details><summary>Ссылки на отсутствующие файлы</summary>';
    echo '<p>Проверяйте источник перед исправлением: учитываются также исторические версии и черновики.</p><dl>';
    foreach($report['missing'] as $relative=>$sources) {
        echo '<dt>'.sps_panel_h($relative).'</dt>';
        foreach($sources as $source) echo '<dd>'.sps_panel_h($source).'</dd>';
    }
    echo '</dl></details><details><summary>Дубли по SHA-256</summary>';
    foreach($report['duplicates'] as $duplicate) {
        echo '<p>'.sps_panel_h(convert_size($duplicate['bytes'])).' · '.count($duplicate['files']).' одинаковых файла</p><ul>';
        foreach($duplicate['files'] as $relative) echo '<li>'.sps_panel_h($relative).'</li>';
        echo '</ul>';
    }
    echo '</details><details><summary>Используемые файлы и источники ссылок</summary><dl>';
    foreach($report['references'] as $relative=>$sources) if ($sources) {
        echo '<dt>'.sps_panel_h($relative).'</dt>';
        foreach($sources as $source) echo '<dd>'.sps_panel_h($source).'</dd>';
    }
    echo '</dl></details>';
}
function sps_file_trash_view(): void {
    $result=sps_trash_entries();
    echo '<h2>Корзина</h2><p>Объекты сохраняются по исходному пути. При восстановлении существующие файлы не перезаписываются. Автоматического удаления нет.</p>';
    if (!$result['entries']) echo '<p>Корзина пуста.</p>';
    if ($result['errors']) echo '<p role="alert">Неполных записей: '.count($result['errors']).'. Требуется проверка хранилища.</p>';
    echo '<table class="tables"><thead><tr><th>Исходный путь</th><th>Тип</th><th>Перемещено</th><th>Действие</th></tr></thead><tbody>';
    foreach($result['entries'] as $entry) echo '<tr><td>'.sps_panel_h($entry['relative']).'</td><td>'
        .($entry['type']==='directory'?'Папка':'Файл').'</td><td>'.sps_panel_h(date('d.m.Y H:i',$entry['removed'])).'</td><td>'
        .sps_admin_button('files.php',['act'=>'trash_restore','trash_id'=>$entry['id']],'Восстановить',true).'</td></tr>';
    echo '</tbody></table>';
}
