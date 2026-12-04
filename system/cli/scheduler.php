<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/core/db.php';
require_once DR.'/system/core/scheduler.php';
require_once DR.'/system/classes/Module.dat';
require_once DR.'/system/core/delivery-scheduler.php';
require_once DR.'/system/site-maintenance.php';
require_once DR.'/system/content-backup.php';
try {
    if ($argc<2||$argc>3||$argv[1]!=='run') throw new InvalidArgumentException('Usage: php system/cli/scheduler.php run [seconds]');
    $seconds=filter_var($argv[2]??30,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($seconds===false) throw new InvalidArgumentException('Invalid run budget.');
    sps_maintenance_gate();sps_storage_assert_layout();
    if (!cms_db_exists()) throw new RuntimeException('Database not initialized.');
    $schema=sps_storage_lock(dirname(cms_db_path()).'/schema.lock',false,false,true);
    try {
        $backup=sps_backup_lock(false);
        try {
            $db=cms_db();$start=hrtime(true);
            $counts=['completed'=>0,'denied'=>0,'retry'=>0,'stale'=>0];
            // One clock and worker loop for both transaction-safe operations
            // and external effects. A time budget is not a storage limit.
            $deadline=$start/1e9+$seconds;$ids=cms_delivery_worker_providers();$delivery=[];
            foreach($ids as $id) $delivery[$id]=['sent'=>0,'failed'=>false];
            do {
                if (hrtime(true)/1e9>=$deadline) break;
                $claim=cms_transaction($db,static fn(PDO $db)=>cms_scheduler_claim($db,time(),60));
                if ($claim!==null) ++$counts[cms_scheduler_run_claim($db,$claim['job_id'],$claim['lease_token'])];
                cms_delivery_worker_round($ids,$delivery,$deadline);
            } while ($claim!==null||$ids);
            $counts['delivery']=$delivery;
            echo json_encode($counts,JSON_THROW_ON_ERROR)."\n";
            foreach($delivery as $status) if ($status['failed']) $failed=true;
        } finally {fclose($backup);}
    } finally {fclose($schema);}
} catch(Throwable $e) {fwrite(STDERR,"Scheduler run not completed.\n");exit(1);}
exit(!empty($failed)?1:0);
