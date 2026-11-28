<?php
require '../system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
$method=$_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method,['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);exit;}
require_once DR.'/system/content-backup.php';
try {
    $day=sps_backup_id($_GET['day'] ?? '');$path=sps_data_path('backups/'.$day.'.zip');
    if (!is_file($path) || is_link($path)||realpath($path)!==$path||!($stream=@fopen($path,'rb'))) throw new RuntimeException();
    $stat=fstat($stream);
    if (!$stat || ($stat['mode']&0170000)!==0100000) {fclose($stream);throw new RuntimeException();}
} catch(Throwable $e) {http_response_code(404);exit;}
session_write_close();
while (ob_get_level()) ob_end_clean();
header('Content-Type: application/zip');header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');header('Content-Disposition: attachment; filename="sps-'.$day.'.zip"');
header('Content-Length: '.$stat['size']);
try {if ($method==='GET') fpassthru($stream);} finally {fclose($stream);}
