<?php
require dirname(__DIR__,2).'/system/global.dat';
require_once DR.'/system/editor-media.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function sps_editor_upload_reply(int $code,array $data): never {
    http_response_code($code);
    echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
Module::guardHttp(__FILE__,$status,static fn($code)=>sps_editor_upload_reply($code,['error'=>'Загрузка недоступна.']));
sps_media_check_request_size();
sps_admin_post();
session_write_close();
$scope=$_POST['scope'] ?? null;$kind=$_POST['kind'] ?? null;$file=$_FILES['file'] ?? [];
if (!sps_editor_media_scope($scope) || !is_string($kind) || !in_array($kind,['image','file'],true))
    sps_editor_upload_reply(422,['error'=>'Неизвестный раздел или тип загрузки.']);
if (($file['error'] ?? null)!==UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name']))
    sps_editor_upload_reply(422,['error'=>'Файл не получен. Проверьте его размер.']);
[$limit]=sps_media_limits();
if ($limit && filesize($file['tmp_name'])>$limit) sps_editor_upload_reply(413,['error'=>'Файл превышает предел загрузки.']);
try {
    $type=sps_editor_media_type($file['tmp_name'],$kind);
    if (!$type) sps_editor_upload_reply(422,['error'=>'Неподдерживаемый тип или поврежденное изображение.']);
    $digest=hash_file('sha256',$file['tmp_name']);
    if (!is_string($digest)) throw new RuntimeException('Не удалось прочитать файл.');
    $dir=sps_editor_media_directory($scope);$name=sps_editor_media_name($digest,$type['ext']);
    $lockPath=sps_data_path('modules/site-editor/media.lock');
    if (is_link($lockPath) || !($lock=fopen($lockPath,'c')) || !flock($lock,LOCK_EX))
        sps_editor_upload_reply(503,['error'=>'Хранилище временно занято.']);
    try {
        $exists=sps_editor_media_existing($dir.'/'.$name,$digest);
        if (!$exists && !sps_store_upload($dir,$name,$file['tmp_name']))
            throw new RuntimeException('Не удалось сохранить файл.');
    } finally {fclose($lock);}
    $label=is_string($file['name'] ?? null)?basename(str_replace('\\','/',$file['name'])):$name;
    sps_editor_upload_reply($exists?200:201,['path'=>'/files/editor/'.$scope.'/'.$name,'name'=>$label,'mime'=>$type['mime'],'bytes'=>filesize($dir.'/'.$name)]);
} catch(Throwable $error) {
    error_log('SPS: editor upload failed');
    sps_editor_upload_reply(422,['error'=>'Не удалось сохранить файл. Проверьте тип, размер и доступность хранилища.']);
}
