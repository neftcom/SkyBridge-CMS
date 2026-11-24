<?php
require('../../system/global.dat');
Module::guardHttp(__FILE__,$status);
if ($status !== 'admin') { http_response_code(403); exit; }
require_once DR.'/system/media-upload.php';
sps_media_check_request_size();
sps_admin_post();
$folder = $_POST['act'] ?? 'files';
$dir = DR.'/files'.($folder === 'files' ? '' : '/'.$folder);
[, $limit] = sps_media_limits();
if (!$_FILES || ($limit && array_sum(array_column($_FILES, 'size')) > $limit)) {
    http_response_code(400); exit('Проверьте размер выбранных файлов.');
}
foreach ($_FILES as $file) {
    if ($file['error'] !== UPLOAD_ERR_OK || !sps_store_upload($dir, $file['name'], $file['tmp_name'])) {
        http_response_code(422); exit('Файл не сохранен. Проверьте имя, тип и наличие файла с таким именем.');
    }
}
echo 'Загрузка завершена.';
