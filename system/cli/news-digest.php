<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/function.dat';
require_once DR.'/system/classes/System.dat';
require_once DR.'/system/classes/Module.dat';
require_once DR.'/system/storage/paths.php';
require_once DR.'/system/content-backup.php';
require_once DR.'/modules/news-digest/actions.php';
sps_storage_assert_layout();
if (!Module::enabled('news-digest')) {echo "Модуль выключен.\n";exit;}
$gate=sps_backup_lock(false);
$run=fopen(sps_digest_prepare().'/cli.lock','c');
if (!$run || !flock($run,LOCK_EX|LOCK_NB)) {fwrite(STDERR,"Подбор уже выполняется.\n");exit(1);}
$failed=false;
try {
    // Persist expiration cleanup even when there are no new entries.
    sps_digest_change(static function (&$state) {});
    $state=sps_digest_read();
    foreach ($state['sources'] as $source) {
        if (!sps_digest_source_active($state,$source,$state['source_types'][$source] ?? 'auto')) continue;
        try {
            $result=sps_digest_scan_source($source,null);
            echo $source.' · импортировано: '.$result['added'].PHP_EOL;
            foreach ($result['errors'] as $error) {$failed=true;fwrite(STDERR,$error['source'].' · '.$error['error'].PHP_EOL);}
        }
        catch (Throwable $e) {$failed=true;fwrite(STDERR,"Источник недоступен или неверен.\n");}
    }
    for ($i=0;$i<20;$i++) if (sps_digest_score_next()===null) break;
    for ($i=0;$i<20;$i++) if (sps_digest_draft_next()===null) break;
    echo "Подготовка завершена. Публикация только из админки.\n";
} catch (Throwable $e) {$failed=true;fwrite(STDERR,"Не удалось завершить подготовку. Проверьте настройки и очередь.\n");}
finally {fclose($run);fclose($gate);}
exit($failed?1:0);
