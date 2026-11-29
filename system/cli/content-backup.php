<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__, 2));
require_once DR.'/system/storage/paths.php';
sps_storage_assert_layout();
require DR.'/system/content-backup.php';
try {
    $cmd=$argv[1] ?? 'daily';
    // Before a schema upgrade, ordinary runtime configuration may be
    // unavailable. Full backup and archive verification need no policy read.
    if ($cmd==='create-full'&&count($argv)===3&&$argv[2]==='--offline') {
        require_once DR.'/system/core/db.php';
        if (!cms_db_exists()) throw new RuntimeException('Initialize the site first.');
        date_default_timezone_set('UTC');
        echo sps_backup_create(true,array_keys(sps_backup_categories())),PHP_EOL;exit;
    }
    if (in_array($cmd,['restore-full','merge-plan','merge-stage','verify-stage'],true)) {
        require_once DR.'/system/core/backup-recovery.php';
        $n=count($argv);
        if ($cmd==='verify-stage'&&$n===3) $result=cms_recovery_verify_stage($argv[2]);
        elseif ($cmd==='restore-full'&&$n===4) $result=cms_recovery_stage_full($argv[2],$argv[3]);
        elseif ($cmd==='merge-plan'&&$n===5&&$argv[4]==='--same-site') $result=cms_recovery_selection($argv[2],$argv[3]);
        elseif ($cmd==='merge-stage'&&$n===7&&$argv[6]==='--same-site') $result=cms_recovery_selection($argv[2],$argv[3],$argv[5],$argv[4]);
        else throw new InvalidArgumentException('verify-stage NAME | restore-full ARCHIVE_ID NAME | merge-plan BASE_ID SELECTION_ID --same-site | merge-stage BASE_ID SELECTION_ID PLAN_ID NAME --same-site');
        echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),PHP_EOL;exit;
    }
    if (!in_array($cmd,['verify','restore'],true)) {
        $timezone=sps_storage_json_read(sps_data_path('config/config.dat'))['timeZone']??'default';
        if ($timezone!=='default') date_default_timezone_set($timezone);
    }
    if ($cmd==='daily' && count($argv)<=2) {echo sps_backup_daily() ?? 'Автоматическое копирование отключено.',PHP_EOL;exit;}
    if ($cmd==='catalog' && count($argv)===2) {
        require_once DR.'/system/core/backup-selection.php';
        if (!cms_db_exists()) throw new RuntimeException('Initialize the site first.');
        echo json_encode(cms_backup_catalog(cms_db()),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),PHP_EOL;exit;
    }
    if ($cmd==='select' && count($argv)>2) {
        echo sps_backup_create_selected(true,array_slice($argv,2)),PHP_EOL;exit;
    }
    if ($cmd==='create' && count($argv)<=3) {
        $policy=sps_backup_policy();
        if (!isset($argv[2])&&isset($policy['scope'])) echo sps_backup_create_selected(true,$policy['scope']),PHP_EOL;
        else echo sps_backup_create(true,isset($argv[2])?sps_backup_selection(explode(',',$argv[2])):$policy['include']),PHP_EOL;
        exit;
    }
    if ($cmd==='preview' && count($argv)===3) {
        echo json_encode(sps_backup_preview_selected($argv[2]),JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),PHP_EOL;exit;
    }
    if ($cmd==='verify' && count($argv)===3) {
        $manifest=sps_backup_verify_archive($argv[2]);
        echo 'Копия проверена: '.count($manifest['files']).' элементов описи.',PHP_EOL;
        if (($manifest['version']??null)===2) echo 'External dependencies: '.$manifest['external_count'].'; missing attachments: '.$manifest['missing_media_count'],PHP_EOL;
        exit;
    }
    if ($cmd!=='restore' || count($argv)!==4 || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$/D',$argv[3])) throw new RuntimeException('content-backup.php verify-stage NAME | restore-full ARCHIVE_ID NAME | merge-plan BASE_ID SELECTION_ID --same-site | merge-stage BASE_ID SELECTION_ID PLAN_ID NAME --same-site | create-full --offline | daily | catalog | select <scope> [scope ...] | create [articles,images,files,trash] | preview <архив.zip> | verify <архив.zip> | restore <архив.zip> <имя новой папки>');
    $parent=sps_private_mkdir(sps_data_path('temp/restore'));$name=$argv[3];
    if (file_exists($parent.'/'.$name) || is_link($parent.'/'.$name)) throw new RuntimeException('Выберите новое имя каталога восстановления.');
    sps_backup_unpack($argv[2],$parent.'/'.$name);
    echo 'Файлы восстановлены и проверены: '.$parent.'/'.$name,PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
