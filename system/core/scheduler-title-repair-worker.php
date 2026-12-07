<?php
// SPDX-License-Identifier: MIT
// Execution and revocation of the single checkpoint-bound repair page.
function cms_scheduler_title_repair_check_grant(PDO $db,array $row,array $g): void {
    if(!cms_scheduler_system_identity($row)||$row['operation']!==CMS_SCHEDULER_TITLE_REPAIR||
        (int)$row['repeat_seconds']!==0||(int)$row['attempts']<1||$g['revision']+(int)$row['attempts']!==(int)$row['revision']||
        $g['queued_at']!==(int)$row['execute_at']||$g['schema']!==CMS_DB_SCHEMA||
        $g['build']!==cms_release_identity()['build']||$g['site']!==cms_scheduler_title_repair_site($db)||
        time()<$g['queued_at']||time()>=$g['expires'])
        throw new DomainException('Repair approval expired or differs.');
    $checkpoint=cms_db_checkpoint_verify($g['checkpoint']);
    if($checkpoint['database']['schema']!==CMS_DB_SCHEMA||$checkpoint['database']['sha256']!==$g['checkpoint_sha256']||
        $checkpoint['plan']['id']!==$g['plan']) throw new DomainException('Repair checkpoint differs.');
    $path=cms_db_checkpoint_directory($g['checkpoint']).'/repair-plan.json';$stat=cms_file_regular_stat($path);
    if(!$stat||($stat['mode']&0077)!==0||$stat['size']>4096||
        json_decode((string)file_get_contents($path,false,null,0,4097),true,16,JSON_THROW_ON_ERROR)!==$g)
        throw new DomainException('Private repair approval receipt differs.');
    $plan=cms_db_update_plan($db);
    if($plan['changed']||$plan['id']!==$g['plan']||
        cms_scheduler_title_repair_scope_inside($db,$g['after'])!==['sha256'=>$g['scope'],'next_after'=>$g['next_after']])
        throw new DomainException('Approved repair page or schema changed.');
}
function cms_scheduler_title_repair_run(PDO $db,string $job,string $token): string {
    if($job!==cms_scheduler_system_id(CMS_SCHEDULER_TITLE_REPAIR)||$db->inTransaction()) throw new DomainException('Idle reviewed repair worker required.');
    cms_scheduler_title_repair_site($db);
    require_once __DIR__.'/db-repair.php';
    require_once __DIR__.'/release-identity.php';
    require_once __DIR__.'/diagnostics/database-policy.php';
    require_once dirname(__DIR__).'/database/title-index-candidate.php';
    try {
        return cms_transaction($db,static function(PDO $db)use($job,$token): string {
            $row=cms_scheduler_lock_claim($db,$job,$token,time());
            if($row===null) return 'stale';
            $g=cms_scheduler_title_repair_read($db);
            if($g===null) throw new DomainException('Operator approval required.');
            cms_scheduler_title_repair_check_grant($db,$row,$g);
            if(time()>=(int)$row['lease_until']||time()>=$g['expires']) throw new DomainException('Repair approval or lease expired.');
            $result=CmsTitleIndexCandidate::repairScheduledInside($db,$g['after'],CMS_TITLE_REPAIR_PAGE);
            $before=cms_diag_title_index_counts($result['before']);$counts=cms_diag_title_index_counts($result['counts']);
            $repaired=$result['repaired'];$finalPlan=cms_db_update_plan($db);$now=time();
            if($before===null||$counts===null||$result['next_after']!==$g['next_after']||
                $counts['missing']||$counts['stale']||$counts['mismatch']||
                $repaired!==$before['missing']+$before['stale']+$before['mismatch']||
                $finalPlan['changed']||$finalPlan['id']!==$g['plan']||$now>=(int)$row['lease_until']||$now>=$g['expires'])
                throw new RuntimeException('Repair result or lease could not be verified.');
            cms_scheduler_title_repair_clear_inside($db);
            cms_scheduler_finish($db,$row,'completed',$now,['outcome'=>'repaired-page','before'=>$before,
                'title_index'=>$counts,'repaired'=>$repaired]);
            return 'completed';
        });
    } catch(Throwable $e) {
        // No automatic retry of a known failed repair. The database receipt
        // is atomic with the projection; a late worker cannot overwrite it.
        error_log('CMS: scheduled title repair not confirmed: '.get_class($e));
        return cms_transaction($db,static function(PDO $db)use($job,$token): string {
            $now=time();$row=cms_scheduler_lock_claim($db,$job,$token,$now);
            if($row===null) return 'stale';
            if(!cms_scheduler_system_identity($row)||$row['operation']!==CMS_SCHEDULER_TITLE_REPAIR)
                throw new DomainException('Invalid repair job identity.');
            cms_scheduler_title_repair_clear_inside($db);
            cms_scheduler_finish($db,$row,'denied',$now,['outcome'=>'not-confirmed']);
            return 'denied';
        });
    }
}
function cms_scheduler_title_repair_cancel_inside(PDO $db,int $revision,int $now): array {
    cms_scheduler_transaction($db);$row=cms_scheduler_title_repair_row($db);
    if(!$row||!cms_scheduler_system_identity($row)||$row['operation']!==CMS_SCHEDULER_TITLE_REPAIR||
        (int)$row['revision']!==$revision||(int)$row['repeat_seconds']!==0||!in_array($row['state'],['queued','leased'],true))
        throw new DomainException('Repair schedule changed.');
    if(cms_query($db,"UPDATE core_scheduled_operations SET state='cancelled',failure='cancelled',paused=0,lease_token=NULL,
        lease_until=NULL,last_result_json=NULL,revision=revision+1,updated_at=max(updated_at,?) WHERE job_id=? AND revision=?",
        [$now,$row['job_id'],$revision])->rowCount()!==1) throw new DomainException('Repair schedule changed.');
    cms_scheduler_title_repair_clear_inside($db);
    cms_core_event_append($db,'scheduler.cancelled',null,$row['job_id'],$revision+1,$now);
    return cms_scheduler_model(cms_scheduler_title_repair_row($db));
}
function cms_scheduler_title_repair_snapshot_inside(PDO $db,int $now): void {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_scheduler_transaction($db);$row=cms_scheduler_title_repair_row($db);
    if($row&&in_array($row['state'],['queued','leased'],true))
        cms_scheduler_title_repair_cancel_inside($db,(int)$row['revision'],$now);
    else {
        cms_scheduler_title_repair_clear_inside($db);
        if($row) cms_query($db,'UPDATE core_scheduled_operations SET last_result_json=NULL WHERE job_id=?',[$row['job_id']]);
    }
}
