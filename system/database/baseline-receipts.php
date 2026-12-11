<?php
// SPDX-License-Identifier: MIT
// One backend-neutral current baseline receipt projection. Only a caller
// holding independently verified native schema evidence may use it for admission.
require_once __DIR__.'/postgresql/recovery.php';

final class CmsDatabaseBaselineReceipts {
    private const TABLES=['core_module_schema','core_module_migrations','core_module_objects','core_schema_migrations'];

    private static function relation(string $engine,string $table): string {
        if(!in_array($table,self::TABLES,true)) throw new LogicException('Unknown lifecycle relation.');
        return ($engine==='sqlite'?'main.':'cms_site.').cms_pg_identifier($table);
    }
    private static function nativeObjects(PDO $db,string $engine,?array $snapshot): iterable {
        if($engine==='postgresql') {
            // The complete schema receipt already covers functions, triggers,
            // identity sequences, constraints, ACL and relation ownership.
            foreach(($snapshot??cms_pg_schema_objects_inside($db))['objects'] as $object) yield $object;
            return;
        }
        // Use the existing SQLite object hash contract, not an alternative
        // fingerprint. The relation association is native catalogue evidence.
        $hashes=cms_sqlite_object_hashes($db);
        foreach($db->query("SELECT name,type,tbl_name FROM main.sqlite_schema
            WHERE sql IS NOT NULL AND substr(name,1,7)<>'sqlite_' ORDER BY name") as $row) {
            $name=$row['name'];$receipt=$hashes[$name]??null;
            if($receipt===null||$receipt['type']!==$row['type'])
                throw new RuntimeException('SQLite object inventory changed.');
            yield ['type'=>$row['type'],'name'=>$name,'relation'=>$row['tbl_name'],'sha256'=>$receipt['sha256']];
        }
    }
    // Derive the table/index/trigger receipt projection and retain an
    // explicit auxiliary-object classification. PostgreSQL's native PK/
    // unique indexes can differ from SQLite's implicit internal indexes.
    // These are TARGET physical receipts, not portable source hashes.
    public static function derive(PDO $db,CmsPostgresqlSchemaPlan $plan,string $engine,?array $snapshot=null): array {
        self::transaction($db,$engine);
        $packages=cms_module_installation_packages();
        $modules=[];$migrations=[];$objects=[];$seenTables=[];$auxiliary=[];
        foreach($plan->modules as $id=>$p) {
            $package=$packages[$id]??throw new RuntimeException('Installed package unavailable.');
            if(cms_module_schema_base($package)!==$p['version']||$package['schema_version']!==$p['version']||
                $package['storage']!==$p['storage']||cms_module_prefix($id)!==$p['prefix']||
                !empty($package['schema_steps']))
                throw new DomainException('Historical or changed module baseline is not qualified.');
            $sha=cms_module_receipt_hash($package,$p['version']);
            if(!hash_equals($p['logical_sha256'],$sha))
                throw new RuntimeException('Module logical baseline changed.');
            $modules[$id]=['module_id'=>$id,'table_prefix'=>$p['prefix'],'storage'=>$p['storage'],'version'=>$p['version']];
            $migrations[$id]=['module_id'=>$id,'version'=>$p['version'],'sha256'=>$sha];
            $auxiliary[$id]=[];
        }
        foreach(self::nativeObjects($db,$engine,$snapshot) as $object) {
            $name=$object['name'];$kind=$object['type'];$relation=$object['relation'];
            $owner=$plan->tables[$relation]??null;
            if($owner===null) {
                // Core schema/functions and ordinary read views are covered by
                // the complete reference. Auxiliary module objects also stay
                // in that reference, never masquerade as owned schema rows.
                foreach($plan->modules as $id=>$p)
                    if(str_starts_with($name,$p['prefix'])) {
                        if(in_array($kind,['table','index','trigger'],true))
                            throw new DomainException('Module object has no owned relation.');
                        $auxiliary[$id][$kind.':'.$name]=$object['sha256'];
                        continue 2;
                    }
                continue;
            }
            if($owner==='@core') continue;
            $p=$plan->modules[$owner]??throw new RuntimeException('Unknown module relation owner.');
            $local=$engine==='postgresql'&&$kind==='trigger'?substr($name,strlen($relation)+1):$name;
            if(!str_starts_with($local,$p['prefix']))
                throw new DomainException('Native module ownership prefix differs.');
            if($kind==='table') $seenTables[$name]=$owner;
            if(!in_array($kind,['table','index','trigger'],true)) {
                $auxiliary[$owner][$kind.':'.$name]=$object['sha256'];continue;
            }
            $name=$local;
            if(isset($objects[$name])||!preg_match('/^[a-z][a-z0-9_]*$/D',$name))
                throw new DomainException('Invalid native module receipt identity.');
            $objects[$name]=['name'=>$name,'module_id'=>$owner,'object_type'=>$kind,'sha256'=>$object['sha256']];
        }
        ksort($seenTables,SORT_STRING);
        $expected=array_filter($plan->tables,static fn(string $id)=>$id!=='@core');
        if($seenTables!==$expected) throw new RuntimeException('Incomplete module table receipts.');
        ksort($objects,SORT_STRING);
        foreach($auxiliary as &$scope) ksort($scope,SORT_STRING);
        unset($scope);
        return ['modules'=>$modules,'migrations'=>$migrations,'objects'=>$objects,'auxiliary'=>$auxiliary];
    }
    private static function transaction(PDO $db,string $engine): void {
        if(!$db->inTransaction()||CMS_DB_BASE>CMS_DB_SCHEMA)
            throw new DomainException('Current baseline transaction required.');
        if($engine==='postgresql') {cms_pg_schema_transaction($db);return;}
        if($engine!=='sqlite'||!(CmsDatabaseConnections::adapter($db) instanceof CmsSqliteAdapter))
            throw new DomainException('Baseline receipt backend differs.');
    }
    private static function emptyInside(PDO $db,string $engine): void {
        foreach(self::TABLES as $table)
            if($db->query('SELECT 1 FROM '.self::relation($engine,$table).' LIMIT 1')->fetchColumn()!==false)
                throw new DomainException('Existing lifecycle rows cannot be replaced.');
        if($engine==='sqlite'&&cms_sqlite_schema_version($db)!==0)
            throw new DomainException('SQLite lifecycle is already initialized.');
    }
    // Never accept caller-supplied rows for a lifecycle write. Build the
    // projection from trusted deployment DDL and a native verified fixture.
    public static function rebuildFixtureInside(PDO $db,CmsPortableDataPlan|CmsPostgresqlSchemaPlan $plan,?array $reference,int $at): array {
        if(PHP_SAPI!=='cli'||$at<1) throw new DomainException('Isolated baseline receipt preparation required.');
        $physical=$plan instanceof CmsPortableDataPlan?$plan->physical:$plan;
        if($physical->version!==CMS_DB_SCHEMA)
            throw new DomainException('Current baseline required.');
        if(CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter) {
            cms_pg_fixture_exclusive_inside($db);
            if($reference===null) throw new DomainException('Independent PostgreSQL schema receipt required.');
            $snapshot=$plan instanceof CmsPortableDataPlan?$plan->verifyPostgresqlInside($db,$reference):$physical->verifyInside($db,$reference);
            $engine='postgresql';
        } else {
            if(!$plan instanceof CmsPortableDataPlan||$reference!==null)
                throw new DomainException('Explicit private SQLite fixture required.');
            $plan->verifySqliteInside($db);$snapshot=null;$engine='sqlite';
        }
        $want=self::derive($db,$physical,$engine,$snapshot);
        self::insertInside($db,$engine,$want,$at);
        return self::verifyRows($db,$engine,$want,$at);
    }
    private static function insertInside(PDO $db,string $engine,array $want,int $at): void {
        self::transaction($db,$engine);
        if(PHP_SAPI!=='cli'||$at<1) throw new DomainException('Isolated baseline receipt preparation required.');
        if($engine==='postgresql') cms_pg_fixture_exclusive_inside($db);
        self::writeEmptyInside($db,$engine,$want,$at);
    }
    public static function createPostgresqlInside(PDO $db,CmsPostgresqlSchemaPlan $plan,string $database,CmsPostgresqlRoles $roles): array {
        $reference=$plan->createFreshInside($db,$database,$roles);
        $snapshot=$plan->verifyInside($db,$reference);
        $want=self::derive($db,$plan,'postgresql',$snapshot);
        $at=time();
        self::writeEmptyInside($db,'postgresql',$want,$at);
        self::verifyRows($db,'postgresql',$want,$at);
        return $reference;
    }
    private static function writeEmptyInside(PDO $db,string $engine,array $want,int $at): void {
        self::emptyInside($db,$engine);
        $schema=self::relation($engine,'core_module_schema');
        $steps=self::relation($engine,'core_module_migrations');
        $objects=self::relation($engine,'core_module_objects');
        foreach($want['modules'] as $id=>$row) {
            cms_query($db,"INSERT INTO $schema(module_id,table_prefix,storage,version,updated_at) VALUES(?,?,?,?,?)",
                [...array_values($row),$at]);
            cms_query($db,"INSERT INTO $steps(module_id,version,sha256,applied_at) VALUES(?,?,?,?)",
                [...array_values($want['migrations'][$id]),$at]);
        }
        foreach($want['objects'] as $row)
            cms_query($db,"INSERT INTO $objects(name,module_id,object_type,sha256) VALUES(?,?,?,?)",array_values($row));
        // Clean reconstruction derives current core receipts from the
        // deployment contract, not from caller-supplied archived rows.
        $core=self::relation($engine,'core_schema_migrations');
        foreach(cms_core_migration_hashes(CMS_DB_BASE) as $v=>$sha)
            cms_query($db,"INSERT INTO $core(version,sha256,applied_at,checkpoint_id) VALUES(?,?,?,NULL)",[$v,$sha,$at]);
        if($engine==='sqlite') $db->exec('PRAGMA user_version='.CMS_DB_SCHEMA);
    }
    public static function verifyRows(PDO $db,string $engine,array $want,?int $at=null,?CmsPostgresqlMigratedReceipt $migration=null): array {
        self::transaction($db,$engine);
        $schema=self::relation($engine,'core_module_schema');
        $steps=self::relation($engine,'core_module_migrations');
        $objects=self::relation($engine,'core_module_objects');
        $rows=[];$receipts=[];$actual=[];
        foreach($db->query("SELECT module_id,table_prefix,storage,version,updated_at FROM $schema ORDER BY module_id") as $row) {
            $stamp=(int)$row['updated_at'];$at??=$stamp;
            if($stamp<1||$stamp!==$at) throw new RuntimeException('Module reconstruction timestamp differs.');
            unset($row['updated_at']);$row['version']=(int)$row['version'];$rows[$row['module_id']]=$row;
        }
        foreach($db->query("SELECT module_id,version,sha256,applied_at FROM $steps ORDER BY module_id,version") as $row) {
            if($at===null||(int)$row['applied_at']!==$at||isset($receipts[$row['module_id']]))
                throw new RuntimeException('Module baseline receipt count or time differs.');
            unset($row['applied_at']);$row['version']=(int)$row['version'];$receipts[$row['module_id']]=$row;
        }
        foreach($db->query("SELECT name,module_id,object_type,sha256 FROM $objects ORDER BY name") as $row)
            $actual[$row['name']]=$row;
        $core=[];
        if($migration!==null) {
            if($engine!=='postgresql') throw new DomainException('Migrated runtime backend differs.');
            $core=$migration->verifyRowsInside($db);
        } else {
            foreach($db->query('SELECT version,sha256,applied_at,checkpoint_id FROM '.self::relation($engine,'core_schema_migrations').' ORDER BY version') as $row){
                if($row['checkpoint_id']!==null||(int)$row['applied_at']<1||($at!==null&&(int)$row['applied_at']!==$at))
                    throw new RuntimeException('Reconstructed core receipt timestamp or provenance differs.');
                $at??=(int)$row['applied_at'];$core[(int)$row['version']]=$row['sha256'];
            }
        }
        if($rows!==$want['modules']||$receipts!==$want['migrations']||$actual!==$want['objects']||
            $core!==cms_core_migration_hashes(CMS_DB_BASE))
            throw new RuntimeException('Reconstructed lifecycle receipt mismatch.');
        return ['modules'=>$rows,'migrations'=>$receipts,'objects'=>$actual,'auxiliary'=>$want['auxiliary']];
    }
}
