<?php
require '../system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/content-backup.php';
try {
    $day=sps_backup_day($_GET['day'] ?? '');$stream=@fopen(sps_private_area('backups').'/'.$day.'.zip','rb');
    if (!$stream) throw new RuntimeException();
} catch(Throwable $e) {http_response_code(404);exit;}
session_write_close();
while (ob_get_level()) ob_end_clean();
header('Content-Type: application/zip');header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');header('Content-Disposition: attachment; filename="sps-'.$day.'.zip"');
fpassthru($stream);fclose($stream);
