<?php
// SPDX-License-Identifier: MIT
// One deployed forward migration chain. No archive or HTTP input supplies SQL.
// Keep the admitted schema 69 as the migration base. Clean installations use
// the current DDL; verified temporary packages supply the forward steps.
const CMS_DB_BASE=69;
require_once dirname(__DIR__).'/database/sqlite.php';
require_once __DIR__.'/schema-locale.php';
require_once __DIR__.'/schema-update-source.php';
function cms_core_read_sql(string $relative): string {
    $path=__DIR__.'/'.$relative;
    if (!is_file($path)||realpath($path)!==$path||!is_readable($path)) throw new RuntimeException('Missing core schema file.');
    $sql=file_get_contents($path);
    if (!is_string($sql)||trim($sql)==='') throw new RuntimeException('Empty core schema file.');
    return $sql;
}
function cms_core_base_sql(): array {
    $files=['schema.sql','module-store.sql','access-schema.sql','content-schema.sql','content-language.sql',
        'site-sections.sql','content-pages.sql','content-access.sql','content-delivery.sql','content-import.sql','branding.sql','project-groups.sql','workspaces.sql','paid-entitlements.sql'];
    $sql=array_map('cms_core_read_sql',$files);
    // One current logical baseline; the derived index is core-owned.
    $path=dirname(__DIR__).'/database/title-index-sqlite.sql';
    if(!is_file($path)||realpath($path)!==$path||!is_readable($path))
        throw new RuntimeException('Missing title index schema source.');
    $index=file_get_contents($path);
    if(!is_string($index)||trim($index)==='') throw new RuntimeException('Empty title index schema source.');
    $sql[]=$index;
    return $sql;
}
function cms_core_schema_contract(): array {
    static $contract=null;
    if ($contract!==null) return $contract;
    $raw=cms_core_read_sql('schema-contract.json');$c=json_decode($raw,true,128,JSON_THROW_ON_ERROR);
    if (!is_array($c)||($c['format']??null)!==1||($c['base']??null)!==CMS_DB_BASE||
        ($c['target']??null)!==CMS_DB_SCHEMA||!is_array($c['steps']??null)||!is_array($c['objects']??null)||
        count($c['steps'])!==CMS_DB_SCHEMA-CMS_DB_BASE) throw new RuntimeException('Invalid core schema contract.');
    for($v=CMS_DB_BASE+1;$v<=CMS_DB_SCHEMA;++$v)
        if (!cms_update_digest($c['steps'][$v]??null)) throw new RuntimeException('Missing core migration digest.');
    return $contract=$c;
}
function cms_core_migration_hashes(int $from,int $to=CMS_DB_SCHEMA): array {
    if ($from<CMS_DB_BASE||$to>CMS_DB_SCHEMA||$from>$to) throw new DomainException('Unsupported database schema or downgrade.');
    $c=cms_core_schema_contract();$out=[];
    for($v=$from+1;$v<=$to;++$v) $out[$v]=$c['steps'][$v];
    return $out;
}
function cms_core_migration_steps(int $from,int $to=CMS_DB_SCHEMA): array {
    $out=[];
    foreach(cms_core_migration_hashes($from,$to) as $v=>$sha)
        $out[$v]=['sql'=>cms_update_sql('core/'.sprintf('%06d',$v).'.sql',$sha),'sha256'=>$sha];
    return $out;
}
function cms_core_check_receipts(PDO $db,int $version): void {
    if(CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter) {
        require_once dirname(__DIR__).'/database/postgresql/runtime-candidate.php';
        if(CmsPostgresqlRuntimeCandidate::current($db)['schema']!==$version)
            throw new DomainException('PostgreSQL runtime baseline differs.');
        return;
    }
    $steps=cms_core_migration_hashes(CMS_DB_BASE,$version);
    $rows=$db->query('SELECT version,sha256 FROM core_schema_migrations ORDER BY version')->fetchAll();
    if (count($rows)!==count($steps)) throw new RuntimeException('Incomplete core migration receipts.');
    foreach($rows as $row) {
        $step=$steps[(int)$row['version']]??null;
        if ($step===null||!hash_equals($step,$row['sha256'])) throw new RuntimeException('Core migration receipt mismatch.');
    }
    // The development baseline is consolidated before the first release.
    // Do not open an incompatible experimental baseline as if it were current.
    try {$db->query('SELECT chat_group_id,chat_private FROM core_group_records LIMIT 0');$db->query('SELECT role,visible_after,read_through FROM core_group_memberships LIMIT 0');$db->query('SELECT translation_page_uid FROM core_history_snapshots LIMIT 0');$db->query('SELECT device_hash FROM core_native_device_requests LIMIT 0');$db->query('SELECT refresh_hash FROM core_native_grants LIMIT 0');$db->query('SELECT token_hash FROM core_native_refresh_spent LIMIT 0');$db->query('SELECT result_sha256,checkpoint_sha256,steps,payload_bytes FROM core_calculation_items LIMIT 0');$db->query('SELECT entitlement_id,units_left,revoked_at FROM core_paid_entitlements LIMIT 0');$db->query('SELECT request_key,entitlement_id,used_at FROM core_paid_uses LIMIT 0');$db->query('SELECT entry_id,mark,gram_count FROM core_title_index_state LIMIT 0');$db->query('SELECT gram,entry_id FROM core_title_index_postings LIMIT 0');}
    catch(PDOException $e) {throw new RuntimeException('Incompatible schema; restore or migrate using a reviewed package.',0,$e);}
    if($version>=70)try {$db->query('SELECT grant_id,terms_sha256 FROM core_service_trials LIMIT 0');$db->query('SELECT grant_source,trial_grant_id,trial_subject_id FROM core_paid_entitlements LIMIT 0');$db->query('SELECT service_id,resource_kind,resource_id FROM core_paid_uses LIMIT 0');}
    catch(PDOException $e){throw new RuntimeException('Missing schema 70 service entitlement storage.',0,$e);}
}
function cms_core_objects(PDO $db): array {
    return array_map(static fn(array $object)=>[$object['type'],$object['sha256']],cms_sqlite_object_hashes($db,true));
}
function cms_core_expected(int $version): array {
    // Derive expected objects using the same SQLite runtime, not fragile
    // whitespace normalization or a permissive version-only check.
    cms_core_migration_hashes(CMS_DB_BASE,$version);
    if ($version!==CMS_DB_SCHEMA) {
        $expected=cms_core_schema_contract()['objects'][$version]??null;
        if (!is_array($expected)||!$expected) throw new RuntimeException('Missing core schema object inventory.');
        foreach($expected as $name=>$spec) if (!str_starts_with($name,'core_')||!is_array($spec)||count($spec)!==2||
            !in_array($spec[0],['table','index','trigger','view'],true)||!cms_update_digest($spec[1])) throw new RuntimeException('Invalid core object inventory.');
        ksort($expected,SORT_STRING);return $expected;
    }
    // Cache only independently derived reference bytes, never the live
    // database inventory or receipts. Revalidate deployed DDL identity on
    // every call; repeated checks do not rebuild identical memory databases.
    static $referenceKey=null,$referenceObjects=null;
    $ddl=cms_core_base_sql();$key=hash('sha256',serialize($ddl));
    if($referenceKey===$key&&$referenceObjects!==null) return $referenceObjects;
    $reference=cms_database_adapter('sqlite')->reference();
    foreach($ddl as $sql) $reference->exec($sql);
    $objects=cms_core_objects($reference);
    $referenceKey=$key;$referenceObjects=$objects;return $objects;
}
function cms_core_verify_schema(PDO $db,int $version): void {
    if(CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter) {
        cms_core_check_receipts($db,$version);return;
    }
    if ($version<CMS_DB_BASE||$version>CMS_DB_SCHEMA) throw new DomainException('Unsupported database schema or downgrade.');
    if (cms_sqlite_schema_version($db)!==$version||
        cms_core_objects($db)!==cms_core_expected($version)) throw new RuntimeException('Core schema does not match the deployed migration chain.');
    cms_core_check_receipts($db,$version);
}
// Shared by diagnostics, maintenance, backups and migrations. Do not retain
// error rows, which can contain database object names and other private details.
function cms_db_checks(PDO $db,bool $full=false): array {
    return cms_sqlite_integrity_checks($db,$full);
}
function cms_db_integrity(PDO $db,bool $full=false): void {
    if (in_array(false,cms_db_checks($db,$full),true)) throw new RuntimeException('SQLite integrity or foreign key check failed.');
}
// Fresh databases start at the current DDL. Only forward receipts from the
// 0.2a baseline are valid; no historical schema conversion is supported.
function cms_core_install_inside(PDO $db): void {
    if(CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter)
        throw new DomainException('PostgreSQL core lifecycle is not qualified.');
    if (!$db->inTransaction()||cms_sqlite_schema_version($db)!==0||
        (int)$db->query("SELECT count(*) FROM sqlite_schema WHERE name NOT LIKE 'sqlite_%'")->fetchColumn()!==0)
        throw new LogicException('Empty installation database required.');
    foreach(cms_core_base_sql() as $sql) $db->exec($sql);
    // Full current DDL is the installation snapshot. Null-checkpoint receipts
    // attest equivalent schema state rather than a live upgrade.
    foreach(cms_core_migration_hashes(CMS_DB_BASE) as $v=>$sha)
        cms_query($db,'INSERT INTO core_schema_migrations(version,sha256,applied_at,checkpoint_id) VALUES(?,?,?,NULL)',[$v,$sha,time()]);
    $db->exec('PRAGMA user_version='.CMS_DB_SCHEMA);
    cms_core_verify_schema($db,CMS_DB_SCHEMA);
}
function cms_core_migrate_inside(PDO $db,int $from,?string $checkpoint): void {
    if(CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter)
        throw new DomainException('PostgreSQL core lifecycle is not qualified.');
    if (!$db->inTransaction()) throw new LogicException('Core migration transaction required.');
    cms_core_verify_schema($db,$from);
    foreach(cms_core_migration_steps($from) as $version=>$step) {
        $db->exec($step['sql']);
        cms_query($db,'INSERT INTO core_schema_migrations(version,sha256,applied_at,checkpoint_id) VALUES(?,?,?,?)',
            [$version,$step['sha256'],time(),$checkpoint]);
        $db->exec('PRAGMA user_version='.$version);
    }
    cms_core_verify_schema($db,CMS_DB_SCHEMA);
    cms_db_integrity($db);
}
