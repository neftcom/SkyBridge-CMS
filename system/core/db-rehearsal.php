<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/backup-recovery.php';
require_once __DIR__.'/diagnostics/database-policy.php';

// A restore rehearsal never opens the live DB and never activates the copy.
// Reuse existing sealed staging and archive verifiers; only a newly created
// random recovery directory may be removed by this operation.
function cms_db_rehearsal_report(string $name,string $source): array {
    if(PHP_SAPI!=='cli'||!preg_match('/^rehearsal-[a-f0-9]{32}$/D',$name)||!in_array($source,['checkpoint','archive'],true))
        throw new InvalidArgumentException('Disposable rehearsal identity required.');
    $root=sps_data_path('temp/restore/'.$name);$file=$root.($source==='checkpoint'?'/site.sqlite3':'/data/private/core/site.sqlite3');
    if(!is_dir($root)||realpath($root)!==$root||(fileperms($root)&0077)!==0||
        !is_file($file)||realpath($file)!==$file||(fileperms($file)&0077)!==0)
        throw new RuntimeException('Private staged database required.');
    cms_db_checkpoint_no_sidecars($file);
    $before=cms_file_measure_regular($file);
    $db=cms_db_connect($file,true);
    try {
        cms_db_require_version($db);
        $report=cms_db_maintenance_report($db,true,true,true);
        $modules=cms_diag_db_module_counts($report['modules']??null);
        $checks=['integrity'=>$report['integrity'],'foreign_keys'=>$report['foreign_keys'],
            'core_schema'=>$report['schema']===true&&$report['version']===CMS_DB_SCHEMA,
            'module_schema'=>$modules!==null&&!$modules['invalid']&&!$modules['pending']&&!$modules['unavailable'],
            'functional_sample'=>($smoke=cms_diag_smoke_public($report['smoke']??null))!==null?cms_diag_smoke_status($smoke)==='ok':null];
        if($checks['integrity']&&$checks['foreign_keys']&&$checks['core_schema']) {
            // Fixed read-only application smoke checks, including all retained
            // workspace payloads. A physical integrity check alone is not enough.
            require_once __DIR__.'/workspace-storage.php';
            cms_rollback_snapshot($db,static function(PDO $db) use(&$checks): void {
                $checks['credentials_revoked']=true;
                foreach(['core_account_challenges','core_user_sessions','core_native_device_requests','core_native_grants','core_native_refresh_spent'] as $table)
                    if($db->query('SELECT 1 FROM '.$table.' LIMIT 1')->fetchColumn()!==false) $checks['credentials_revoked']=false;
                if($db->query("SELECT 1 FROM sqlite_schema WHERE name='mod_ai_chat__guest_sessions' AND type='table'")->fetchColumn()!==false&&
                    $db->query('SELECT 1 FROM mod_ai_chat__guest_sessions LIMIT 1')->fetchColumn()!==false) $checks['credentials_revoked']=false;
                try {cms_workspace_verify_storage($db);$checks['workspace_payloads']=true;}
                catch(RuntimeException|DomainException) {$checks['workspace_payloads']=false;}
            });
        } else $checks+=['credentials_revoked'=>null,'workspace_payloads'=>null];
    } finally {unset($db);}
    cms_db_checkpoint_no_sidecars($file);
    $checks['unchanged_copy']=cms_file_measure_regular($file)===$before;
    return ['schema'=>'cms.database.rehearsal','version'=>1,'checked_at'=>time(),'source'=>$source,
        'status'=>in_array(false,$checks,true)||in_array(null,$checks,true)?'ATTENTION':'ISOLATED_CHECKS_PASSED',
        'database_schema'=>$report['version'],'modules'=>$modules,'checks'=>$checks,'site_qualified'=>false,'activated'=>false];
}
function cms_db_rehearse(string $source,string $id): array {
    if(PHP_SAPI!=='cli'||!in_array($source,['checkpoint','archive'],true)) throw new InvalidArgumentException('CLI rehearsal source required.');
    if($source==='checkpoint') cms_db_checkpoint_id($id);else sps_backup_id($id);
    $name='rehearsal-'.bin2hex(random_bytes(16));$path=sps_data_path('temp/restore/'.$name);$created=false;
    try {
        if($source==='checkpoint') {
            cms_db_checkpoint_stage($id,$name);$created=true;
        } else {
            $receipt=cms_recovery_stage_full($id,$name);$created=true;
            $verified=cms_recovery_verify_stage($name);
            if($verified['inventory']!==$receipt['inventory']) throw new RuntimeException('Recovery inventory changed.');
        }
        return cms_db_rehearsal_report($name,$source);
    } finally {
        if($created) sps_backup_remove_tree($path);
    }
}
