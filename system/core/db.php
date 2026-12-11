<?php
require_once dirname(__DIR__).'/private-storage.php';
require_once dirname(__DIR__).'/storage-atomic.php';
require_once __DIR__.'/module-lifecycle.php';
require_once __DIR__.'/session-store.php';
require_once __DIR__.'/input-number.php';
require_once dirname(__DIR__).'/database/sqlite.php';

const CMS_SQLITE_TARGET='3.54.1';
const CMS_DB_SCHEMA=70;
require_once __DIR__.'/db-migrations.php';

function cms_sqlite_version(): ?string {
    $adapter=cms_database_adapter('sqlite');
    return $adapter->available()?$adapter->version($adapter->connect(['path'=>':memory:'])):null;
}
function cms_sqlite_supported(?string $version): bool {
    return $version!==null && version_compare($version,CMS_SQLITE_TARGET,'>=');
}
function cms_site_database_status(): array {
    if(cms_database_site_receipt()!==null) {
        $adapter=cms_database_adapter('postgresql');
        // Opening the site checks the server version, schema and runtime role.
        return ['name'=>'PostgreSQL','driver'=>'pdo_pgsql','version'=>$adapter->version(cms_db()),
            'target'=>(string)intdiv(CmsPostgresqlAdapter::MIN_SERVER_VERSION,10000),'ready'=>true];
    }
    $version=cms_sqlite_version();
    return ['name'=>'SQLite','driver'=>'pdo_sqlite','version'=>$version,'target'=>CMS_SQLITE_TARGET,'ready'=>cms_sqlite_supported($version)];
}
function cms_db_path(): string {return sps_data_path('private/core/site.sqlite3');}
function cms_db_exists(): bool {
    if(cms_db_setup_connection()!==null||cms_database_site_receipt()!==null) return true;
    $path=cms_db_path();
    if (file_exists($path) && !is_file($path)) throw new RuntimeException('Invalid database path.');
    if (is_link($path)||(is_file($path)&&realpath($path)!==$path)) throw new RuntimeException('Invalid database location.');
    return is_file($path);
}
// File-oriented callers (including backups and foreign roots) explicitly open SQLite.
function cms_db_connect(string $file,bool $readOnly=false): PDO {
    return cms_database_adapter('sqlite')->connect(['path'=>$file],$readOnly);
}
function cms_db_require_version(PDO $db): void {
    if (!cms_sqlite_supported(cms_database_adapter('sqlite')->version($db)))
        throw new RuntimeException('PDO_SQLITE '.CMS_SQLITE_TARGET.' or newer is required.');
}
function cms_db_seed_site_inside(PDO $db): void {
    if(!$db->inTransaction()) throw new LogicException('Site initialization requires a transaction.');
    require_once __DIR__.'/access.php';
    cms_access_initialize($db);
    require_once __DIR__.'/pages.php';
    cms_page_initialize($db);
    require_once __DIR__.'/content.php';
    cms_content_initialize($db);
}
// Some installers' page and module callbacks use the regular site connection.
// Keep every nested call on the same verified transaction during CLI setup.
function cms_db_setup_connection(): ?PDO {
    return class_exists('CmsPostgresqlRuntimeCandidate',false)?CmsPostgresqlRuntimeCandidate::setupConnection():null;
}
function cms_db_initialize(PDO $db): void {
    $version=cms_sqlite_schema_version($db);
    if ($version===CMS_DB_SCHEMA) return;
    if ($version!==0 || (int)$db->query("SELECT count(*) FROM sqlite_schema WHERE name NOT LIKE 'sqlite_%'")->fetchColumn()!==0)
        throw new RuntimeException('Database schema requires explicit maintenance; run system/cli/database-update.php plan.');
    cms_transaction($db,static function(PDO $db) {
        cms_core_install_inside($db);
        cms_db_seed_site_inside($db);
        cms_db_integrity($db);
    });
}
// Maintenance must be able to inspect a known source schema without
// initializing it, changing permissions, or invoking application code.
function cms_db_open_existing(): PDO {
    if(cms_database_site_receipt()!==null) throw new DomainException('This maintenance operation requires a SQLite site.');
    if (!cms_db_exists()) throw new RuntimeException('Database not initialized.');
    $path=cms_db_path();
    if ((fileperms($path)&0077)!==0) throw new RuntimeException('Invalid database permissions.');
    $db=cms_db_connect($path);cms_db_require_version($db);
    return $db;
}
// Shared read-only opening for record inventory, page and media readers on
// sealed/foreign site roots. Never initialize or change the source database.
// A replaced path must not silently reuse the earlier inode's connection.
function cms_db_read_existing(string $site): ?PDO {
    if(cms_database_site_receipt()!==null&&$site===(defined('DR')?DR:dirname(__DIR__,2))) {
        require_once dirname(__DIR__).'/database/postgresql/site.php';
        return CmsPostgresqlSiteDatabase::connection(true);
    }
    static $cache=[];
    $path=sps_data_path('private/core/site.sqlite3',$site);
    clearstatcache(true,$path);
    if (is_link($path)) throw new RuntimeException('Invalid read-only database location.');
    if (!file_exists($path)) {unset($cache[$path]);return null;}
    if (!is_file($path)||realpath($path)!==$path||(fileperms($path)&0077)!==0)
        throw new RuntimeException('Invalid read-only database location or permissions.');
    $stat=stat($path);if (!$stat) throw new RuntimeException('Cannot identify database.');
    $identity=[$stat['dev'],$stat['ino']];
    if (isset($cache[$path])&&$cache[$path]['identity']===$identity) return $cache[$path]['db'];
    $db=cms_db_connect($path,true);cms_db_require_version($db);
    clearstatcache(true,$path);$after=stat($path);
    if (!$after||[$after['dev'],$after['ino']]!==$identity||is_link($path)||realpath($path)!==$path||(fileperms($path)&0077)!==0)
        throw new RuntimeException('Read-only database changed during opening.');
    if (cms_sqlite_schema_version($db)!==CMS_DB_SCHEMA)
        throw new RuntimeException('Unknown read-only database schema.');
    cms_core_check_receipts($db,CMS_DB_SCHEMA);
    $cache[$path]=['identity'=>$identity,'db'=>$db];return $db;
}
function cms_db(): PDO {
    if(($setup=cms_db_setup_connection())!==null) return $setup;
    if(cms_database_site_receipt()!==null) {
        require_once dirname(__DIR__).'/database/postgresql/site.php';
        return CmsPostgresqlSiteDatabase::connection();
    }
    if(file_exists(cms_database_binding_path().'.pending')) throw new DomainException('PostgreSQL installation in progress.');
    static $db=null;
    if ($db!==null) return $db;
    $dir=sps_private_area('core');$path=cms_db_path();
    if (cms_db_exists()) {
        $candidate=cms_db_open_existing();
        $version=cms_sqlite_schema_version($candidate);
        if ($version===CMS_DB_SCHEMA) {
            cms_core_check_receipts($candidate,$version);
            return $db=$candidate;
        }
        if ($version!==0) throw new RuntimeException('Database schema update required; run system/cli/database-update.php plan.');
        $candidate=null;
    }
    $lock=sps_storage_lock($dir.'/schema.lock',true);
    try {
        clearstatcache();
        if(cms_database_site_receipt()!==null) {
            require_once dirname(__DIR__).'/database/postgresql/site.php';
            return CmsPostgresqlSiteDatabase::connection();
        }
        if(file_exists(cms_database_binding_path().'.pending')) throw new DomainException('PostgreSQL installation in progress.');
        if (cms_db_exists()) {
            $candidate=cms_db_open_existing();
        } else {
            if ((is_file(sps_data_path('users/list.dat'))&&sps_storage_json_read(sps_data_path('users/list.dat')))||glob(sps_data_path('users').'/user_*.dat'))
                throw new RuntimeException('Existing account data needs an explicit import.');
            if (!cms_sqlite_supported(cms_sqlite_version())) throw new RuntimeException('SQLite '.CMS_SQLITE_TARGET.' or newer is required.');
            $mask=umask(0077);
            try {$candidate=cms_db_connect($path);} finally {umask($mask);}
            if (!chmod($path,0600)) throw new RuntimeException('Cannot protect SQLite database.');
        }
        cms_db_initialize($candidate);
        cms_core_check_receipts($candidate,CMS_DB_SCHEMA);
        return $db=$candidate;
    } finally {fclose($lock);}
}
function cms_query(PDO $db,string $sql,array $args=[]): PDOStatement {
    foreach ($args as $value) {
        if (!is_scalar($value) && $value!==null) throw new InvalidArgumentException('Invalid SQL value.');
    }
    $q=$db->prepare($sql);
    if ($q===false) throw new RuntimeException('SQL prepare failed.');
    foreach (array_values($args) as $i=>$value) {
        if (!$q->bindValue($i+1,$value,match(true) {
            is_int($value)=>PDO::PARAM_INT,is_bool($value)=>PDO::PARAM_BOOL,$value===null=>PDO::PARAM_NULL,default=>PDO::PARAM_STR
        })) throw new RuntimeException('SQL parameter binding failed.');
    }
    if (!$q->execute()) throw new RuntimeException('SQL execution failed.');
    return $q;
}
// Only fixed, trusted single-row INSERT statements with an integer id column.
// RETURNING binds the generated identity to the statement, not the connection's
// last sequence/rowid; both supported SQL dialects implement it.
function cms_insert_id(PDO $db,string $sql,array $args=[]): int {
    if (!$db->inTransaction()) throw new LogicException('Insert identity transaction required.');
    $q=cms_query($db,$sql.' RETURNING id',$args);
    try {
        $raw=$q->fetchColumn();
        $id=is_int($raw)?$raw:(is_string($raw)&&preg_match('/^[1-9][0-9]*$/D',$raw)&&(string)(int)$raw===$raw?(int)$raw:0);
        if ($id<1||$q->fetchColumn()!==false) throw new RuntimeException('Invalid inserted identity.');
        return $id;
    } finally { $q->closeCursor(); }
}
// Trusted writers supply a fixed INSERT prefix and an optional fixed conflict
// clause. Bound batches limit statement size, not the number of saved values.
function cms_insert_batches(PDO $db,string $prefix,array $rows,string $suffix=''): void {
    if (!$db->inTransaction()) throw new LogicException('Batch transaction required.');
    if (!$rows) return;
    $rows=array_values($rows);
    if (!is_array($rows[0])) throw new InvalidArgumentException('Invalid batch row.');
    $width=count($rows[0]);
    if ($width<1||$width>800) throw new LogicException('Invalid row width.');
    // Validate the entire input before issuing the first batch, including rows
    // beyond the first SQL statement. A caught input error cannot leave a prefix.
    foreach ($rows as $row) {
        if (!is_array($row)||count($row)!==$width) throw new InvalidArgumentException('Invalid batch row.');
        foreach ($row as $value) if (!is_scalar($value)&&$value!==null) throw new InvalidArgumentException('Invalid SQL value.');
    }
    foreach(array_chunk($rows,intdiv(800,$width)) as $batch) {
        $tuple='('.implode(',',array_fill(0,$width,'?')).')';
        cms_query($db,$prefix.implode(',',array_fill(0,count($batch),$tuple)).$suffix,array_merge(...array_map('array_values',$batch)));
    }
}
// The owner starts and ends one transaction. Inside helpers never commit or
// replay it; serialization/deadlock errors remain visible to the caller.
function cms_transaction(PDO $db,callable $fn,bool $commit=true): mixed {
    if ($db->inTransaction()) throw new LogicException('Top-level transaction required.');
    if (!$db->beginTransaction()) throw new RuntimeException('Transaction start failed.');
    try {
        $result=$fn($db);
        if (!$db->inTransaction()) throw new LogicException('Transaction callback ended its transaction.');
        if ($commit&&!$db->commit()) throw new RuntimeException('Transaction commit failed.');
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            try {
                if (!$db->rollBack()) throw new RuntimeException('Transaction rollback failed.');
            } catch (Throwable $rollback) {
                throw new RuntimeException('Transaction rollback failed; discard connection.',0,$e);
            }
        }
        throw $e;
    }
    if (!$commit&&!$db->rollBack()) throw new RuntimeException('Snapshot rollback failed; discard connection.');
    return $result;
}
// A rollback-only snapshot is used for read/maintenance reports and for
// previews which deliberately perform tentative writes. Not a read-only ACL.
function cms_rollback_snapshot(PDO $db,callable $fn): mixed {
    return cms_transaction($db,$fn,false);
}
// Only an offline, checkpointed table rebuild suspends FK enforcement.
// The final full check is inside the transaction, before COMMIT.
function cms_schema_rebuild_transaction(PDO $db,callable $fn): mixed {
    if ((PHP_SAPI!=='cli'&&!sps_folder_offline())||$db->inTransaction()||(int)$db->query('PRAGMA foreign_keys')->fetchColumn()!==1)
        throw new LogicException('Offline schema rebuild requires an idle protected connection.');
    $db->exec('PRAGMA foreign_keys=OFF');
    try {
        if ((int)$db->query('PRAGMA foreign_keys')->fetchColumn()!==0) throw new RuntimeException('Cannot start schema rebuild.');
        return cms_transaction($db,static function(PDO $db) use($fn) {
            $result=$fn($db);cms_db_integrity($db,true);return $result;
        });
    } finally {
        $db->exec('PRAGMA foreign_keys=ON');
        if ((int)$db->query('PRAGMA foreign_keys')->fetchColumn()!==1) throw new RuntimeException('Cannot restore foreign keys.');
    }
}
// Module schemas are registered and prepared by the lifecycle service.
function cms_module_db(string $id): PDO {
    if (!Module::enabled($id)||cms_module_package($id)['storage']!=='sql') throw new RuntimeException('Module not available.');
    $db=cms_db();$p=cms_module_package($id);$r=cms_module_installed($db,$id);
    if (!$r) return cms_module_prepare($id);
    cms_module_runtime_check($db,$p,$r);
    return $db;
}
// All request limits share a single transaction-safe bucket implementation.
function cms_rate_reserve_inside(PDO $db,string $scope,string $actor,int $limit,int $seconds,int $now): bool {
    if (!$db->inTransaction()) throw new LogicException('Rate transaction required.');
    if ($scope===''||$actor===''||$limit<1||$seconds<1||$now<0) throw new InvalidArgumentException('Invalid rate policy.');
    $bucket=intdiv($now,$seconds)*$seconds;
    cms_query($db,'DELETE FROM core_rate_events WHERE scope=? AND bucket<?',[$scope,$bucket-$seconds]);
    $q=cms_query($db,'INSERT INTO core_rate_events(scope,actor,bucket,count) VALUES(?,?,?,1)
        ON CONFLICT(scope,actor,bucket) DO UPDATE SET count=core_rate_events.count+1 WHERE core_rate_events.count<?',[$scope,$actor,$bucket,$limit]);
    return $q->rowCount()===1;
}
function cms_rate_reserve(string $scope,string $actor,int $limit,int $seconds): bool {
    return cms_transaction(cms_db(),static fn(PDO $db)=>cms_rate_reserve_inside($db,$scope,$actor,$limit,$seconds,time()));
}
// Shared by regular archives and independent pre-upgrade checkpoints.
require_once __DIR__.'/db-snapshot.php';
