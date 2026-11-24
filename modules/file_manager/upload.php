<?php
require('../../system/global.dat');
if ($status !== 'admin') { http_response_code(403); exit; }
sps_admin_post();
require_once DR.'/system/media-upload.php';
$folder = $_POST['act'] ?? 'files';
$dir = DR.'/files'.($folder === 'files' ? '' : '/'.$folder);
$limit = (int)Module::info('file_manager')['file_size'] * 1000000;
if (!$_FILES || array_sum(array_column($_FILES, 'size')) > $limit) {
    http_response_code(400); exit('Проверьте размер выбранных файлов.');
}
foreach ($_FILES as $file) {
    if ($file['error'] !== UPLOAD_ERR_OK || !sps_store_upload($dir, $file['name'], $file['tmp_name'])) {
        http_response_code(422); exit('Файл не сохранен. Проверьте имя, тип и наличие файла с таким именем.');
    }
}
echo 'Загрузка завершена.';
