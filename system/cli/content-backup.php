<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__, 2));
require DR.'/system/content-backup.php';
try {
    $timezone=json_decode(file_get_contents(DR.'/data/cfg/config.dat'),true)['timeZone'] ?? 'default';
    if ($timezone!=='default') date_default_timezone_set($timezone);
    $cmd=$argv[1] ?? 'daily';
    if ($cmd==='daily' || $cmd==='create') {echo sps_backup_create($cmd==='create'),PHP_EOL;exit;}
    if ($cmd!=='restore' || count($argv)!==4) throw new RuntimeException('content-backup.php daily | create | restore <архив.zip> <новый приватный каталог>');
    $parent=realpath(dirname($argv[3]));$name=basename($argv[3]);
    if (!$parent || in_array($name,['.','..'],true) || file_exists($argv[3]) || is_link($argv[3])
        || $parent===DR || str_starts_with($parent,DR.'/')) throw new RuntimeException('Укажите новый каталог вне работающего сайта.');
    sps_backup_unpack($argv[2],$parent.'/'.$name);
    echo 'Файлы восстановлены и проверены.',PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
