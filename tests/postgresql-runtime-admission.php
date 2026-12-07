<?php
// SPDX-License-Identifier: MIT
// Part of the local split-role lifecycle qualification. No production data.
if(!defined('CMS_PG_LIFECYCLE_TEST')) exit(2);

function lc_prepare_runtime_fixture(PDO $db,CmsPostgresqlSchemaPlan $plan,CmsPostgresqlSignedReceipt $receipt,CmsPostgresqlRoles $roles,array $context): void {
    $prepare=static fn(PDO $db)=>CmsPostgresqlRuntimeCandidate::prepareFixtureInside($db,$plan,$receipt,$roles,$context,1);
    lc_reject(fn()=>cms_transaction($db,$prepare),'open admission refuses baseline registration');
    $db->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT 0');
    try {
        $state=cms_transaction($db,$prepare);
        lc_check(array_keys($state['modules'])===array_keys($plan->modules)&&count($state['objects'])>0,'complete current baseline registered once');
        lc_reject(fn()=>cms_transaction($db,$prepare),'existing baseline cannot be replaced');
    } finally {$db->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT -1');}
}
function lc_runtime_admission_checks(PDO $client,PDO $admin,CmsPostgresqlSchemaPlan $plan,CmsPostgresqlSignedReceipt $receipt,CmsPostgresqlRoles $roles,array $context): void {
    $ids=array_keys($plan->modules);
    $run=static fn(callable $fn,bool $readOnly=false)=>CmsPostgresqlRuntimeCandidate::run($client,$plan,$receipt,$roles,$context,$fn,$readOnly);
    $registry=cms_module_raw_registry();$sample=array_values(array_intersect(['avatars','sitemap','payments'],$ids));
    $enabled=array_fill_keys($sample,true);
    $ready=static fn(PDO $db)=>cms_module_schema_status_many($ids,$db);
    $before=$client->query('SHOW search_path')->fetchColumn();
    lc_check(count(array_filter($ready($client),static fn($r)=>$r['status']==='error'))===count($ids),'no readiness outside verified scope');
    lc_check(cms_module_runtime_enabled_many($sample,$registry,$enabled,$client)===array_fill_keys($sample,false),'no activation outside verified scope');
    lc_reject(fn()=>CmsPostgresqlRuntimeCandidate::run($admin,$plan,$receipt,$roles,$context,static fn()=>null),'owner cannot enter runtime admission');
    lc_reject(fn()=>cms_transaction($client,static fn(PDO $db)=>cms_core_verify_schema($db,CMS_DB_SCHEMA)),'core receipt check requires runtime scope');
    require_once dirname(__DIR__).'/system/database/postgresql/health.php';
    $health=cms_pg_candidate_health($client,$plan,$receipt,$roles,$context);
    lc_check($health['mode']==='fixture'&&$health['schema_verified']&&$health['logical_schema']===CMS_DB_SCHEMA&&
        $health['installed_modules']===count($ids)&&$health['physical_integrity']===null&&!$health['site_qualified'],'read-only health evidence is not site admission');
    lc_check($health['stats']['connections']>=1&&!$client->inTransaction(),'aggregate PostgreSQL counters and closed transaction');
    lc_reject(fn()=>cms_pg_candidate_health($admin,$plan,$receipt,$roles,$context),'health cannot bypass restricted-role admission');
    $reader=$run(static function(PDO $db) use($ids,$sample,$registry,$enabled,$ready) {
        cms_core_verify_schema($db,CMS_DB_SCHEMA);
        lc_reject(fn()=>cms_core_verify_schema($db,CMS_DB_SCHEMA-1),'wrong current baseline refused');
        $rows=$ready($db);
        foreach($ids as $id) lc_check(($rows[$id]['status']??null)==='ready','ordinary module schema status: '.$id);
        lc_check(cms_module_runtime_enabled_many($sample,$registry,$enabled,$db)===$enabled,'ordinary batch module readiness');
        foreach($sample as $id) {
            lc_check(cms_module_runtime_enabled($id,$registry,$enabled,$db),'ordinary single module readiness: '.$id);
            cms_module_prepare_inside($db,$id);
            lc_reject(fn()=>cms_module_prepare_one($db,cms_module_package($id),true),'runtime cannot upgrade module');
        }
        lc_check($db->query('SHOW transaction_read_only')->fetchColumn()==='on','native read-only transaction');
        $reader=new CmsModuleSchemaRead($db);$reader->installed($ids[0]);
        return $reader;
    },true);
    lc_check($client->query('SHOW search_path')->fetchColumn()===$before,'local schema path restored');
    $run(static function(PDO $db) use($reader,$ids) {
        lc_reject(fn()=>$reader->installed($ids[0]),'stale module projection cannot cross transactions');
    });
    try {
        $run(static fn(PDO $db)=>$db->exec("UPDATE cms_site.core_write_scopes SET generation=generation+1 WHERE scope_key='legacy'"),true);
        throw new LogicException('Read-only admission unexpectedly wrote data.');
    } catch(PDOException $e) {lc_check(($e->errorInfo[0]??null)==='25006','read-only admission rejects writes');}
    lc_reject(fn()=>$run(static function(PDO $db) {
        $db->exec("SET LOCAL search_path TO pg_catalog,pg_temp");
        cms_core_verify_schema($db,CMS_DB_SCHEMA);
    }),'changed search path invalidates admission');
    lc_reject(fn()=>$run(static function(PDO $db) {
        $db->exec("SET LOCAL skybridge.runtime_admission TO ''");
        cms_core_verify_schema($db,CMS_DB_SCHEMA);
    }),'changed transaction marker invalidates admission');
    lc_check(!$client->inTransaction()&&$client->query('SHOW search_path')->fetchColumn()===$before,'failed scope rolled back and cleared');
    // Simulate owner-side metadata corruption in the disposable test DB,
    // with an independent retained value. Runtime must reject before any
    // callback is invoked even though the physical DDL is unchanged.
    $id=$ids[0];$row=cms_query($admin,'SELECT sha256 FROM cms_site.core_module_migrations WHERE module_id=?',[$id])->fetchColumn();
    if(!is_string($row)) throw new LogicException('Baseline receipt missing.');
    cms_query($admin,'UPDATE cms_site.core_module_migrations SET sha256=? WHERE module_id=?',[str_repeat('f',64),$id])->closeCursor();
    try {
        $called=false;
        lc_reject(function() use($run,&$called) {$run(static function() use(&$called) {$called=true;});},'forged logical receipt denies admission');
        lc_check(!$called,'no operation invoked after denied admission');
    } finally {cms_query($admin,'UPDATE cms_site.core_module_migrations SET sha256=? WHERE module_id=?',[$row,$id])->closeCursor();}
    lc_check(count(array_filter($run($ready,true),static fn($r)=>$r['status']==='ready'))===count($ids),'corrected metadata requires new verified transaction');
}
