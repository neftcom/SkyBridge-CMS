<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/format.php';
require_once __DIR__.'/integrity.php';
require_once dirname(__DIR__).'/db-maintenance.php';

// A fresh observation never initializes the application database, reads
// credentials or changes its permissions. A failed open is not corruption.
function cms_diag_db_probe_empty(): array {
    return array_fill_keys(['db_probe_state','db_probe_ms','db_private_mode','db_quick_check','db_full_check',
        'db_foreign_keys','db_schema','db_version','db_bytes','db_reusable_bytes','db_module_schema','db_smoke','db_title_index'],cms_diag_fact('unavailable'));
}
function cms_diag_db_probe_result(array &$facts,string $state): void {
    $status=match($state) {
        'checked'=>'ok','missing','busy','locked','runtime-unsupported'=>'warning',
        'invalid-location','invalid-layout','unprotected','corrupt','capacity'=>'error',
        default=>'unavailable'
    };
    if(cms_diag_db_probe_state($state)===null) throw new LogicException('Invalid database probe state.');
    $facts['db_probe_state']=cms_diag_fact($status,$state);
}
function cms_diag_db_probe(bool $full=false): array {
    $start=hrtime(true);$facts=cms_diag_db_probe_inside($full);
    $facts['db_probe_ms']=cms_diag_fact('ok',max(0,(int)round((hrtime(true)-$start)/1000000)));
    return $facts;
}
// One attempt duration includes connection and checks, not per-query latency.
function cms_diag_db_probe_inside(bool $full): array {
    $facts=cms_diag_db_probe_empty();
    if(!$full) unset($facts['db_smoke'],$facts['db_title_index']);
    $check=$full?'db_full_check':'db_quick_check';
    try {
        // cms_db_exists resolves the fixed protected path and rejects links,
        // including linked ancestor directories; never follow another DB.
        try {$exists=cms_db_exists();$path=cms_db_path();}
        catch(Throwable) {cms_diag_db_probe_result($facts,'invalid-location');return $facts;}
        if(!$exists) {
            cms_diag_db_probe_result($facts,'missing');$facts[$check]=cms_diag_fact('warning',false);return $facts;
        }
        clearstatcache(true,$path);$mode=@fileperms($path);
        if($mode===false) {cms_diag_db_probe_result($facts,'io');return $facts;}
        $private=($mode&0077)===0;$facts['db_private_mode']=cms_diag_fact($private?'ok':'error',$private);
        if(!$private) {cms_diag_db_probe_result($facts,'unprotected');return $facts;}
        if(!cms_database_adapter('sqlite')->available()) {cms_diag_db_probe_result($facts,'driver-unavailable');return $facts;}
        $db=cms_db_open_readonly();
        if(!cms_sqlite_supported(cms_database_adapter('sqlite')->version($db))) {
            cms_diag_db_probe_result($facts,'runtime-unsupported');return $facts;
        }
        $r=cms_db_maintenance_report($db,$full,$full,$full);
        $facts[$check]=cms_diag_fact($r['integrity']?'ok':'error',$r['integrity']);
        $facts['db_foreign_keys']=cms_diag_fact($r['foreign_keys']?'ok':'error',$r['foreign_keys']);
        if($r['schema']!==null) $facts['db_schema']=cms_diag_fact($r['schema']?'ok':'error',$r['schema']);
        $facts['db_version']=cms_diag_fact($r['version']===CMS_DB_SCHEMA?'ok':'warning',$r['version']);
        $facts['db_bytes']=cms_diag_fact('ok',$r['bytes']);
        $facts['db_reusable_bytes']=cms_diag_fact('ok',$r['reusable_bytes']);
        if(($m=cms_diag_db_module_counts($r['modules']??null))!==null)
            $facts['db_module_schema']=cms_diag_fact($m['invalid']?'error':($m['unavailable']?'unavailable':($m['pending']?'warning':'ok')),$m);
        if(($smoke=cms_diag_smoke_public($r['smoke']??null))!==null)
            $facts['db_smoke']=cms_diag_fact(cms_diag_smoke_status($smoke),$smoke);
        if(($index=cms_diag_title_index_counts($r['title_index']??null))!==null)
            $facts['db_title_index']=cms_diag_fact(($index['missing']||$index['stale']||$index['mismatch'])?'warning':'ok',$index);
        cms_diag_db_probe_result($facts,'checked');
    } catch(Throwable $e) {
        $state=cms_database_failure_class($e);
        cms_diag_db_probe_result($facts,cms_diag_db_probe_state($state)??'unknown');
        if($state==='corrupt') $facts[$check]=cms_diag_fact('error',false);
    } finally {unset($db);}
    return $facts;
}
// CLI-only emergency read path: no scheduler setting, site authentication,
// AI connection, outbound request, archive extraction or history write.
function cms_diag_db_emergency(): array {
    if(PHP_SAPI!=='cli') throw new DomainException('CLI emergency check required.');
    try {sps_storage_assert_layout();$layout=true;} catch(Throwable) {$layout=false;}
    if($layout) {
        $facts=cms_diag_db_probe(true)+cms_diag_backup_facts(false);
    } else {
        $facts=cms_diag_db_probe_empty();cms_diag_db_probe_result($facts,'invalid-layout');
    }
    $ok=static fn(string $id)=>($facts[$id]['status']??null)==='ok'&&($facts[$id]['value']??null)===true;
    $checked=$ok('db_private_mode')&&$ok('db_full_check')&&$ok('db_foreign_keys')&&$ok('db_schema')&&
        ($facts['db_version']['status']??null)==='ok'&&($facts['db_module_schema']['status']??null)==='ok'&&($facts['db_smoke']['status']??null)==='ok';
    return ['schema'=>'cms.database.emergency','version'=>1,'checked_at'=>time(),'engine'=>'sqlite',
        'status'=>$checked?'DATABASE_CHECKED':'ATTENTION','facts'=>$facts,'actions'=>cms_diag_db_actions($facts),
        'backup_verified'=>false,'ai_called'=>false,'site_qualified'=>false];
}
