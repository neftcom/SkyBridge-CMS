<?php
require_once __DIR__.'/db.php';

// A diagnostic connection must never initialize or write the database.
function cms_db_open_readonly(): PDO {
    if(cms_database_site_receipt()!==null) throw new DomainException('This maintenance operation requires a SQLite site.');
    if (!cms_db_exists()||!is_int($mode=fileperms(cms_db_path()))||($mode&0077)!==0)
        throw new RuntimeException('Database missing or unprotected.');
    return cms_database_adapter('sqlite')->connect(['path'=>cms_db_path(),'busy_timeout'=>1000],true);
}
// All observations are from one read snapshot. Full mode checks the deployed
// core schema and receipts; module compatibility and logical ACL are separate.
function cms_db_maintenance_report(PDO $db,bool $full=false,bool $modules=false,bool $smoke=false): array {
    if(($modules||$smoke)&&!$full) throw new InvalidArgumentException('Module health requires full check.');
    return cms_rollback_snapshot($db,static function(PDO $db) use($full,$modules,$smoke): array {
        $version=cms_sqlite_schema_version($db);
        $checks=cms_db_checks($db,$full);$schema=null;
        if ($full&&$checks['integrity']&&$version>=CMS_DB_BASE&&$version<=CMS_DB_SCHEMA) {
            try {cms_core_verify_schema($db,$version);$schema=true;}
            catch(PDOException $e) {throw $e;}
            catch(RuntimeException|DomainException $e) {$schema=false;}
        }
        $size=(int)$db->query('PRAGMA page_size')->fetchColumn();
        $pages=(int)$db->query('PRAGMA page_count')->fetchColumn();
        $free=(int)$db->query('PRAGMA freelist_count')->fetchColumn();
        if ($size<1||$pages<0||$free<0||$free>$pages||$pages>intdiv(PHP_INT_MAX,$size))
            throw new RuntimeException('Invalid SQLite page statistics.');
        $extra=[];
        if($modules) {
            require_once __DIR__.'/diagnostics/database-checks.php';
            $extra['modules']=null;
            if($schema===true&&$checks['foreign_keys'])
                try {$extra['modules']=cms_diag_db_module_health($db);}catch(Throwable) {}
        }
        if($full) {
            $extra['title_index']=null;
            if($schema===true&&$checks['integrity']&&$checks['foreign_keys']&&$version===CMS_DB_SCHEMA) {
                require_once dirname(__DIR__).'/database/title-index-candidate.php';
                try {$extra['title_index']=CmsTitleIndexCandidate::auditInstalledInside($db);}
                catch(Throwable) {} // unavailable, not proof of corruption
            }
        }
        if($smoke) {
            $extra['smoke']=null;
            if($schema===true&&$checks['integrity']&&$checks['foreign_keys']&&$version===CMS_DB_SCHEMA) {
                require_once __DIR__.'/diagnostics/database-smoke.php';
                $extra['smoke']=cms_diag_db_smoke($db,$version,cms_database_adapter('sqlite')->version($db));
            }
        }
        return $extra+$checks+['full'=>$full,'schema'=>$schema,'version'=>$version,'bytes'=>$pages*$size,
            'reusable_bytes'=>$free*$size,'journal'=>(string)$db->query('PRAGMA journal_mode')->fetchColumn()];
    });
}
// SQLite primary result codes: corruption and non-database files are definite
// errors; a lock, I/O failure or unavailable driver is not proof of corruption.
function cms_db_maintenance_corrupt(Throwable $e): bool {
    return cms_database_failure_class($e)==='corrupt';
}
function cms_db_maintenance_read(bool $full=false,bool $modules=false,bool $smoke=false): array {
    return cms_db_maintenance_report(cms_db_open_readonly(),$full,$modules,$smoke);
}
// The hosting runner chooses an appropriate load ceiling for its environment.
// This is an advisory load gate, not a guarantee of CPU/IO availability.
function cms_db_maintenance_load_ok(float $maxLoad,$load): bool {
    return $maxLoad>0&&is_finite($maxLoad)&&is_array($load)&&isset($load[0])&&is_numeric($load[0])
        &&is_finite((float)$load[0])&&$load[0]>=0&&$load[0]<=$maxLoad;
}
function cms_db_maintenance_optimize(float $maxLoad): array {
    if (PHP_SAPI!=='cli'||!is_finite($maxLoad)||$maxLoad<=0) throw new InvalidArgumentException('CLI and a positive load ceiling required.');
    if (!cms_db_maintenance_load_ok($maxLoad,function_exists('sys_getloadavg')?sys_getloadavg():false))
        return ['status'=>'DEFERRED_LOAD'];
    if (!cms_db_exists()) throw new RuntimeException('Database not initialized.');
    $lock=sps_storage_lock(dirname(cms_db_path()).'/schema.lock',true,false,true);
    try {
        $db=cms_db_open_existing();$db->exec('PRAGMA busy_timeout=1000');
        $before=cms_db_maintenance_report($db,true);
        if (!$before['integrity']||!$before['foreign_keys']||$before['schema']!==true||$before['version']!==CMS_DB_SCHEMA)
            throw new RuntimeException('Database check failed or update required.');
        // Refresh planner statistics, not the database file. SQLite chooses
        // which indexes need analysis; this operation may be a no-op.
        if (!cms_db_maintenance_load_ok($maxLoad,function_exists('sys_getloadavg')?sys_getloadavg():false))
            return ['status'=>'DEFERRED_LOAD'];
        $db->exec('PRAGMA optimize=0x10002');
        $after=cms_db_maintenance_report($db,false);
        if (!$after['integrity']||!$after['foreign_keys']) throw new RuntimeException('Post-maintenance check failed.');
        return ['status'=>'COMPLETED','before'=>$before,'after'=>$after];
    } finally {fclose($lock);}
}
