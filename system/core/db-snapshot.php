<?php
// SPDX-License-Identifier: MIT
function cms_db_snapshot_file(PDO $db,string $path): array {
    if(CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter) throw new DomainException('This snapshot requires SQLite.');
    if ($db->inTransaction()||realpath(dirname($path))!==dirname($path)||file_exists($path)||is_link($path))
        throw new RuntimeException('Invalid snapshot target.');
    $version=cms_sqlite_schema_version($db);
    cms_core_check_receipts($db,$version);
    $mask=umask(0077);
    try {
        $db->exec('VACUUM INTO '.$db->quote($path));
        if (!chmod($path,0600)) throw new RuntimeException('Cannot protect backup.');
        $check=cms_db_connect($path);
        $check->exec('DELETE FROM core_account_challenges');
        cms_session_revoke($check,'all');
        if ($check->query("SELECT 1 FROM sqlite_schema WHERE type='table' AND name='mod_ai_chat__guest_sessions'")->fetchColumn()!==false) {
            cms_query($check,"DELETE FROM mod_ai_chat__conversations WHERE domain='guest' AND expires_at<=?",[time()]);
            $check->exec('DELETE FROM mod_ai_chat__guest_sessions');
        }
        // A restored pure calculation must never inherit an outstanding
        // worker credential from the live database. Requeue only its copied
        // lease; committed child checkpoints and other domain state survive.
        require_once __DIR__.'/scheduler.php';
        cms_transaction($check,static fn(PDO $db)=>cms_scheduler_snapshot_calculations_inside($db,time()));
        // Derived projections are rebuilt from canonical rows, not trusted
        // from copied readiness. Never alter the original live connection.
        cms_transaction($check,static function(PDO $db): void {
            cms_scheduler_title_audit_snapshot_inside($db,time());
            cms_scheduler_title_repair_snapshot_inside($db,time());
            $db->exec('DELETE FROM core_title_index_state');
            if($db->query('SELECT 1 FROM core_title_index_postings LIMIT 1')->fetchColumn()!==false)
                throw new RuntimeException('Snapshot projection cleanup failed.');
        });
        // Eliminate deleted credentials and derived postings from free pages of the snapshot.
        $check->exec('VACUUM');
        if (cms_sqlite_schema_version($check)!==$version) throw new RuntimeException('Snapshot schema changed.');
        cms_core_verify_schema($check,$version);
        cms_db_integrity($check);
        $check=null;
        $file=fopen($path,'r+b');
        if (!$file) throw new RuntimeException('Cannot open snapshot.');
        try {if (!fsync($file)) throw new RuntimeException('Cannot sync snapshot.');}
        finally {fclose($file);}
        clearstatcache(true,$path);
        $size=filesize($path);$digest=hash_file('sha256',$path);
        if (!is_int($size)||$size<=0||!is_string($digest)) throw new RuntimeException('Cannot verify snapshot bytes.');
        return ['schema'=>$version,'bytes'=>$size,'sha256'=>$digest];
    } catch (Throwable $e) {if (is_file($path)&&!is_link($path)) unlink($path);throw $e;}
    finally {umask($mask);}
}
function cms_db_snapshot(): string {
    $path=sps_private_area('core-backups').'/core-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)).'.sqlite3';
    cms_db_snapshot_file(cms_db(),$path);return basename($path);
}
