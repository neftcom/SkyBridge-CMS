<?php
// SPDX-License-Identifier: MIT
// One bounded, explicitly approved repair. Reuses the common scheduler and
// sealed recovery point. No recurrence, automatic enrollment, AI or HTTP.
const CMS_SCHEDULER_TITLE_REPAIR='system.database.title-repair-page';
const CMS_TITLE_REPAIR_GRANT='events/title-index-repair.json';
const CMS_TITLE_REPAIR_PAGE=64;
const CMS_TITLE_REPAIR_TTL=900;

function cms_scheduler_title_repair_site(PDO $db): string {
    if(PHP_SAPI!=='cli'||!(CmsDatabaseConnections::adapter($db) instanceof CmsSqliteAdapter)||
        (int)$db->query('PRAGMA foreign_keys')->fetchColumn()!==1||
        (int)$db->query('PRAGMA query_only')->fetchColumn()!==0||
        $db->query('SELECT 1 FROM temp.sqlite_schema LIMIT 1')->fetchColumn()!==false)
        throw new DomainException('Protected installed SQLite CLI connection required.');
    require_once dirname(__DIR__).'/storage/file-stream.php';
    $path=cms_db_path();$stat=cms_file_regular_stat($path);$main=false;
    if(!$stat||($stat['mode']&0077)!==0) throw new DomainException('Protected site database required.');
    foreach($db->query('PRAGMA database_list') as $row) {
        if($row['name']==='main'&&!$main&&$row['file']===$path) {$main=true;continue;}
        if($row['name']==='temp'&&in_array($row['file'],['',null],true)) continue;
        throw new DomainException('Foreign or attached database refused.');
    }
    if(!$main) throw new DomainException('Installed database identity required.');
    return hash('sha256',json_encode([$path,$stat['dev'],$stat['ino']],JSON_THROW_ON_ERROR));
}
function cms_scheduler_title_repair_cursor(?string $after): void {
    if($after!==null&&!preg_match('/^c-[a-f0-9]{32}$/D',$after)) throw new InvalidArgumentException('Invalid repair continuation.');
}
function cms_scheduler_title_repair_scope_inside(PDO $db,?string $after): array {
    cms_scheduler_transaction($db);cms_scheduler_title_repair_cursor($after);
    $ids=cms_query($db,'SELECT entry_id FROM core_content_entries'.($after===null?'':' WHERE entry_id>?').
        ' ORDER BY entry_id LIMIT ?', $after===null?[CMS_TITLE_REPAIR_PAGE+1]:[$after,CMS_TITLE_REPAIR_PAGE+1])->fetchAll(PDO::FETCH_COLUMN);
    foreach($ids as $id) {
        if(!is_string($id)) throw new DomainException('Invalid source identity.');
        cms_scheduler_title_repair_cursor($id);
    }
    $next=count($ids)>CMS_TITLE_REPAIR_PAGE?$ids[CMS_TITLE_REPAIR_PAGE-1]:null;
    return ['sha256'=>hash('sha256',json_encode($ids,JSON_THROW_ON_ERROR)),'next_after'=>$next];
}
function cms_scheduler_title_repair_row(PDO $db): array|false {
    return cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',
        [cms_scheduler_system_id(CMS_SCHEDULER_TITLE_REPAIR)])->fetch();
}
function cms_scheduler_title_repair_clear_inside(PDO $db): void {
    cms_scheduler_transaction($db);
    cms_query($db,"DELETE FROM core_records WHERE space='private' AND record_key=?",[CMS_TITLE_REPAIR_GRANT]);
}
function cms_scheduler_title_repair_read(PDO $db): ?array {
    $r=cms_query($db,"SELECT format,payload FROM core_records WHERE space='private' AND record_key=?",[CMS_TITLE_REPAIR_GRANT])->fetch();
    if(!$r) return null;
    if($r['format']!=='json'||strlen($r['payload'])>4096) throw new DomainException('Invalid repair approval.');
    $g=json_decode($r['payload'],true,16,JSON_THROW_ON_ERROR);
    if(!is_array($g)||array_keys($g)!==['format','job','revision','queued_at','expires','schema','build','site','checkpoint',
        'checkpoint_sha256','plan','after','scope','next_after']||$g['format']!==1)
        throw new DomainException('Invalid repair approval fields.');
    foreach(['revision','queued_at','expires','schema','build'] as $k)
        if(!is_int($g[$k])||$g[$k]<1) throw new DomainException('Invalid repair approval identity.');
    foreach(['site','checkpoint_sha256','plan','scope'] as $k)
        if(!is_string($g[$k])||!preg_match('/^[a-f0-9]{64}$/D',$g[$k])) throw new DomainException('Invalid repair approval digest.');
    if($g['job']!==cms_scheduler_system_id(CMS_SCHEDULER_TITLE_REPAIR)||$g['expires']-$g['queued_at']!==CMS_TITLE_REPAIR_TTL)
        throw new DomainException('Invalid repair approval scope.');
    cms_db_checkpoint_id($g['checkpoint']);
    foreach(['after','next_after'] as $k) {
        if($g[$k]!==null&&!is_string($g[$k])) throw new DomainException('Invalid repair continuation.');
        cms_scheduler_title_repair_cursor($g[$k]);
    }
    return $g;
}
function cms_scheduler_title_repair_available(PDO $db,int $revision): array|false {
    $row=cms_scheduler_title_repair_row($db);
    if($revision<0||$revision===PHP_INT_MAX||($row?(!cms_scheduler_system_identity($row)||
        $row['operation']!==CMS_SCHEDULER_TITLE_REPAIR||(int)$row['revision']!==$revision||
        (int)$row['repeat_seconds']!==0||!in_array($row['state'],['completed','denied','cancelled'],true)):$revision!==0))
        throw new DomainException('Repair schedule changed or already pending.');
    if(cms_scheduler_title_repair_read($db)!==null) throw new DomainException('Unsettled repair approval.');
    return $row;
}
// The CLI caller holds the common schema and backup locks. The source
// snapshot and reviewed page must remain unchanged up to registration.
function cms_scheduler_title_repair_enqueue(PDO $db,int $revision,?string $after): array {
    if($db->inTransaction()) throw new DomainException('Idle connection required.');
    $site=cms_scheduler_title_repair_site($db);cms_scheduler_title_repair_cursor($after);
    require_once __DIR__.'/db-repair.php';
    require_once __DIR__.'/release-identity.php';
    require_once dirname(__DIR__).'/database/title-index-candidate.php';
    $dataVersion=(int)$db->query('PRAGMA data_version')->fetchColumn();
    $prepared=cms_rollback_snapshot($db,static function(PDO $db)use($revision,$after): array {
        cms_scheduler_title_repair_available($db,$revision);
        $plan=cms_db_update_plan($db);
        if($plan['changed']||$plan['from']!==CMS_DB_SCHEMA) throw new DomainException('Current schema required.');
        $audit=CmsTitleIndexCandidate::auditScheduledInside($db,$after,CMS_TITLE_REPAIR_PAGE);
        return ['plan'=>$plan,'audit'=>$audit,'scope'=>cms_scheduler_title_repair_scope_inside($db,$after)];
    });
    $counts=$prepared['audit']['counts'];$scope=$prepared['scope'];$plan=$prepared['plan'];
    if($prepared['audit']['next_after']!==$scope['next_after']) throw new RuntimeException('Repair scope differs.');
    if(!$counts['missing']&&!$counts['stale']&&!$counts['mismatch'])
        return ['status'=>'NO_REPAIR_NEEDED','counts'=>$counts,'next_after'=>$scope['next_after']];
    $checkpoint=cms_db_checkpoint_create($db,$plan);$now=time();$job=cms_scheduler_system_id(CMS_SCHEDULER_TITLE_REPAIR);
    $grant=['format'=>1,'job'=>$job,'revision'=>$revision+1,'queued_at'=>$now,'expires'=>$now+CMS_TITLE_REPAIR_TTL,
        'schema'=>CMS_DB_SCHEMA,'build'=>cms_release_identity()['build'],'site'=>$site,'checkpoint'=>$checkpoint['id'],
        'checkpoint_sha256'=>$checkpoint['database']['sha256'],'plan'=>$plan['id'],'after'=>$after,
        'scope'=>$scope['sha256'],'next_after'=>$scope['next_after']];
    cms_db_repair_receipt(cms_db_checkpoint_directory($checkpoint['id']),'plan',$grant);
    return cms_transaction($db,static function(PDO $db)use($grant,$revision,$dataVersion,$counts): array {
        cms_database_reserve_writer($db,'material');
        if((int)$db->query('PRAGMA data_version')->fetchColumn()!==$dataVersion||
            cms_scheduler_title_repair_site($db)!==$grant['site']||cms_db_update_plan($db)['id']!==$grant['plan']||
            cms_scheduler_title_repair_scope_inside($db,$grant['after'])['sha256']!==$grant['scope'])
            throw new DomainException('Database changed after the repair checkpoint.');
        $old=cms_scheduler_title_repair_available($db,$revision);$job=$grant['job'];$now=$grant['queued_at'];
        if($old) {
            if(cms_query($db,"UPDATE core_scheduled_operations SET execute_at=?,available_at=?,state='queued',paused=0,attempts=0,
                failure=NULL,lease_token=NULL,lease_until=NULL,last_result_json=NULL,revision=revision+1,updated_at=max(updated_at,?)
                WHERE job_id=? AND revision=?",[$now,$now,$now,$job,$revision])->rowCount()!==1)
                throw new DomainException('Repair schedule changed.');
        } else cms_query($db,"INSERT INTO core_scheduled_operations(job_id,actor_id,request_key,operation,input_json,execute_at,available_at,created_at,updated_at)
            VALUES(?,NULL,?,?,'{}',?,?,?,?)",[$job,$job,CMS_SCHEDULER_TITLE_REPAIR,$now,$now,$now,$now]);
        cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,revision,updated_at) VALUES('private',?,'json',?,1,?)",
            [CMS_TITLE_REPAIR_GRANT,json_encode($grant,JSON_THROW_ON_ERROR),$now]);
        cms_core_event_append($db,$old?'scheduler.configured':'scheduler.created',null,$job,$grant['revision'],$now);
        return ['status'=>'QUEUED','checkpoint'=>$grant['checkpoint'],'expires'=>$grant['expires'],'counts'=>$counts,
            'next_after'=>$grant['next_after'],'job'=>cms_scheduler_model(cms_scheduler_title_repair_row($db))];
    });
}

require_once __DIR__.'/scheduler-title-repair-worker.php';
