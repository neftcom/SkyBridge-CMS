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
$folder=$_POST['act'] ?? 'files';
if (!is_string($folder)) {http_response_code(422);exit;}
$dir=sps_media_root().($folder==='files'?'':'/'.$folder);
if (!sps_media_upload_directory($dir)) {http_response_code(422);exit('Папка недоступна.');}
try {
    $rows=[];
    foreach ($_FILES as $batch) foreach (sps_media_upload_rows($batch) as $row) $rows[]=$row;
    $normalized=['name'=>[],'size'=>[],'error'=>[],'tmp_name'=>[]];
    foreach ($rows as $row) foreach ($normalized as $key=>&$values) $values[]=$row[$key];
    unset($values);
    $results=sps_media_store_batch($dir,$normalized);
    $failed=count(array_filter($results,static fn($entry)=>!$entry['saved']));
    if ($failed) http_response_code(422);
    header('Content-Type: text/plain; charset=utf-8');
    foreach ($results as $entry) echo $entry['name'].' — '.$entry['message']."\n";
} catch (InvalidArgumentException $error) {http_response_code(422);echo $error->getMessage();}
