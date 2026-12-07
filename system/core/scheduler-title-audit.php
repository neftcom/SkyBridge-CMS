<?php
// SPDX-License-Identifier: MIT
// One explicit operator-configured read-only projection audit. No automatic
// repair, account API, model command, network work or second scheduler.

const CMS_SCHEDULER_TITLE_AUDIT='system.database.title-audit';
const CMS_TITLE_AUDIT_CURSOR='events/title-index-audit.json';
const CMS_TITLE_AUDIT_PAGE=64;
const CMS_TITLE_AUDIT_MIN_PERIOD=300;

function cms_scheduler_title_audit_configuration(int $period): void {
    if(PHP_SAPI!=='cli'||$period<CMS_TITLE_AUDIT_MIN_PERIOD)
        throw new DomainException('CLI operator and audit period of at least 300 seconds required.');
}
function cms_scheduler_title_audit_reset_inside(PDO $db): void {
    cms_scheduler_transaction($db);
    cms_query($db,"DELETE FROM core_records WHERE space='private' AND record_key=?",[CMS_TITLE_AUDIT_CURSOR]);
}
// Existing private record namespace, excluded from public record inventory.
// No cursor, title, SQL, identity or cumulative healthy claim in job results.
function cms_scheduler_title_audit_cursor_inside(PDO $db,array $row): ?string {
    $q=cms_query($db,"SELECT format,payload FROM core_records WHERE space='private' AND record_key=?",[CMS_TITLE_AUDIT_CURSOR]);
    $r=$q->fetch();$q->closeCursor();
    if(!$r) return null;
    if($r['format']!=='json'||strlen($r['payload'])>512) throw new DomainException('Invalid private audit state.');
    $v=json_decode($r['payload'],true,8,JSON_THROW_ON_ERROR);
    if(!is_array($v)||array_keys($v)!==['format','schema','job','occurrence','after']||
        $v['format']!==1||!is_int($v['schema'])||!is_int($v['occurrence'])||
        !is_string($v['job'])||!is_string($v['after'])||!preg_match('/^c-[a-f0-9]{32}$/D',$v['after']))
        throw new DomainException('Invalid private audit continuation.');
    if($v['schema']!==CMS_DB_SCHEMA||$v['job']!==$row['job_id']||$v['occurrence']!==(int)$row['occurrence_at']) return null;
    return $v['after'];
}
function cms_scheduler_title_audit_save_inside(PDO $db,array $row,?string $next,int $now): void {
    if($next===null) {cms_scheduler_title_audit_reset_inside($db);return;}
    $raw=json_encode(['format'=>1,'schema'=>CMS_DB_SCHEMA,'job'=>$row['job_id'],
        'occurrence'=>(int)$row['occurrence_at'],'after'=>$next],JSON_THROW_ON_ERROR);
    cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,revision,updated_at)
        VALUES('private',?,'json',?,1,?) ON CONFLICT(space,record_key) DO UPDATE SET
        format='json',payload=excluded.payload,revision=core_records.revision+1,updated_at=excluded.updated_at",
        [CMS_TITLE_AUDIT_CURSOR,$raw,$now]);
}
// Source inspection, private continuation, scheduler completion and its
// operation journal share one transaction and one still-current lease.
function cms_scheduler_title_audit_run(PDO $db,string $job,string $token): string {
    if(PHP_SAPI!=='cli'||$db->inTransaction()||!(CmsDatabaseConnections::adapter($db) instanceof CmsSqliteAdapter))
        throw new DomainException('Idle installed SQLite CLI connection required.');
    try {
        return cms_transaction($db,static function(PDO $db)use($job,$token): string {
            $row=cms_scheduler_lock_claim($db,$job,$token,time());
            if($row===null) return 'stale';
            if(!cms_scheduler_system_identity($row)||$row['operation']!==CMS_SCHEDULER_TITLE_AUDIT)
                throw new DomainException('Invalid title audit subject.');
            cms_scheduler_title_audit_configuration((int)$row['repeat_seconds']);
            require_once dirname(__DIR__).'/database/title-index-candidate.php';
            require_once __DIR__.'/diagnostics/database-policy.php';
            $after=cms_scheduler_title_audit_cursor_inside($db,$row);
            $result=CmsTitleIndexCandidate::auditScheduledInside($db,$after,CMS_TITLE_AUDIT_PAGE);
            $counts=cms_diag_title_index_counts($result['counts']);$next=$result['next_after'];
            if($counts===null||($counts['more']?(!is_string($next)||!preg_match('/^c-[a-f0-9]{32}$/D',$next)||
                ($after!==null&&strcmp($next,$after)<=0)||$counts['checked']!==CMS_TITLE_AUDIT_PAGE):$next!==null))
                throw new RuntimeException('Invalid bounded audit continuation.');
            $now=time();
            if($now>=(int)$row['lease_until']) throw new RuntimeException('Title audit lease expired.');
            cms_scheduler_title_audit_save_inside($db,$row,$next,$now);
            // Page-level facts, not a certificate for any earlier page.
            cms_scheduler_finish($db,$row,$counts['more']?'queued':'completed',$now,
                ['outcome'=>'audited-page','title_index'=>$counts],$counts['more']);
            return $counts['more']?'yielded':'completed';
        });
    } catch(Throwable $e) {
        $terminal=$e instanceof DomainException||$e instanceof InvalidArgumentException||$e instanceof JsonException;
        error_log('CMS: scheduled title audit failed: '.get_class($e));
        return cms_transaction($db,static function(PDO $db)use($job,$token,$terminal): string {
            $now=time();$row=cms_scheduler_lock_claim($db,$job,$token,$now);
            if($row===null) return 'stale';
            cms_scheduler_finish($db,$row,$terminal?'denied':'queued',$now);
            return $terminal?'denied':'retry';
        });
    }
}
// The sealed physical copy contains no live projection and must not resume
// a copied audit halfway through a previous observation pass.
function cms_scheduler_title_audit_snapshot_inside(PDO $db,int $now): void {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_scheduler_transaction($db);
    cms_scheduler_title_audit_reset_inside($db);
    $id=cms_scheduler_system_id(CMS_SCHEDULER_TITLE_AUDIT);
    $row=cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$id])->fetch();
    if(!$row) return;
    if(!cms_scheduler_system_identity($row)||$row['operation']!==CMS_SCHEDULER_TITLE_AUDIT)
        throw new DomainException('Invalid copied title audit identity.');
    if($row['state']==='leased') cms_scheduler_finish($db,$row,'queued',$now,null,true);
    cms_query($db,'UPDATE core_scheduled_operations SET last_result_json=NULL WHERE job_id=?',[$id]);
}
