<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/function.dat';
require_once DR.'/system/classes/System.dat';
require_once DR.'/system/classes/Module.dat';
require_once DR.'/system/storage/paths.php';
require_once DR.'/system/content-backup.php';
require_once DR.'/system/core/scheduler.php';
sps_storage_assert_layout();
if (!Module::enabled('news-digest')) {echo "Модуль выключен.\n";exit;}
$gate=sps_backup_lock(false);$failed=false;
try {
    $db=cms_db();
    // Explicit one-off CLI run, same system pollers and durable domain
    // attempts as the recurring schedule, no second lock or fixed item cap.
    foreach(['scan','selection','draft'] as $stage) {
        $count=0;
        do {
            $r=cms_scheduler_system_poll($db,'system.digest.'.$stage);
            if ($stage==='scan'?in_array($r['result']['outcome']??null,['source-processed','source-unavailable'],true):($r['more']??false)) ++$count;
            if (!empty($r['result']['failed'])||!empty($r['result']['source_failures'])||($r['result']['outcome']??null)==='source-busy') $failed=true;
        } while ($r['more']);
        echo json_encode(['stage'=>$stage,'processed'=>$count]+$r['result'],JSON_THROW_ON_ERROR).PHP_EOL;
    }
    echo "Подготовка завершена. Публикация только из админки.\n";
} catch(Throwable $e) {$failed=true;fwrite(STDERR,"Не удалось завершить подготовку. Проверьте настройки и очередь.\n");}
finally {fclose($gate);}
exit($failed?1:0);
