<?php
// System pollers use the same durable scheduler, lease and recurrence as
// account operations. They are kernel-only: no HTTP/AI API can submit one.
// Reclaiming a poller is safe: the actual external effect has its own common
// reservation/claim/receipt. A poller selects ready work, never replays I/O.
require_once __DIR__.'/external-receipts.php';
require_once __DIR__.'/delivery-scheduler.php';
require_once __DIR__.'/scheduler-title-audit.php';
require_once __DIR__.'/scheduler-title-repair.php';
function cms_scheduler_system_id(string $operation): string {
    return substr(hash('sha256','cms.system.scheduler/'.$operation),0,32);
}
function cms_scheduler_system_definition(string $operation): array {
    $module=match($operation) {
        'system.recover','system.database.title-audit','system.database.title-repair-page'=>null,
        'system.diagnostics.crawl','system.diagnostics.browser'=>'site-diagnostics',
        'system.digest.scan','system.digest.selection','system.digest.draft'=>'news-digest',
        default=>str_starts_with($operation,'system.delivery.')?substr($operation,16):false
    };
    if ($module===false) throw new InvalidArgumentException('Unknown system operation.');
    if (str_starts_with($operation,'system.delivery.')) {
        if (!cms_module_id_valid($module)||(cms_module_package($module)['delivery_provider']??null)!==1)
            throw new InvalidArgumentException('Unknown system delivery operation.');
    }
    return ['operation'=>$operation,'module'=>$module];
}
function cms_scheduler_system_identity(array $row): bool {
    return ($row['actor_id']??null)===null&&is_string($row['operation']??null)&&str_starts_with($row['operation'],'system.')&&
        ($row['job_id']??null)===cms_scheduler_system_id($row['operation'])&&($row['request_key']??null)===$row['job_id']&&($row['input_json']??null)==='{}';
}
function cms_scheduler_system_ensure_inside(PDO $db,string $operation,int $period,int $now): array {
    cms_scheduler_transaction($db);cms_scheduler_system_definition($operation);
    if($operation===CMS_SCHEDULER_TITLE_REPAIR) throw new DomainException('Repair requires one-shot operator approval.');
    if ($period<1||$now<1||$period>PHP_INT_MAX-$now) throw new InvalidArgumentException('Invalid system recurrence.');
    if($operation===CMS_SCHEDULER_TITLE_AUDIT) cms_scheduler_title_audit_configuration($period);
    $id=cms_scheduler_system_id($operation);
    $insert=cms_query($db,"INSERT INTO core_scheduled_operations(job_id,actor_id,request_key,operation,input_json,execute_at,available_at,created_at,updated_at,repeat_seconds,occurrence_at)
        VALUES(?,NULL,?,?,'{}',?,?,?,?,?,?) ON CONFLICT(job_id) DO NOTHING",[$id,$id,$operation,$now,$now,$now,$now,$period,$now])->rowCount();
    $row=cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$id])->fetch();
    if (!$row||!cms_scheduler_system_identity($row)||$row['operation']!==$operation) throw new DomainException('System schedule identity conflict.');
    if ($insert===1) {
        if($operation===CMS_SCHEDULER_TITLE_AUDIT) cms_scheduler_title_audit_reset_inside($db);
        cms_core_event_append($db,'scheduler.created',null,$id,1,$now);
    }
    return $row;
}
function cms_scheduler_system_set_inside(PDO $db,string $operation,int $period,int $revision,int $now): array {
    cms_scheduler_transaction($db);cms_scheduler_system_definition($operation);
    if($operation===CMS_SCHEDULER_TITLE_REPAIR) throw new DomainException('Repair requires one-shot operator approval.');
    if ($period<1||$now<1||$period>PHP_INT_MAX-$now||$revision<0||$revision===PHP_INT_MAX)
        throw new InvalidArgumentException('Invalid system schedule.');
    $id=cms_scheduler_system_id($operation);
    if($operation===CMS_SCHEDULER_TITLE_AUDIT) cms_scheduler_title_audit_configuration($period);
    $row=cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$id])->fetch();
    if (!$row) {
        if ($revision!==0) throw new DomainException('System schedule changed.');
        return cms_scheduler_model(cms_scheduler_system_ensure_inside($db,$operation,$period,$now));
    }
    if (!cms_scheduler_system_identity($row)||(int)$row['revision']!==$revision||$row['state']==='leased')
        throw new DomainException('System schedule changed or leased.');
    if (cms_query($db,"UPDATE core_scheduled_operations SET repeat_seconds=?,occurrence_at=?,execute_at=?,available_at=?,state='queued',
        paused=0,attempts=0,failure=NULL,lease_token=NULL,lease_until=NULL,revision=revision+1,updated_at=max(updated_at,?)
        WHERE job_id=? AND revision=? AND actor_id IS NULL",[$period,$now,$now,$now,$now,$id,$revision])->rowCount()!==1)
        throw new DomainException('System schedule changed.');
    if($operation===CMS_SCHEDULER_TITLE_AUDIT) cms_scheduler_title_audit_reset_inside($db);
    cms_core_event_append($db,'scheduler.configured',null,$id,$revision+1,$now);
    return cms_scheduler_model(cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$id])->fetch());
}
function cms_scheduler_system_pause_inside(PDO $db,string $operation,int $revision,int $now): array {
    cms_scheduler_transaction($db);cms_scheduler_system_definition($operation);$id=cms_scheduler_system_id($operation);
    if($operation===CMS_SCHEDULER_TITLE_REPAIR) {
        if(PHP_SAPI!=='cli') throw new DomainException('CLI operator required.');
        return cms_scheduler_title_repair_cancel_inside($db,$revision,$now);
    }
    $row=cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$id])->fetch();
    if (!$row||!cms_scheduler_system_identity($row)||(int)$row['revision']!==$revision||(int)$row['paused']===1||
        !in_array($row['state'],['queued','leased'],true)) throw new DomainException('System schedule changed.');
    if (cms_query($db,"UPDATE core_scheduled_operations SET state='queued',paused=1,lease_token=NULL,lease_until=NULL,
        failure=NULL,revision=revision+1,updated_at=max(updated_at,?) WHERE job_id=? AND revision=?",
        [$now,$id,$revision])->rowCount()!==1) throw new DomainException('System schedule changed.');
    if($operation===CMS_SCHEDULER_TITLE_AUDIT) cms_scheduler_title_audit_reset_inside($db);
    cms_core_event_append($db,'scheduler.paused',null,$id,$revision+1,$now);
    return cms_scheduler_model(cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$id])->fetch());
}
function cms_scheduler_system_defaults_inside(PDO $db,int $now): void {
    cms_scheduler_system_ensure_inside($db,'system.recover',60,$now);
    foreach(cms_delivery_worker_providers() as $id) cms_scheduler_system_ensure_inside($db,'system.delivery.'.$id,60,$now);
    if (class_exists('Module')&&Module::enabled('site-diagnostics')) {
        cms_scheduler_system_ensure_inside($db,'system.diagnostics.crawl',60,$now);
        cms_scheduler_system_ensure_inside($db,'system.diagnostics.browser',60,$now);
    }
    // Digest uses paid/external services: configure its recurrence explicitly.
}
function cms_scheduler_system_list(PDO $db): array {
    $out=[];foreach(cms_query($db,"SELECT * FROM core_scheduled_operations WHERE actor_id IS NULL AND operation GLOB 'system.*' ORDER BY operation") as $row)
        if (cms_scheduler_system_identity($row)) $out[]=cms_scheduler_model($row);
    return $out;
}
function cms_scheduler_system_recover(PDO $db,int $now): array {
    if ($db->inTransaction()) throw new LogicException('Recovery requires idle database.');
    $cutoff=$now-180;$counts=[];$failed=0;
    $tasks=['delivery'=>static function() use($db,$now,$cutoff): int {
        require_once __DIR__.'/content-delivery.php';
        return cms_transaction($db,static fn(PDO $db)=>cms_delivery_recover_unclaimed_inside($db,$now,$cutoff));
    }];
    // Recovery also covers retained data of disabled modules. It never sends.
    foreach(['ai-chat','telegram','news-digest','contact-inbox'] as $id) if (cms_module_installed($db,$id)!==null) {
        $tasks[$id]=static function() use($db,$id,$now,$cutoff): int {
            cms_module_runtime_check($db,cms_module_package($id),cms_module_installed($db,$id));
            $root=dirname(__DIR__,2).'/modules/';
            return match($id) {
                'ai-chat'=>(static function() use($db,$now,$root): int {
                    require_once $root.'ai-chat/message-store.php';
                    require_once $root.'ai-chat/format.php';
                    return cms_transaction($db,static fn(PDO $db)=>cms_chat_store_recover_inside($db,$now));
                })(),
                'telegram'=>(static function() use($now,$root): int {require_once $root.'telegram/assistant-state.php';return sps_assistant_recover($now);})(),
                'news-digest'=>(static function() use($now,$cutoff,$root): int {require_once $root.'news-digest/actions.php';return sps_digest_recover_unclaimed($now,$cutoff);})(),
                'contact-inbox'=>(static function() use($now,$cutoff,$root): int {require_once $root.'contact-inbox/delivery.php';return sps_contact_recover_unclaimed($now,$cutoff);})()
            };
        };
    }
    foreach($tasks as $id=>$run) {
        try {$counts[$id]=$run();}
        catch(Throwable $e) {++$failed;error_log('CMS: recovery task failed: '.$id.' '.get_class($e));}
    }
    return ['recovered'=>$counts,'failed'=>$failed];
}
function cms_scheduler_system_poll(PDO $db,string $operation): array {
    if ($db->inTransaction()) throw new LogicException('System transport requires idle database.');
    $def=cms_scheduler_system_definition($operation);$module=$def['module'];
    if(in_array($operation,[CMS_SCHEDULER_TITLE_AUDIT,CMS_SCHEDULER_TITLE_REPAIR],true))
        throw new DomainException('Title maintenance requires an atomic scheduler claim.');
    if ($module!==null&&(!class_exists('Module')||!Module::enabled($module))) return ['more'=>false,'result'=>['outcome'=>'disabled']];
    if ($operation==='system.diagnostics.crawl') {require_once __DIR__.'/diagnostics/crawl.php';return cms_diag_crawl_poll($db);}
    if ($operation==='system.diagnostics.browser') {require_once __DIR__.'/diagnostics/browser-worker.php';return cms_diag_psi_poll($db);}
    if ($operation==='system.recover') return ['more'=>false,'result'=>cms_scheduler_system_recover($db,time())];
    if (str_starts_with($operation,'system.delivery.')) {
        $status=cms_delivery_worker_next($module);
        return ['more'=>$status==='sent','result'=>['outcome'=>$status??'idle']];
    }
    require_once dirname(__DIR__,2).'/modules/news-digest/actions.php';
    if ($operation==='system.digest.scan') {
        require_once dirname(__DIR__,2).'/modules/news-digest/scan-worker.php';
        return sps_digest_scan_poll($db);
    }
    $title=$operation==='system.digest.selection'?sps_digest_score_next():sps_digest_draft_next();
    return ['more'=>$title!==null,'result'=>['outcome'=>$title===null?'idle':'processed']];
}
// A poller may be re-leased after a crash. Domain reservations, not the
// poller token, protect already dispatched operations. A late poller can
// finalize only if its precise lease token/revision is still current.
function cms_scheduler_system_run_claim(PDO $db,string $job,string $token,?callable $fixture=null): string {
    if($job===cms_scheduler_system_id(CMS_SCHEDULER_TITLE_REPAIR)) {
        if($fixture!==null) throw new DomainException('Repair does not accept a replacement poller.');
        return cms_scheduler_title_repair_run($db,$job,$token);
    }
    if($job===cms_scheduler_system_id(CMS_SCHEDULER_TITLE_AUDIT)) {
        if($fixture!==null) throw new DomainException('Title audit does not accept a replacement poller.');
        return cms_scheduler_title_audit_run($db,$job,$token);
    }
    $row=cms_transaction($db,static fn(PDO $db)=>cms_scheduler_lock_claim($db,$job,$token,time()));
    if ($row===null) return 'stale';
    $state='completed';$result=null;$yield=false;
    try {
        if (!cms_scheduler_system_identity($row)) throw new DomainException('Invalid system subject.');
        cms_scheduler_system_definition($row['operation']);
        $out=$fixture===null?cms_scheduler_system_poll($db,$row['operation']):$fixture($row['operation']);
        if (!is_array($out)||!is_bool($out['more']??null)||!is_array($out['result']??null))
            throw new LogicException('Invalid system poller result.');
        $result=$out['result'];
        if (($result['failed']??0)>0) {$state='queued';$yield=false;}
        else {$yield=$out['more'];$state=$yield?'queued':'completed';}
    } catch(Throwable $e) {
        $state=$e instanceof DomainException||$e instanceof InvalidArgumentException?'denied':'queued';
        error_log('CMS: system poller failed: '.get_class($e));
    }
    return cms_transaction($db,static function(PDO $db) use($row,$state,$result,$yield): string {
        if (cms_query($db,"UPDATE core_scheduled_operations SET updated_at=max(updated_at,?) WHERE job_id=? AND state='leased' AND paused=0 AND lease_token=? AND revision=?",
            [time(),$row['job_id'],$row['lease_token'],$row['revision']])->rowCount()!==1) return 'stale';
        cms_scheduler_finish($db,$row,$state,time(),$result,$yield);
        return $yield?'yielded':($state==='queued'?'retry':$state);
    });
}
