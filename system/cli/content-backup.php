<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__, 2));
require_once DR.'/system/storage/paths.php';
sps_storage_assert_layout();
require DR.'/system/content-backup.php';
try {
    $timezone=json_decode(file_get_contents(sps_data_root().'/config/config.dat'),true)['timeZone'] ?? 'default';
    if ($timezone!=='default') date_default_timezone_set($timezone);
    $cmd=$argv[1] ?? 'daily';
    if ($cmd==='daily' && count($argv)<=2) {echo sps_backup_daily() ?? 'Автоматическое копирование отключено.',PHP_EOL;exit;}
    if ($cmd==='create' && count($argv)<=3) {
        $include=isset($argv[2])?sps_backup_selection(explode(',',$argv[2])):sps_backup_policy()['include'];
        echo sps_backup_create(true,$include),PHP_EOL;exit;
    }
    if ($cmd==='verify' && count($argv)===3) {
        $manifest=sps_backup_verify_archive($argv[2]);
        echo 'Копия проверена: '.count($manifest['files']).' элементов описи.',PHP_EOL;exit;
    }
    if ($cmd!=='restore' || count($argv)!==4 || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$/D',$argv[3])) throw new RuntimeException('content-backup.php daily | create [articles,images,files,trash] | verify <архив.zip> | restore <архив.zip> <имя новой папки>');
    $parent=sps_private_mkdir(sps_data_path('temp/restore'));$name=$argv[3];
    if (file_exists($parent.'/'.$name) || is_link($parent.'/'.$name)) throw new RuntimeException('Выберите новое имя каталога восстановления.');
    sps_backup_unpack($argv[2],$parent.'/'.$name);
    echo 'Файлы восстановлены и проверены: '.$parent.'/'.$name,PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
