<?php
// SPDX-License-Identifier: MIT
// Reconstruct current baseline lifecycle rows from deployed schema evidence,
// never from archive metadata. Qualification only: this does not authorize
// installation, activation, forward migration or a production database.
require_once __DIR__.'/portable-plan.php';
require_once __DIR__.'/postgresql/recovery.php';

require_once __DIR__.'/baseline-receipts.php';

final class CmsPortableLifecycleFixture {
    private static function guard(PDO $db,CmsPortableDataPlan $plan,?array $reference,?array &$snapshot=null): string {
        if(PHP_SAPI!=='cli'||!$db->inTransaction()||$plan->physical->version!==CMS_DB_BASE||
            CMS_DB_BASE!==CMS_DB_SCHEMA)
            throw new DomainException('Current isolated lifecycle baseline required.');
        if(CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter) {
            cms_pg_fixture_exclusive_inside($db);
            if($reference===null) throw new DomainException('Independent PostgreSQL schema receipt required.');
            $snapshot=$plan->verifyPostgresqlInside($db,$reference);
            return 'postgresql';
        }
        if($reference!==null) throw new DomainException('Unexpected PostgreSQL receipt for SQLite.');
        $plan->verifySqliteInside($db);
        return 'sqlite';
    }
    // Reconstruct metadata in the same transaction as data and identities.
    public static function rebuildInside(PDO $db,CmsPortableDataPlan $plan,?array $reference,int $at): array {
        CmsDatabaseBaselineReceipts::rebuildFixtureInside($db,$plan,$reference,$at);
        return self::verifyInside($db,$plan,$reference,$at);
    }
    public static function verifyInside(PDO $db,CmsPortableDataPlan $plan,?array $reference,?int $at=null): array {
        $engine=self::guard($db,$plan,$reference,$snapshot);
        $want=CmsDatabaseBaselineReceipts::derive($db,$plan->physical,$engine,$snapshot);
        $state=CmsDatabaseBaselineReceipts::verifyRows($db,$engine,$want,$at);
        $rows=$state['modules'];$receipts=$state['migrations'];$actual=$state['objects'];
        $ordinary=[];$pending=[];
        if($engine==='sqlite') {
            cms_core_verify_schema($db,CMS_DB_SCHEMA);
            $packages=cms_module_installation_packages();
            foreach($rows as $id=>$row) {
                // Unknown auxiliary families are not runtime-approved.
                if($want['auxiliary'][$id]) {$pending[]=$id;continue;}
                cms_module_check_receipts($db,$packages[$id],$row);
                $ordinary[]=$id;
            }
        } else $pending=array_keys($rows);
        return ['backend'=>$engine,'schema'=>CMS_DB_SCHEMA,'modules'=>count($rows),'objects'=>count($actual),
            'logical_receipts_sha256'=>cms_pg_schema_digest($receipts),'native_objects_sha256'=>cms_pg_schema_digest($actual),
            'auxiliary_sha256'=>cms_pg_schema_digest($want['auxiliary']),
            'ordinary_sqlite_receipts_verified'=>$ordinary,'runtime_lifecycle_pending'=>$pending,
            'install_authorized'=>false];
    }
}
