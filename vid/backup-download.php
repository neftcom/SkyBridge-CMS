<?php
require '../system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
$method=$_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method,['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);exit;}
require_once DR.'/system/content-backup.php';
require_once DR.'/system/storage/file-transport.php';
try {$day=sps_backup_id($_GET['day'] ?? '');$path=sps_data_path('backups/'.$day.'.zip');}
catch(Throwable $e) {http_response_code(404);exit;}
session_write_close();
while (ob_get_level()) ob_end_clean();
if (!cms_file_http_serve_regular($path,['Content-Type'=>'application/zip','Cache-Control'=>'private, no-store',
    'X-Content-Type-Options'=>'nosniff','Content-Disposition'=>cms_file_http_disposition('attachment','sps-'.$day.'.zip')],$method)) http_response_code(404);
