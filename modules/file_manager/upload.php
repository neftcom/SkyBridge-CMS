<?php
require('../../system/global.dat');
Module::guardHttp(__FILE__,$status);
if ($status !== 'admin') { http_response_code(403); exit; }
require_once DR.'/system/media-upload.php';
sps_media_check_request_size();
sps_admin_post();
if (isset($_POST['resume'])) {
    require_once DR.'/system/media-scope.php';
    require_once DR.'/system/media-resume.php';
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
    try {$result=sps_resume_receive($_POST,$_FILES['chunk'] ?? []);}
    catch (Throwable $e) {
        $known=$e instanceof DomainException || $e instanceof InvalidArgumentException;
        http_response_code($e instanceof DomainException?409:($known?422:500));
        $result=['error'=>$known?$e->getMessage():'Загрузка временно недоступна.'];
    }
    echo json_encode($result,JSON_UNESCAPED_UNICODE);exit;
}
$folder = $_POST['act'] ?? 'files';
if (!is_string($folder)) {http_response_code(422);exit;}
$dir=sps_media_root().($folder==='files'?'':'/'.$folder);
if (!sps_media_upload_directory($dir)) {http_response_code(422);exit('Папка недоступна.');}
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
