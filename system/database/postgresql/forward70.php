<?php
// SPDX-License-Identifier: MIT
// Reviewed forward migration on a separately restored, closed candidate.
// No production enrolment, caller SQL, downgrade or active-DB mutation.
require_once __DIR__.'/update-archive.php';

final class CmsPostgresqlForward70 {
    private const ENTITLEMENTS='entitlement_id,receipt_sha256,account_id,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,expires_at,units_total,units_left,revoked_at,revoke_reason,revoke_receipt_sha256';
    private const USES='request_key,entitlement_id,used_at';
    private const FUNCTIONS=['core_paid_terms_immutable_fn','core_paid_account_immutable_fn',
        'core_paid_revoke_terminal_fn','core_paid_balance_no_credit_fn','core_paid_use_guard_fn',
        'core_paid_use_debit_fn','core_paid_use_immutable_fn'];

    private static function equal(PDO $db,string $a,string $b): void {
        // Both directions preserve multiplicity and compare native typed
        // values, including NULL, without a PHP float/string conversion.
        if($db->query("SELECT EXISTS(($a EXCEPT ALL $b) UNION ALL ($b EXCEPT ALL $a))")->fetchColumn()!==false)
            throw new DomainException('Migrated historical rows differ.');
    }

    // The caller owns a serializable transaction. The target baseline
    // must have been derived independently on a clean schema-70 fixture.
    public static function migrateInside(PDO $db,CmsPostgresqlSchemaPlan $old,CmsPostgresqlSchemaPlan $target,
        CmsPostgresqlSignedReceipt $sourceBaseline,array $sourceContext,
        CmsPostgresqlSignedReceipt $candidateBaseline,array $candidateContext,
        CmsPostgresqlSignedReceipt $targetBaseline,CmsPostgresqlRoles $roles,
        string $operation,string $offerSha,string $publicKey,string $sourceStateWire,
        string $checkpoint,int $at,int $bytesBudget,int $rowBudget,int $pageRows=16): array {
        cms_pg_fixture_exclusive_inside($db);
        if($old->version!==69||$target->version!==70||CMS_DB_SCHEMA!==70||CMS_DB_BASE!==69||
            $old->modules!==$target->modules||
            $old->sha256!==CmsPostgresqlSchemaPlan::historical69Fixture(array_keys($old->modules))->sha256||
            $target->sha256!==CmsPostgresqlSchemaPlan::create(array_keys($target->modules))->sha256||
            $sourceContext['database']!=='cms_adapter_fixture'||
            $candidateContext!==array_replace($sourceContext,['database'=>'cms_adapter_fixture_candidate'])||
            $db->query('SELECT current_database()')->fetchColumn()!==$candidateContext['database']||
            $sourceBaseline->reference!==$candidateBaseline->reference||
            !preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{16}$/D',$checkpoint)||$at<1)
            throw new DomainException('Exact isolated forward migration context required.');
        // Verify the source signature against independently pinned context,
        // then require the separate restored candidate to match every row
        // and sequence before allowing any DDL.
        $source=CmsPostgresqlUpdateState::verify($sourceStateWire,$publicKey,$old,$sourceBaseline,
            $roles,$sourceContext,$operation,$offerSha);
        $before=$source->payload['state'];
        $observed=CmsPostgresqlUpdateState::captureInside($db,$old,$candidateBaseline,$roles,$candidateContext,
            $bytesBudget,$rowBudget,$pageRows);
        if($observed!==$before) throw new DomainException('Restored source generation changed.');
        // Validate the target signature independently, before the schema
        // exists. An old source receipt is never accepted as target evidence.
        CmsPostgresqlSignedReceipt::verify($targetBaseline->bytes,$publicKey,$candidateContext,$target);
        $db->exec('SET LOCAL search_path TO cms_site,pg_catalog,pg_temp');
        if($db->query('SELECT 1 FROM core_schema_migrations LIMIT 1')->fetchColumn()!==false||
            cms_query($db,'SELECT 1 FROM core_database_updates WHERE checkpoint_id=?',[$checkpoint])->fetchColumn()!==false)
            throw new DomainException('Historical migration or checkpoint already recorded.');
        $path='system/database/postgresql/paid-entitlements.sql';
        $ddl=$target->ddl[$path];$marker='CREATE FUNCTION core_service_trial_terms_immutable_fn()';
        if(substr_count($ddl,$marker)!==1) throw new LogicException('Reviewed physical migration boundary differs.');
        $cut=strpos($ddl,$marker);
        // Keep the old typed tables within the transaction. Moving them
        // preserves rows and releases names of owned indexes/constraints.
        // No CASCADE, disabled FK, or change to other application tables.
        $db->exec('CREATE SCHEMA cms_migration_fixture;
            ALTER TABLE cms_site.core_paid_uses SET SCHEMA cms_migration_fixture;
            ALTER TABLE cms_site.core_paid_entitlements SET SCHEMA cms_migration_fixture;
            CREATE TABLE cms_migration_fixture.previous_updates AS TABLE cms_site.core_database_updates');
        $db->exec(substr($ddl,0,$cut));
        $ent=self::ENTITLEMENTS;$uses=self::USES;
        $db->exec("INSERT INTO cms_site.core_paid_entitlements($ent)
            SELECT $ent FROM cms_migration_fixture.core_paid_entitlements;
            INSERT INTO cms_site.core_paid_uses($uses)
            SELECT $uses FROM cms_migration_fixture.core_paid_uses");
        // Install business triggers only after historical usage has been
        // copied. Replaying a historical debit would corrupt paid balances.
        self::equal($db,"SELECT $ent FROM cms_site.core_paid_entitlements",
            "SELECT $ent FROM cms_migration_fixture.core_paid_entitlements");
        self::equal($db,"SELECT $uses FROM cms_site.core_paid_uses",
            "SELECT $uses FROM cms_migration_fixture.core_paid_uses");
        if($db->query("SELECT EXISTS(SELECT 1 FROM cms_site.core_service_trials
            UNION ALL SELECT 1 FROM cms_site.core_paid_entitlements WHERE grant_source<>'payment'
                OR trial_grant_id IS NOT NULL OR trial_subject_id IS NOT NULL
            UNION ALL SELECT 1 FROM cms_site.core_paid_uses WHERE service_id IS NOT NULL
                OR resource_kind IS NOT NULL OR resource_id IS NOT NULL)")->fetchColumn()!==false)
            throw new DomainException('Migration fabricated new rights or usage scope.');
        $db->exec('DROP TABLE cms_migration_fixture.core_paid_uses;
            DROP TABLE cms_migration_fixture.core_paid_entitlements');
        foreach(self::FUNCTIONS as $name)
            $db->exec('DROP FUNCTION cms_site.'.cms_pg_identifier($name).'()');
        $db->exec(substr($ddl,$cut));
        $roles->applyFixtureInside($db);
        $targetBaseline->verifyInside($db,$target,$roles,$candidateContext,false);
        $logical=cms_core_migration_hashes(69,70)[70];
        $physical=hash('sha256',$ddl);
        $planId=cms_pg_schema_digest(['format'=>1,'source_schema'=>69,'target_schema'=>70,
            'operation_id'=>$operation,'offer_sha256'=>$offerSha,'checkpoint_id'=>$checkpoint,
            'source_plan_sha256'=>$old->sha256,'target_plan_sha256'=>$target->sha256,
            'before_state_sha256'=>hash('sha256',$source->bytes),'logical_sha256'=>$logical,'physical_sha256'=>$physical]);
        cms_query($db,'INSERT INTO cms_site.core_schema_migrations(version,sha256,applied_at,checkpoint_id) VALUES(70,?,?,?)',
            [$logical,$at,$checkpoint])->closeCursor();
        cms_query($db,'INSERT INTO cms_site.core_database_updates(checkpoint_id,plan_id,source_schema,target_schema,completed_at) VALUES(?,?,69,70,?)',
            [$checkpoint,$planId,$at])->closeCursor();
        // Keep all prior update history. The new checkpoint is the only
        // permitted extra database-update row.
        $quoted=$db->quote($checkpoint);
        self::equal($db,"SELECT * FROM cms_site.core_database_updates WHERE checkpoint_id<>$quoted",
            'SELECT * FROM cms_migration_fixture.previous_updates');
        $row=cms_query($db,'SELECT plan_id,source_schema,target_schema,completed_at FROM cms_site.core_database_updates WHERE checkpoint_id=?',
            [$checkpoint])->fetch(PDO::FETCH_ASSOC);
        if($row!==['plan_id'=>$planId,'source_schema'=>69,'target_schema'=>70,'completed_at'=>$at]||
            $db->query('SELECT version,sha256,applied_at,checkpoint_id FROM cms_site.core_schema_migrations')->fetchAll(PDO::FETCH_ASSOC)!==
                [['version'=>70,'sha256'=>$logical,'applied_at'=>$at,'checkpoint_id'=>$checkpoint]])
            throw new DomainException('Migration receipt readback differs.');
        $db->exec('DROP TABLE cms_migration_fixture.previous_updates; DROP SCHEMA cms_migration_fixture');
        $after=CmsPostgresqlUpdateState::captureInside($db,$target,$targetBaseline,$roles,$candidateContext,
            $bytesBudget,$rowBudget,$pageRows);
        $changed=['core_paid_entitlements','core_paid_uses','core_schema_migrations','core_database_updates'];
        foreach($before['tables'] as $name=>$entry)
            if(!in_array($name,$changed,true)&&($after['tables'][$name]??null)!==$entry)
                throw new DomainException('Unrelated data changed during migration.');
        if($after['sequences']!==$before['sequences']||
            $after['tables']['core_service_trials']['rows']!==0||
            $after['tables']['core_paid_entitlements']['rows']!==$before['tables']['core_paid_entitlements']['rows']||
            $after['tables']['core_paid_uses']['rows']!==$before['tables']['core_paid_uses']['rows']||
            $after['tables']['core_schema_migrations']['rows']!==1||
            $after['tables']['core_database_updates']['rows']!==$before['tables']['core_database_updates']['rows']+1)
            throw new DomainException('Migration data or sequence inventory differs.');
        return ['status'=>'MIGRATED_FIXTURE_NOT_ADMITTED','checkpoint_id'=>$checkpoint,'plan_id'=>$planId,
            'logical_sha256'=>$logical,'physical_sha256'=>$physical,'state_sha256'=>cms_pg_schema_digest($after)];
    }
}
