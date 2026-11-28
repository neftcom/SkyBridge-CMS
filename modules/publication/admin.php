<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
$kind=$MODULE ?? 'publication';
if (in_array($kind,['newstape','jobs','scientific','events'],true)) {
    require_once __DIR__.'/admin-editor.php';
    sps_admin_publication_screen($kind,$act,$selectedRow ?? null);
    return;
}
if ($kind!=='publication') {http_response_code(404);exit;}
// The settings editor does not need the public layout, covers or page views.
try {
    require_once __DIR__.'/output-admin.php';
    require_once __DIR__.'/catalog.php';
} catch (Throwable $e) {
    http_response_code(503);
    error_log('SPS: publication settings bootstrap failed: '.get_class($e));
    echo '<section class="content"><p role="alert">Не удалось загрузить модуль публикаций. Проверьте комплект файлов сайта. Сохраненные данные не изменены.</p></section>';
    return;
}
// Older open forms must not overwrite newly saved output settings.
if ($act==='showcase') {
    http_response_code(409);
    echo '<p role="alert">Форма витрины обновлена. Откройте новые настройки.</p>';
}
sps_publication_admin_screen($act);
