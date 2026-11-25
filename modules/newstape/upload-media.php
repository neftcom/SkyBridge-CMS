<?php
require dirname(__DIR__,2).'/system/global.dat';
require_once DR.'/system/media-upload.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function news_upload_reply($code,$body) {
    http_response_code($code);
    echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
Module::guardHttp(__FILE__,$status,static fn($code)=>news_upload_reply($code,['error'=>$code===403?'Требуется вход в панель управления.':'Отправьте файл методом POST.']));
sps_media_check_request_size();
sps_admin_post();
$kind=$_POST['kind'] ?? '';
$newsId=$_POST['news_id'] ?? '';
$file=$_FILES['file'] ?? [];
if (!System::validPath($newsId) || strlen($newsId)>180) {
    news_upload_reply(422,['error'=>'Укажите корректный ID новости перед загрузкой файла.']);
}
if (!in_array($kind,['image','file'],true) || ($file['error'] ?? null)!==UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
    news_upload_reply(422,['error'=>'Файл не получен. Проверьте размер и повторите загрузку.']);
}
[$limit]=sps_media_limits();
if ($limit && $file['size']>$limit) news_upload_reply(413,['error'=>'Файл превышает предел загрузки.']);
$name=basename(str_replace('\\','/',$file['name']));
$ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
if (!sps_media_type_matches($ext,$file['tmp_name'])) news_upload_reply(422,['error'=>'Неподдерживаемый тип файла.']);
if ($kind==='image' && (!in_array($ext,['png','jpg','jpeg','webp','gif'],true) || !getimagesize($file['tmp_name']))) {
    news_upload_reply(422,['error'=>'Выберите изображение JPEG, PNG, WebP или GIF.']);
}
$dir=sps_media_root().'/news';
$lock=fopen(sps_data_root().'/modules/newstape/media.lock','c');
if (!$lock || !flock($lock,LOCK_EX)) news_upload_reply(503,['error'=>'Папка занята. Повторите загрузку.']);
if (is_link($dir) || (!is_dir($dir) && !mkdir($dir,0755) && !is_dir($dir))) news_upload_reply(500,['error'=>'Не удалось открыть папку новостей.']);
$digest=hash_file('sha256',$file['tmp_name']);
$prefix='news_'.$newsId;
$extensions=['pdf','jpg','jpeg','png','webp','gif','zip','txt'];
// One sequence covers every attachment and image of the news, regardless of extension.
// The section lock keeps concurrent uploads from claiming the same sequence number.
for ($index=1;$index<=9999;$index++) {
    $suffix=$index===1?'':'_'.$index;
    $candidate=$prefix.$suffix.'.'.$ext;
    $path=$dir.'/'.$candidate;
    $occupied=false;
    foreach ($extensions as $usedExt) {
        $used=$dir.'/'.$prefix.$suffix.'.'.$usedExt;
        if (is_link($used) || file_exists($used)) {$occupied=true;break;}
    }
    if (!is_link($path) && is_file($path) && hash_file('sha256',$path)===$digest) {
        news_upload_reply(200,['path'=>'/files/news/'.rawurlencode($candidate),'name'=>$name]);
    }
    if ($occupied) continue;
    if (sps_store_upload($dir,$candidate,$file['tmp_name'])) {
        news_upload_reply(201,['path'=>'/files/news/'.rawurlencode($candidate),'name'=>$name]);
    }
    news_upload_reply(422,['error'=>'Не удалось сохранить файл. Проверьте его тип, расширение и доступ к папке.']);
}
news_upload_reply(422,['error'=>'Достигнут предел числа файлов для этой новости.']);
