<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/core/db-update.php';
try {
    $cmd=$argv[1]??'plan';$n=count($argv);
    if($cmd==='emergency'&&$n<=2) {
        require_once DR.'/system/core/diagnostics/database-probe.php';
        $result=cms_diag_db_emergency();
        echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),PHP_EOL;
        exit($result['status']==='DATABASE_CHECKED'?0:2);
    }
    sps_storage_assert_layout();
    if ($n>=4&&$argv[$n-2]==='--update-root') {
        if (!in_array($cmd,['plan','apply'],true)) throw new InvalidArgumentException('Unexpected migration source.');
        cms_update_select_root($argv[$n-1]);array_splice($argv,-2);$n=count($argv);
    }
    if ($cmd==='plan'&&$n<=2) {
        $result=cms_db_update_preflight();
    } elseif ($cmd==='check'&&$n<=2) {
        $result=cms_db_maintenance_read(true,true,true);
        if (!$result['integrity']||!$result['foreign_keys']||$result['schema']!==true||($result['modules']??null)===null||$result['modules']['invalid']>0||$result['modules']['pending']>0||$result['modules']['unavailable']>0||($result['smoke']??null)===null||cms_diag_smoke_status($result['smoke'])!=='ok') {
            echo json_encode($result,JSON_THROW_ON_ERROR),PHP_EOL;exit(2);
        }
    } elseif ($cmd==='repair-plan'&&$n<=2) {
        require_once DR.'/system/core/diagnostics/monitor.php';
        $facts=cms_diag_collect(false,true,true,false);
        $result=['status'=>'REVIEW_ONLY','facts'=>array_intersect_key($facts,array_fill_keys(['db_probe_state','db_probe_ms','db_private_mode','db_quick_check','db_full_check','db_foreign_keys','db_schema','db_module_schema','db_smoke','db_version','db_bytes','db_reusable_bytes','backup_integrity','disk_free_percent'],true)),
            'actions'=>cms_diag_db_actions($facts)];
    } elseif ($cmd==='rehearse'&&$n===4) {
        require_once DR.'/system/core/db-rehearsal.php';
        try {$result=cms_db_rehearse($argv[2],$argv[3]);}
        catch(Throwable) {$result=['status'=>'REHEARSAL_FAILED','site_qualified'=>false,'activated'=>false];}
        echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),PHP_EOL;
        exit($result['status']==='ISOLATED_CHECKS_PASSED'?0:2);
    } elseif ($cmd==='optimize'&&$n===3&&is_numeric($argv[2])) {
        $result=cms_db_maintenance_optimize((float)$argv[2]);
    } elseif ($cmd==='apply'&&$n===4&&$argv[3]==='--offline') {
        // Operator must stop web requests, cron jobs and external writers.
        $result=cms_db_apply_update(cms_db_open_existing(),$argv[2]);
    } elseif ($cmd==='verify'&&$n===3) {
        $result=cms_db_checkpoint_verify($argv[2]);
    } elseif ($cmd==='stage'&&$n===4) {
        $result=['status'=>'STAGED_DATABASE_ONLY','path'=>cms_db_checkpoint_stage($argv[2],$argv[3])];
    } else throw new InvalidArgumentException('database-update.php emergency | check | repair-plan | rehearse checkpoint|archive ID | optimize MAX_LOAD_1M | plan | apply PLAN_ID --offline | verify CHECKPOINT_ID | stage CHECKPOINT_ID NEW_DIRECTORY');
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
