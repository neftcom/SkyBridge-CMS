<?php
require_once __DIR__.'/module-catalog.php';
require_once __DIR__.'/schema-update-source.php';
require_once dirname(__DIR__).'/database/sqlite.php';

function cms_module_installed(PDO $db,string $id): ?array {
    return cms_query($db,'SELECT * FROM core_module_schema WHERE module_id=?',[$id])->fetch()?:null;
}
function cms_module_schema_file(string $id,int $version,?array $package=null,?string $stage=null): string {
    $package??=cms_module_package($id);
    $root=$stage??cms_package_directory($id);
    $member=cms_module_schema_member($package,$version);
    if ($version>cms_module_schema_base($package)) {
        if ($stage===null) return cms_update_sql('modules/'.$id.'/'.sprintf('%06d',$version).'.sql',$package['schema_steps'][$version]??'');
        return cms_module_zip_migration_sql($package,$version,$stage);
    }
    $path=$root.'/'.$member;
    if (!is_file($path)||realpath($path)!==$path||!is_readable($path)) throw new RuntimeException('Missing module migration '.$id.'/'.$version);
    $raw=file_get_contents($path);
    if ($raw===false||trim($raw)==='') throw new RuntimeException('Empty module migration.');
    return $raw;
}
// Trusted physical record DDL uses one logical name/namespace expansion for
// both dialects. This is not a general SQL translator. Preserve the existing
// SQLite schema bytes and its migration receipts exactly.
function cms_module_record_schema_sql(string $raw,string $id): string {
    $prefix=cms_module_prefix($id);
    if(strlen($prefix.'record_rows')>63&&str_contains($raw,'COLLATE "C"'))
        throw new DomainException('PostgreSQL record relation name too long.');
    $raw=str_replace(['core_record_rows','core_records'],[$prefix.'record_rows',$prefix.'records'],$raw);
    $raw=preg_replace_callback('/space TEXT(?: COLLATE "C")? NOT NULL,/',static fn(array $m)=>
        substr($m[0],0,-1)." CHECK(space='module:".$id."'),",$raw,-1,$n);
    if(!is_string($raw)||$n!==1) throw new LogicException('Invalid shared record schema.');
    return $raw;
}
function cms_module_migration_sql(array $package,int $version,?string $stage=null): string {
    $id=$package['id'];
    if ($version<cms_module_schema_base($package)||$version>$package['schema_version']) throw new InvalidArgumentException('Invalid module migration version.');
    if ($package['storage']==='sql') return cms_module_schema_file($id,$version,$package,$stage);
    if ($package['storage']==='records') {
        if ($version!==1) throw new RuntimeException('Unsupported record schema version.');
        $raw=file_get_contents(__DIR__.'/module-store.sql');
        if ($raw===false) throw new RuntimeException('Missing record table definition.');
        return cms_module_record_schema_sql($raw,$id);
    }
    return '';
}
require_once __DIR__.'/module-migration-plan.php';
function cms_module_receipt_hash(array $p,int $v,?string $stage=null): string {
    if ($v===cms_module_schema_base($p)) return hash('sha256',cms_module_migration_sql($p,$v,$stage));
    $hash=$p['schema_steps'][$v]??null;
    if (!cms_ai_hex($hash,64)) throw new RuntimeException('Missing module migration receipt contract.');
    return $hash;
}
function cms_module_current_sql(array $p,?string $stage=null): string {
    if ($p['schema_version']===cms_module_schema_base($p)) return cms_module_migration_sql($p,$p['schema_version'],$stage);
    $path=($stage??cms_package_directory($p['id'])).'/schema-current.sql';
    if (!is_file($path)||realpath($path)!==$path||!is_readable($path)) throw new RuntimeException('Missing current module installation schema.');
    $sql=file_get_contents($path);
    if (!is_string($sql)||trim($sql)==='') throw new RuntimeException('Empty current module installation schema.');
    return $sql;
}
function cms_module_pending_steps(array $package,int $installed): array {
    $base=cms_module_schema_base($package);
    if ($installed!==0&&($installed<$base||$installed>$package['schema_version'])) throw new DomainException('Unsupported installed module schema.');
    if ($installed===0) {
        $sql=cms_module_current_sql($package);
        $operations=cms_module_migration_plan($sql,cms_module_prefix($package['id']));
        return [$package['schema_version']=>['sha256'=>hash('sha256',$sql),'operations'=>array_map(
            static fn(array $op)=>['op'=>$op['op'],'name'=>$op['name']],$operations)]];
    }
    $steps=[];
    for ($v=$installed+1;$v<=$package['schema_version'];++$v) {
        $sql=cms_module_migration_sql($package,$v);
        $operations=cms_module_migration_plan($sql,cms_module_prefix($package['id']),$v>$base);
        $steps[$v]=['sha256'=>hash('sha256',$sql),'operations'=>array_map(
            static fn(array $op)=>['op'=>$op['op'],'name'=>$op['name']],$operations)];
    }
    return $steps;
}
function cms_module_schema_objects(PDO $db): array {
    if(CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter) {
        require_once dirname(__DIR__).'/database/postgresql/runtime-candidate.php';
        return CmsPostgresqlRuntimeCandidate::current($db)['objects'];
    }
    return cms_sqlite_object_hashes($db,false,true);
}
function cms_module_owned_objects(PDO $db,string $id): array {
    $out=[];
    foreach(cms_query($db,'SELECT name,object_type,sha256 FROM core_module_objects WHERE module_id=? ORDER BY name',[$id]) as $row)
        $out[$row['name']]=['type'=>$row['object_type'],'sha256'=>$row['sha256']];
    return $out;
}
// Compare the actual baseline structure with a clean copy of its DDL. SQLite
// RENAME can quote the CREATE TABLE identifier; normalize that identifier
// alone, never the body of a constraint, reference or expression.
function cms_module_baseline_objects(PDO $db,string $prefix): array {
    $out=[];
    foreach(cms_sqlite_schema_rows($db) as $row) {
        if (!str_starts_with($row['name'],$prefix)) continue;
        $sql=$row['sql'];
        if ($row['type']==='table') $sql=preg_replace('/^CREATE TABLE "'.preg_quote($row['name'],'/').'"(?=\\s*\\()/D','CREATE TABLE '.$row['name'],$sql,1);
        $out[$row['name']]=['type'=>$row['type'],'sha256'=>hash('sha256',$sql)];
    }
    return $out;
}
function cms_module_verify_baseline(PDO $db,array $p,?string $stage=null): void {
    static $expected=[];
    $prefix=cms_module_prefix($p['id']);$sql=cms_module_migration_sql($p,cms_module_schema_base($p),$stage);$key=$prefix.':'.hash('sha256',$sql);
    if (!isset($expected[$key])) {
        $ref=cms_database_adapter('sqlite')->reference(false);
        foreach(cms_module_ddl($sql,$prefix) as $ddl) $ref->exec($ddl);
        $expected[$key]=cms_module_baseline_objects($ref,$prefix);
    }
    if (cms_module_baseline_objects($db,$prefix)!==$expected[$key])
        throw new RuntimeException('Installed module differs from installation schema.');
}
function cms_module_check_receipts(PDO $db,array $p,array $installed,?array $actual=null,?array $receipts=null,?array $owned=null,?string $stage=null): void {
    if(CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter) {
        require_once dirname(__DIR__).'/database/postgresql/runtime-candidate.php';
        CmsPostgresqlRuntimeCandidate::verifyModule($db,$p,$installed,$stage);
        return;
    }
    $id=$p['id'];$version=(int)$installed['version'];$base=cms_module_schema_base($p);
    if ($installed['table_prefix']!==cms_module_prefix($id)||$installed['storage']!==$p['storage']||$version<$base||$version>$p['schema_version'])
        throw new RuntimeException('Incompatible module storage or schema downgrade.');
    $receipts??=cms_query($db,'SELECT version,sha256 FROM core_module_migrations WHERE module_id=? ORDER BY version',[$id])->fetchAll();
    $retired=[];$forward=[];
    foreach($receipts as $receipt) {
        $v=(int)$receipt['version'];
        if ($v<$base) $retired[$v]=$receipt['sha256'];else $forward[$v]=$receipt['sha256'];
    }
    if (array_keys($forward)!==range($base,$version)) throw new RuntimeException('Incomplete schema receipts.');
    foreach($forward as $v=>$sha) {
        if (hash_equals($sha,cms_module_receipt_hash($p,$v,$stage))) continue;
        // Already installed development databases at the same consolidated
        // baseline keep their historical audit rows. No old SQL is executed.
        // Accept an alternative baseline receipt only on an exact schema match.
        if ($v!==$base||$base===1||!in_array($sha,$p['schema_equivalent']??[],true)||array_keys($retired)!==range(1,$base-1))
            throw new RuntimeException('Installed migration changed. Supply a new schema version.');
        if ($version===$base) cms_module_verify_baseline($db,$p,$stage);
    }
    $actual??=cms_module_schema_objects($db);$owned??=cms_module_owned_objects($db,$id);
    // Guard-bearing baselines must also match independently built deployed
    // DDL, even if an attacker edits both a native trigger and its receipt.
    if($p['storage']==='sql'&&preg_match('/\bCREATE\s+TRIGGER\b/i',cms_module_migration_sql($p,$base,$stage))) {
        if($version!==$base) throw new DomainException('Forward guard migrations are not qualified.');
        cms_module_verify_baseline($db,$p,$stage);
    }
    foreach($owned as $name=>$object) if (($actual[$name]??null)!==$object) throw new RuntimeException('Module schema object missing or changed: '.$name);
    foreach($actual as $name=>$object)
        if (str_starts_with(strtolower($name),$installed['table_prefix'])&&!isset($owned[$name]))
            throw new RuntimeException('Unregistered or wrongly owned schema object: '.$name);
}
