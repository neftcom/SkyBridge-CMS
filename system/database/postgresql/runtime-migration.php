<?php
// SPDX-License-Identifier: MIT
// Admission of a migrated generation in the disposable local matrix only.
// The trusted controller pins the signing key, cluster, native binding and
// candidate OID. Neither the database nor a package chooses its own proof.
require_once __DIR__.'/receipt.php';

final class CmsPostgresqlMigratedReceipt {
    public const DOMAIN="SkyBridge PostgreSQL migrated runtime admission v1\n";
    public const MAX_BYTES=16384;
    private function __construct(private readonly array $payload) {}
    public function __serialize(): array {throw new LogicException('Use verified migrated runtime evidence.');}
    public function __unserialize(array $value): void {throw new LogicException('Use verified migrated runtime evidence.');}

    public static function context(array $baselineContext,CmsPostgresqlSchemaPlan $plan,
        CmsPostgresqlSignedReceipt $baseline,array $generation): array {
        if(PHP_SAPI!=='cli'||$plan->version!==70||CMS_DB_BASE!==69||CMS_DB_SCHEMA!==70||
            $baselineContext['database']!=='cms_adapter_fixture'||
            $baselineContext['roles']!==['owner'=>'cms_fixture_owner','runtime'=>'cms_fixture_runtime']||
            array_keys($generation)!==['cluster_id','candidate_oid','operation_id','offer_sha256','generation_sha256']||
            !is_string($generation['cluster_id'])||!preg_match('/^[1-9][0-9]{0,19}$/D',$generation['cluster_id'])||
            !is_int($generation['candidate_oid'])||$generation['candidate_oid']<1||$generation['candidate_oid']>=4294967296||
            !is_string($generation['operation_id'])||!preg_match('/^[a-f0-9]{32}$/D',$generation['operation_id']))
            throw new DomainException('Independent local migrated generation context required.');
        foreach(['offer_sha256','generation_sha256'] as $name)
            if(!is_string($generation[$name])||!preg_match('/^[a-f0-9]{64}$/D',$generation[$name]))
                throw new InvalidArgumentException('Invalid native generation identity.');
        return ['format'=>1,'purpose'=>'offline-migrated-runtime','backend'=>'postgresql',
            'baseline_context'=>$baselineContext,'source_schema'=>69,'target_schema'=>70,
            'baseline_sha256'=>hash('sha256',$baseline->bytes),'plan_sha256'=>$plan->sha256,
            'schema_sha256'=>$baseline->reference['schema_sha256']]+$generation;
    }

    public static function verify(string $wire,string $key,array $context,CmsPostgresqlSchemaPlan $plan,
        CmsPostgresqlSignedReceipt $baseline,array $generation): self {
        $expected=self::context($context,$plan,$baseline,$generation);
        $p=CmsSignedEvidence::verify($wire,$key,self::DOMAIN,self::MAX_BYTES);
        if(array_keys($p)!==[...array_keys($expected),'migration','completed_at']||
            array_diff_key($p,['migration'=>true,'completed_at'=>true])!==$expected||
            !is_array($p['migration'])||!is_int($p['completed_at'])||$p['completed_at']<1)
            throw new DomainException('Migrated runtime evidence context differs.');
        $m=$p['migration'];
        if(array_keys($m)!==['status','checkpoint_id','plan_id','logical_sha256','physical_sha256','state_sha256']||
            $m['status']!=='MIGRATED_FIXTURE_NOT_ADMITTED'||
            !is_string($m['checkpoint_id'])||!preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{16}$/D',$m['checkpoint_id'])||
            $m['logical_sha256']!==cms_core_migration_hashes(69,70)[70]||
            $m['physical_sha256']!==hash('sha256',$plan->ddl['system/database/postgresql/paid-entitlements.sql']))
            throw new DomainException('Migrated runtime receipt is not the reviewed forward plan.');
        foreach(['plan_id','state_sha256'] as $name)
            if(!is_string($m[$name])||!preg_match('/^[a-f0-9]{64}$/D',$m[$name]))
                throw new InvalidArgumentException('Invalid native migration digest.');
        return new self($p);
    }

    // Verify again at the actual runtime boundary. A candidate-name receipt
    // or a restored old generation cannot be admitted under the new name.
    public function bindInside(PDO $db,CmsPostgresqlSchemaPlan $plan,CmsPostgresqlSignedReceipt $baseline,
        CmsPostgresqlRoles $roles,array $context): void {
        cms_pg_schema_transaction($db);
        if(PHP_SAPI!=='cli'||$this->payload['baseline_context']!==$context||
            $context['roles']!==$roles->identity()||
            $this->payload['baseline_sha256']!==hash('sha256',$baseline->bytes)||
            $this->payload['plan_sha256']!==$plan->sha256||$plan->version!==70||
            $db->query("SELECT current_database()='cms_adapter_fixture' AND inet_server_addr() IS NULL
                AND session_user=current_user AND current_user='cms_fixture_runtime'")->fetchColumn()!==true||
            (int)$db->query('SELECT oid::bigint FROM pg_catalog.pg_database WHERE datname=current_database()')->fetchColumn()!==$this->payload['candidate_oid'])
            throw new DomainException('Migrated runtime generation differs.');
    }

    // Clean reconstruction and migrated provenance are different contracts.
    // The historical module timestamps remain untouched; only the exact
    // signed core migration/checkpoint row is accepted here.
    public function verifyRowsInside(PDO $db): array {
        cms_pg_schema_transaction($db);
        if(PHP_SAPI!=='cli'||$db->query("SELECT current_database()='cms_adapter_fixture'
            AND inet_server_addr() IS NULL AND session_user=current_user
            AND current_user='cms_fixture_runtime'")->fetchColumn()!==true||
            (int)$db->query('SELECT oid::bigint FROM pg_catalog.pg_database WHERE datname=current_database()')->fetchColumn()!==$this->payload['candidate_oid'])
            throw new DomainException('Migrated receipt connection differs.');
        $m=$this->payload['migration'];$at=$this->payload['completed_at'];
        $expected=[['version'=>70,'sha256'=>$m['logical_sha256'],'applied_at'=>$at,'checkpoint_id'=>$m['checkpoint_id']]];
        if($db->query('SELECT version,sha256,applied_at,checkpoint_id FROM cms_site.core_schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_ASSOC)!==$expected)
            throw new DomainException('Migrated core receipt differs.');
        $row=cms_query($db,'SELECT plan_id,source_schema,target_schema,completed_at FROM cms_site.core_database_updates WHERE checkpoint_id=?',
            [$m['checkpoint_id']])->fetch(PDO::FETCH_ASSOC);
        if($row!==['plan_id'=>$m['plan_id'],'source_schema'=>69,'target_schema'=>70,'completed_at'=>$at])
            throw new DomainException('Migrated database checkpoint differs.');
        return [70=>$m['logical_sha256']];
    }
}
