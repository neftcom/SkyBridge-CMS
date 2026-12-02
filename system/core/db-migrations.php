<?php
// SPDX-License-Identifier: MIT
// One deployed forward migration chain. No archive or HTTP input supplies SQL.
// Minimum supported published source schema is not the fresh-install baseline.
const CMS_DB_BASE=38;
const CMS_DB_INSTALL_BASE=40;
require_once __DIR__.'/schema-locale.php';
function cms_core_read_sql(string $relative): string {
    $path=__DIR__.'/'.$relative;
    if (!is_file($path)||realpath($path)!==$path||!is_readable($path)) throw new RuntimeException('Missing core schema file.');
    $sql=file_get_contents($path);
    if (!is_string($sql)||trim($sql)==='') throw new RuntimeException('Empty core schema file.');
    return $sql;
}
function cms_core_base_sql(int $baseline=CMS_DB_BASE): array {
    if (!in_array($baseline,[CMS_DB_BASE,CMS_DB_INSTALL_BASE],true)) throw new DomainException('Unknown baseline.');
    $content=$baseline===CMS_DB_INSTALL_BASE?'content-schema-40.sql':'content-schema.sql';
    $files=['schema.sql','module-store.sql','access-schema.sql',$content,'content-language.sql',
        'site-sections.sql','content-pages.sql','content-access.sql','content-delivery.sql','content-import.sql','branding.sql'];
    return array_map('cms_core_read_sql',$files);
}
function cms_core_migration_steps(int $from,int $to=CMS_DB_SCHEMA): array {
    if ($from<CMS_DB_BASE||$to>CMS_DB_SCHEMA||$from>$to) throw new DomainException('Unsupported database schema or downgrade.');
    $out=[];
    for($v=$from+1;$v<=$to;++$v) {
        $sql=cms_core_read_sql('migrations/'.sprintf('%06d',$v).'.sql');
        $out[$v]=['sql'=>$sql,'sha256'=>hash('sha256',$sql)];
    }
    return $out;
}
function cms_core_check_receipts(PDO $db,int $version): void {
    $steps=cms_core_migration_steps(CMS_DB_BASE,$version);
    $rows=$db->query('SELECT version,sha256 FROM core_schema_migrations WHERE version>'.CMS_DB_BASE.' ORDER BY version')->fetchAll();
    if (count($rows)!==count($steps)) throw new RuntimeException('Incomplete core migration receipts.');
    foreach($rows as $row) {
        $step=$steps[(int)$row['version']]??null;
        if ($step===null||!hash_equals($step['sha256'],$row['sha256'])) throw new RuntimeException('Core migration receipt mismatch.');
    }
}
function cms_core_objects(PDO $db): array {
    $out=[];
    foreach($db->query("SELECT name,type,sql FROM sqlite_schema WHERE sql IS NOT NULL AND substr(name,1,5)='core_' ORDER BY name") as $row)
        $out[$row['name']]=[$row['type'],hash('sha256',$row['sql'])];
    return $out;
}
function cms_core_expected(int $version): array {
    // Derive expected objects using the same SQLite runtime, not fragile
    // whitespace normalization or a permissive version-only check.
    $baseline=$version>=CMS_DB_INSTALL_BASE?CMS_DB_INSTALL_BASE:CMS_DB_BASE;
    $steps=cms_core_migration_steps($baseline,$version);
    $reference=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $reference->exec('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF');
    foreach(cms_core_base_sql($baseline) as $sql) $reference->exec($sql);
    $reference->beginTransaction();
    foreach($steps as $step) $reference->exec($step['sql']);
    $reference->commit();
    return cms_core_objects($reference);
}
function cms_core_verify_schema(PDO $db,int $version): void {
    if ((int)$db->query('PRAGMA user_version')->fetchColumn()!==$version||
        cms_core_objects($db)!==cms_core_expected($version)) throw new RuntimeException('Core schema does not match the deployed migration chain.');
    cms_core_check_receipts($db,$version);
}
// Shared by diagnostics, maintenance, backups and migrations. Do not retain
// error rows, which can contain database object names and other private details.
function cms_db_checks(PDO $db,bool $full=false): array {
    $q=$db->query($full?'PRAGMA integrity_check':'PRAGMA quick_check');
    $integrity=$q->fetchColumn()==='ok'&&$q->fetchColumn()===false;$q->closeCursor();
    $q=$db->query('PRAGMA foreign_key_check');$foreign=$q->fetch()===false;$q->closeCursor();
    return ['integrity'=>$integrity,'foreign_keys'=>$foreign];
}
function cms_db_integrity(PDO $db,bool $full=false): void {
    if (in_array(false,cms_db_checks($db,$full),true)) throw new RuntimeException('SQLite integrity or foreign key check failed.');
}
// Fresh databases are created from the current DDL. Receipts for earlier
// published steps certify equivalent baseline objects, not a live upgrade;
// the NULL checkpoint distinguishes a clean installation.
function cms_core_install_inside(PDO $db): void {
    if (!$db->inTransaction()||(int)$db->query('PRAGMA user_version')->fetchColumn()!==0||
        (int)$db->query("SELECT count(*) FROM sqlite_schema WHERE name NOT LIKE 'sqlite_%'")->fetchColumn()!==0)
        throw new LogicException('Empty installation database required.');
    foreach(cms_core_base_sql(CMS_DB_INSTALL_BASE) as $sql) $db->exec($sql);
    foreach(cms_core_migration_steps(CMS_DB_BASE,CMS_DB_INSTALL_BASE) as $version=>$step)
        cms_query($db,'INSERT INTO core_schema_migrations(version,sha256,applied_at,checkpoint_id) VALUES(?,?,?,NULL)',
            [$version,$step['sha256'],time()]);
    $db->exec('PRAGMA user_version='.CMS_DB_INSTALL_BASE);
    cms_core_verify_schema($db,CMS_DB_INSTALL_BASE);
    if (CMS_DB_SCHEMA>CMS_DB_INSTALL_BASE) cms_core_migrate_inside($db,CMS_DB_INSTALL_BASE,null);
}
function cms_core_migrate_inside(PDO $db,int $from,?string $checkpoint): void {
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
