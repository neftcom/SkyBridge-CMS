<?php
// SPDX-License-Identifier: MIT
// Deployment-owned admission policy, derived from the one scheduler.
// No second queue, resource ledger, mutable counter, or caller-defined limit.
require_once __DIR__.'/calculation-format.php';

function cms_calculation_max_steps(string $operation,int $version): int {
    $def=cms_calculation_definition($operation,$version);
    return cms_calculation_continuation($def)['max_steps']??1;
}
function cms_calculation_budget_config(array $defaults): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    foreach($defaults as $scope=>$limits) foreach($limits as $key=>$limit) {
        $raw=getenv('SKYBRIDGE_CALC_'.strtoupper($scope.'_'.$key));
        if($raw===false) continue;
        if(!preg_match('/^(0|[1-9][0-9]*)$/D',$raw)||
            ($value=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]))===false)
            throw new DomainException('Invalid calculation admission configuration.');
        $defaults[$scope][$key]=$value;
    }
    return $defaults;
}
function cms_calculation_budget_policy(): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    return cms_calculation_budget_config(['account'=>['jobs'=>16,'items'=>20000,'steps'=>10000000],
               'site'=>['jobs'=>256,'items'=>100000,'steps'=>100000000]]);
}
function cms_calculation_budget_admit(PDO $db,int $actor,int $items,int $steps): void {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_scheduler_transaction($db);
    if($actor<1||$items<1||$items>CMS_CALCULATION_SUBMISSION_ITEMS||$steps<1||$steps>1000000||
        $items>intdiv(PHP_INT_MAX,$steps)) throw new DomainException('Invalid calculation reservation.');
    $remaining=cms_calculation_budget_policy();
    $consume=static function(array &$budget,int $n,int $perItem): void {
        if($n<1||$n>CMS_CALCULATION_SUBMISSION_ITEMS||$perItem<1||$perItem>1000000||
            $budget['jobs']<1||$budget['items']<$n||intdiv($budget['steps'],$perItem)<$n)
            throw new DomainException('Calculation admission capacity unavailable.');
        --$budget['jobs'];$budget['items']-=$n;$budget['steps']-=$n*$perItem;
    };
    $consume($remaining['site'],$items,$steps);
    $consume($remaining['account'],$items,$steps);
    // Indexed active reservations only. Paused and expired leases still own
    // their reservation; completion/denial/cancellation release it naturally.
    // Count the original entire batch conservatively until its terminal state.
    foreach(cms_query($db,"SELECT actor_id,json_extract(input_json,'$.total') AS items,
        json_extract(input_json,'$.max_steps_per_item') AS steps
        FROM core_scheduled_operations INDEXED BY core_calculation_active
        WHERE operation='calculation.batch' AND state IN ('queued','leased')") as $row) {
        if(!is_int($row['actor_id'])||$row['actor_id']<1||!is_int($row['items'])||!is_int($row['steps']))
            throw new DomainException('Invalid active calculation reservation.');
        $consume($remaining['site'],$row['items'],$row['steps']);
        if($row['actor_id']===$actor) $consume($remaining['account'],$row['items'],$row['steps']);
    }
}

/** Exact logical bytes, including incomplete and terminal items; no separate ledger. */
function cms_calculation_payload_bytes(PDO $db,string $job): int {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_scheduler_transaction($db);
    return (int)cms_query($db,'SELECT coalesce(sum(payload_bytes),0) FROM core_calculation_items INDEXED BY core_calculation_payload WHERE job_id=?',[$job])->fetchColumn();
}
// Called after tentative writes under the common writer lock. An exception
// rolls back the complete reservation or slice, including any receipt.
function cms_calculation_payload_check(PDO $db,int $actor): void {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_scheduler_transaction($db);
    if($actor<1) throw new DomainException('Calculation account unavailable.');
    $limits=cms_calculation_budget_config(['account'=>['payload_bytes'=>1073741824],
                                         'site'=>['payload_bytes'=>17179869184]]);
    $own=cms_query($db,"SELECT coalesce(sum(i.payload_bytes),0) FROM core_scheduled_operations j
        JOIN core_calculation_items i INDEXED BY core_calculation_payload ON i.job_id=j.job_id
        WHERE j.actor_id=? AND j.operation='calculation.batch'",[$actor])->fetchColumn();
    if(!is_int($own)||$own>$limits['account']['payload_bytes'])
        throw new DomainException('Calculation payload capacity unavailable.');
    $site=cms_query($db,'SELECT coalesce(sum(payload_bytes),0) FROM core_calculation_items INDEXED BY core_calculation_payload')->fetchColumn();
    if(!is_int($site)||$site>$limits['site']['payload_bytes'])
        throw new DomainException('Calculation payload capacity unavailable.');
}

final class CmsCalculationBusy extends RuntimeException {}

// A process-shared nonblocking execution envelope for one database/site.
// Pure work holds no SQLite writer lock while a slot is occupied. No new
// queue, DB counter, credential or account state. The OS releases locks on
// process exit. Never unlink slot files while the deployment is running.
function cms_calculation_execution_scope(PDO $db,?int $actor,callable $run): mixed {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if($actor!==null&&$actor<1) throw new DomainException('Invalid calculation actor.');
    $limits=cms_calculation_budget_config(['account'=>['parallel'=>2],'site'=>['parallel'=>8]]);
    foreach($limits as $scope=>$row) if($row['parallel']>1024)
        throw new DomainException('Invalid calculation parallel configuration.');
    $site=$limits['site']['parallel'];$account=$limits['account']['parallel'];
    if($site===0||($actor!==null&&$account===0)) throw new CmsCalculationBusy('Calculation execution capacity unavailable.');
    $file=null;
    foreach($db->query('PRAGMA database_list') as $record) if($record['name']==='main') {$file=$record['file'];break;}
    if(!is_string($file)) throw new LogicException('Calculation database identity unavailable.');
    if($file==='') {
        // Private in-memory SQLite cannot be shared across processes; still
        // enforce the same policy for nested calls in this process.
        static $memory=null;$memory??=new WeakMap();
        $old=$memory[$db]??['site'=>0,'accounts'=>[]];
        if($old['site']>=$site||($actor!==null&&($old['accounts'][$actor]??0)>=$account))
            throw new CmsCalculationBusy('Calculation execution capacity unavailable.');
        $next=$old;++$next['site'];
        if($actor!==null) $next['accounts'][$actor]=($next['accounts'][$actor]??0)+1;
        $memory[$db]=$next;
        try {return $run();} finally {$memory[$db]=$old;}
    }
    if(realpath($file)!==$file||!is_file($file)) throw new RuntimeException('Calculation database path unavailable.');
    // Use the physical database identity so independent PDO connections,
    // CLI and web workers on the same host share exactly the same slots.
    $dir=sps_private_mkdir(dirname($file).'/.calculation-locks-'.hash('sha256',basename($file)));
    $acquire=static function(string $prefix,int $limit)use($dir) {
        for($i=0;$i<$limit;++$i) {
            $lock=sps_storage_lock($dir.'/'.$prefix.'-'.$i.'.lock',true,false,true,true);
            if($lock!==null) return $lock;
        }
        throw new CmsCalculationBusy('Calculation execution capacity unavailable.');
    };
    $siteLock=$acquire('site',$site);$accountLock=null;
    try {
        if($actor!==null) $accountLock=$acquire('account-'.$actor,$account);
        return $run();
    } finally {
        if(is_resource($accountLock)) fclose($accountLock);
        fclose($siteLock);
    }
}
