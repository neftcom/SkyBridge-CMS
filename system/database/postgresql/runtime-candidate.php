<?php
// SPDX-License-Identifier: MIT
// Scoped native application admission for qualified fixtures and fresh CLI setup.
require_once __DIR__.'/receipt.php';
require_once __DIR__.'/runtime-migration.php';
require_once dirname(__DIR__).'/baseline-receipts.php';

final class CmsPostgresqlRuntimeCandidate {
    private static ?WeakMap $active=null;
    private static ?PDO $setup=null;
    public static function setupConnection(): ?PDO {
        if(self::$setup!==null&&!self::$setup->inTransaction()) throw new LogicException('Installation transaction ended.');
        return self::$setup;
    }

    private static function fixtureInside(PDO $db): void {
        cms_pg_schema_transaction($db);
        if(PHP_SAPI!=='cli'||$db->query("SELECT current_database()='cms_adapter_fixture'
            AND inet_server_addr() IS NULL AND session_user=current_user
            AND NOT pg_is_in_recovery() AND pg_my_temp_schema()=0")->fetchColumn()!==true)
            throw new DomainException('Disposable local runtime qualification database required.');
    }
    // Register the exact selected baseline before opening runtime admission.
    // The same native receipt writer is used after a portable reconstruction.
    public static function prepareFixtureInside(PDO $db,CmsPostgresqlSchemaPlan $plan,CmsPostgresqlSignedReceipt $receipt,
        CmsPostgresqlRoles $roles,array $context,int $at): array {
        cms_pg_fixture_exclusive_inside($db);
        $receipt->verifyInside($db,$plan,$roles,$context,false);
        return CmsDatabaseBaselineReceipts::rebuildFixtureInside($db,$plan,$receipt->reference,$at);
    }
    // One verified schema/metadata snapshot per top-level operation. The
    // connection starts without a site search path; establish it locally.
    // Never leave admission or a cached projection attached to a connection
    // after commit, rollback or an exception. Trusted callbacks own no DDL.
    public static function run(PDO $db,CmsPostgresqlSchemaPlan $plan,CmsPostgresqlSignedReceipt $receipt,
        CmsPostgresqlRoles $roles,array $context,callable $operation,bool $readOnly=false,?CmsPostgresqlMigratedReceipt $migration=null): mixed {
        if(PHP_SAPI!=='cli'||!(CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter)||
            $db->inTransaction()||isset(self::$active[$db])||cms_database_backends()['postgresql']['installable'])
            throw new DomainException('Idle PostgreSQL fixture runtime connection required.');
        return cms_transaction($db,static function(PDO $db) use($plan,$receipt,$roles,$context,$operation,$readOnly,$migration): mixed {
            if($readOnly) $db->exec('SET TRANSACTION READ ONLY');
            $db->exec('SET LOCAL search_path TO pg_catalog,cms_site,pg_temp');
            self::fixtureInside($db);
            $snapshot=$receipt->verifyInside($db,$plan,$roles,$context);
            $want=CmsDatabaseBaselineReceipts::derive($db,$plan,'postgresql',$snapshot);
            if($migration!==null) $migration->bindInside($db,$plan,$receipt,$roles,$context);
            $state=CmsDatabaseBaselineReceipts::verifyRows($db,'postgresql',$want,null,$migration);
            return self::withStateInside($db,$plan,$roles,$state,$operation);
        });
    }
    public static function configureFreshInside(PDO $db,CmsPostgresqlSchemaPlan $plan,CmsPostgresqlRoles $roles,
        array $reference,array $composition,array $site,string $password,?array $sections=null): array {
        cms_pg_schema_transaction($db);
        if(PHP_SAPI!=='cli'||isset(self::$active[$db])||$plan->version!==CMS_DB_SCHEMA)
            throw new DomainException('Fresh PostgreSQL configuration requires a dedicated CLI transaction.');
        $db->exec('SET LOCAL search_path TO pg_catalog,cms_site,pg_temp');
        $roles->verifyInside($db);
        $snapshot=$plan->verifyInside($db,$reference);
        $state=CmsDatabaseBaselineReceipts::verifyRows($db,'postgresql',CmsDatabaseBaselineReceipts::derive($db,$plan,'postgresql',$snapshot));
        cms_database_reserve_writer($db);
        if($db->query('SELECT 1 FROM core_database_updates UNION ALL SELECT 1 FROM core_pages
            UNION ALL SELECT 1 FROM core_named_roles UNION ALL SELECT 1 FROM core_content_types
            UNION ALL SELECT 1 FROM core_navigation_groups LIMIT 1')->fetchColumn()!==false)
            throw new DomainException('Site content is already present.');
        return self::withStateInside($db,$plan,$roles,$state,static function(PDO $db) use($composition,$site,$password,$sections): array {
            if(self::$setup!==null) throw new LogicException('Installation transaction already active.');
            self::$setup=$db;
            try {return sps_install_pg_configure_inside($db,$composition,$site,$password,$sections);}
            finally {self::$setup=null;}
        });
    }
    private static function withStateInside(PDO $db,CmsPostgresqlSchemaPlan $plan,CmsPostgresqlRoles $roles,
        array $state,callable $operation): mixed {
        $objects=[];
        foreach($state['objects'] as $name=>$o) $objects[$name]=['type'=>$o['object_type'],'sha256'=>$o['sha256']];
        $nonce=bin2hex(random_bytes(24));
        cms_query($db,"SELECT pg_catalog.set_config('skybridge.runtime_admission',?,true)",[$nonce])->closeCursor();
        self::$active??=new WeakMap();
        self::$active[$db]=['nonce'=>$nonce,'role'=>$roles->runtime,'schema'=>$plan->version,'state'=>$state,
            'objects'=>$objects,'path'=>$db->query("SHOW search_path")->fetchColumn(),
            'readonly'=>$db->query("SHOW transaction_read_only")->fetchColumn()];
        try {
            $result=$operation($db);
            self::current($db);
            return $result;
        } finally {unset(self::$active[$db]);}
    }
    // The local nonce resets when the owning transaction ends. It is not a
    // credential and does not replace the independently signed receipt/role
    // check. It prevents stale PHP snapshots from becoming a later admission.
    public static function current(PDO $db): array {
        $scope=self::$active[$db]??null;
        if($scope===null&&class_exists('CmsPostgresqlSiteDatabase',false)&&($site=CmsPostgresqlSiteDatabase::scope($db))!==null) return $site;
        if(!$db->inTransaction()||$scope===null)
            throw new DomainException('No verified PostgreSQL runtime scope.');
        $r=$db->query("SELECT pg_catalog.current_setting('skybridge.runtime_admission',true) AS nonce,
            pg_catalog.current_setting('search_path') AS path, current_user AS role,session_user AS session_role,
            pg_catalog.current_setting('transaction_isolation') AS isolation,
            pg_catalog.current_setting('transaction_read_only') AS readonly")->fetch();
        if(!$r||$r['nonce']!==$scope['nonce']||$r['path']!==$scope['path']||
            $r['role']!==$scope['role']||$r['session_role']!==$scope['role']||
            $r['isolation']!=='serializable'||$r['readonly']!==$scope['readonly'])
            throw new DomainException('Verified PostgreSQL transaction scope changed.');
        return $scope;
    }
    public static function verifyModule(PDO $db,array $package,array $installed,?string $stage=null): void {
        $state=self::current($db)['state'];$id=$package['id'];
        $m=$state['modules'][$id]??null;$step=$state['migrations'][$id]??null;
        if($stage!==null||$m===null||$step===null||
            ($installed['module_id']??null)!==$id||($installed['table_prefix']??null)!==$m['table_prefix']||
            ($installed['storage']??null)!==$m['storage']||(int)($installed['version']??0)!==$m['version']||
            $package['storage']!==$m['storage']||cms_module_schema_base($package)!==$m['version']||
            $package['schema_version']!==$m['version']||!empty($package['schema_steps'])||
            !hash_equals($step['sha256'],cms_module_receipt_hash($package,$m['version'])))
            throw new DomainException('Module is not in the verified PostgreSQL baseline.');
    }
}
