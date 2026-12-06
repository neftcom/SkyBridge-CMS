<?php
require_once dirname(__DIR__).'/private-storage.php';
require_once dirname(__DIR__).'/storage-atomic.php';
require_once __DIR__.'/module-lifecycle.php';
require_once __DIR__.'/session-store.php';
require_once __DIR__.'/input-number.php';

const CMS_SQLITE_TARGET='3.54.1';
const CMS_DB_SCHEMA=65;
require_once __DIR__.'/db-migrations.php';

function cms_sqlite_version(): ?string {
    if (!class_exists('PDO') || !in_array('sqlite',PDO::getAvailableDrivers(),true)) return null;
    return (string)(new PDO('sqlite::memory:'))->query('SELECT sqlite_version()')->fetchColumn();
}
function cms_sqlite_supported(?string $version): bool {
    return $version!==null && version_compare($version,CMS_SQLITE_TARGET,'>=');
}
function cms_db_path(): string {return sps_data_path('private/core/site.sqlite3');}
function cms_db_exists(): bool {
    $path=cms_db_path();
    if (file_exists($path) && !is_file($path)) throw new RuntimeException('Invalid database path.');
    if (is_link($path)||(is_file($path)&&realpath($path)!==$path)) throw new RuntimeException('Invalid database location.');
    return is_file($path);
}
function cms_db_connect(string $file,bool $readOnly=false): PDO {
    $options=[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_STRINGIFY_FETCHES=>false
    ];
    if ($readOnly) $options[PDO::SQLITE_ATTR_OPEN_FLAGS]=PDO::SQLITE_OPEN_READONLY;
    $db=new PDO('sqlite:'.$file,null,null,$options);
    $db->exec('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF; PRAGMA busy_timeout=5000');
    if ($readOnly) $db->exec('PRAGMA query_only=ON');
    if ((int)$db->query('PRAGMA foreign_keys')->fetchColumn()!==1) throw new RuntimeException('SQLite foreign keys unavailable.');
    return $db;
}
function cms_db_require_version(PDO $db): void {
    if (!cms_sqlite_supported((string)$db->query('SELECT sqlite_version()')->fetchColumn()))
        throw new RuntimeException('PDO_SQLITE '.CMS_SQLITE_TARGET.' or newer is required.');
}
function cms_db_initialize(PDO $db): void {
    $version=(int)$db->query('PRAGMA user_version')->fetchColumn();
    if ($version===CMS_DB_SCHEMA) return;
    if ($version!==0 || (int)$db->query("SELECT count(*) FROM sqlite_schema WHERE name NOT LIKE 'sqlite_%'")->fetchColumn()!==0)
        throw new RuntimeException('Database schema requires explicit maintenance; run system/cli/database-update.php plan.');
    cms_transaction($db,static function(PDO $db) {
        cms_core_install_inside($db);
        require_once __DIR__.'/access.php';
        cms_access_initialize($db);
        require_once __DIR__.'/pages.php';
        cms_page_initialize($db);
        require_once __DIR__.'/content.php';
        cms_content_initialize($db);
        cms_db_integrity($db);
    });
}
// Maintenance must be able to inspect a known source schema without
// initializing it, changing permissions, or invoking application code.
function cms_db_open_existing(): PDO {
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
    if ((int)$db->query('PRAGMA user_version')->fetchColumn()!==CMS_DB_SCHEMA)
        throw new RuntimeException('Unknown read-only database schema.');
    cms_core_check_receipts($db,CMS_DB_SCHEMA);
    $cache[$path]=['identity'=>$identity,'db'=>$db];return $db;
}
function cms_db(): PDO {
    static $db=null;
    if ($db!==null) return $db;
    $dir=sps_private_area('core');$path=cms_db_path();
    if (cms_db_exists()) {
        $candidate=cms_db_open_existing();
        $version=(int)$candidate->query('PRAGMA user_version')->fetchColumn();
        if ($version===CMS_DB_SCHEMA) {
            cms_core_check_receipts($candidate,$version);
            return $db=$candidate;
        }
        if ($version!==0) throw new RuntimeException('Database schema update required; run system/cli/database-update.php plan.');
        $candidate=null;
    }
    $lock=sps_storage_lock($dir.'/schema.lock',true);
    try {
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
    $q=$db->prepare($sql);
    foreach (array_values($args) as $i=>$value) {
        if (!is_scalar($value) && $value!==null) throw new InvalidArgumentException('Invalid SQL value.');
        $q->bindValue($i+1,$value,match(true) {
            is_int($value)=>PDO::PARAM_INT,is_bool($value)=>PDO::PARAM_BOOL,$value===null=>PDO::PARAM_NULL,default=>PDO::PARAM_STR
        });
    }
    $q->execute();return $q;
}
// Trusted writers supply a fixed INSERT prefix and an optional fixed conflict
// clause. Bound batches limit statement size, not the number of saved values.
function cms_insert_batches(PDO $db,string $prefix,array $rows,string $suffix=''): void {
    if (!$db->inTransaction()) throw new LogicException('Batch transaction required.');
    if (!$rows) return;
    $width=count($rows[0]);
    if ($width<1||$width>800) throw new LogicException('Invalid row width.');
    foreach(array_chunk($rows,intdiv(800,$width)) as $batch) {
        $tuple='('.implode(',',array_fill(0,$width,'?')).')';
        cms_query($db,$prefix.implode(',',array_fill(0,count($batch),$tuple)).$suffix,array_merge(...$batch));
    }
}
function cms_transaction(PDO $db,callable $fn): mixed {
    $db->beginTransaction();
    try {$result=$fn($db);$db->commit();return $result;}
    catch (Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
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
        ON CONFLICT(scope,actor,bucket) DO UPDATE SET count=count+1 WHERE count<?',[$scope,$actor,$bucket,$limit]);
    return $q->rowCount()===1;
}
function cms_rate_reserve(string $scope,string $actor,int $limit,int $seconds): bool {
    return cms_transaction(cms_db(),static fn(PDO $db)=>cms_rate_reserve_inside($db,$scope,$actor,$limit,$seconds,time()));
}
// Shared by regular archives and independent pre-upgrade checkpoints.
function cms_db_snapshot_file(PDO $db,string $path): array {
    if ($db->inTransaction()||realpath(dirname($path))!==dirname($path)||file_exists($path)||is_link($path))
        throw new RuntimeException('Invalid snapshot target.');
    $version=(int)$db->query('PRAGMA user_version')->fetchColumn();
    cms_core_check_receipts($db,$version);
    $mask=umask(0077);
    try {
        $db->exec('VACUUM INTO '.$db->quote($path));
        if (!chmod($path,0600)) throw new RuntimeException('Cannot protect backup.');
        $check=cms_db_connect($path);
        $check->exec('DELETE FROM core_account_challenges');
        cms_session_revoke($check,'all');
        if ($check->query("SELECT 1 FROM sqlite_schema WHERE type='table' AND name='mod_ai_chat__guest_sessions'")->fetchColumn()!==false)
            $check->exec("DELETE FROM mod_ai_chat__conversations WHERE domain='guest' AND expires_at<=unixepoch(); DELETE FROM mod_ai_chat__guest_sessions");
        // A restored pure calculation must never inherit an outstanding
        // worker credential from the live database. Requeue only its copied
        // lease; committed child checkpoints and other domain state survive.
        require_once __DIR__.'/scheduler.php';
        cms_transaction($check,static fn(PDO $db)=>cms_scheduler_snapshot_calculations_inside($db,time()));
        // Eliminate deleted credentials from free pages of the snapshot.
        $check->exec('VACUUM');
        if ((int)$check->query('PRAGMA user_version')->fetchColumn()!==$version) throw new RuntimeException('Snapshot schema changed.');
        cms_core_verify_schema($check,$version);
        cms_db_integrity($check);
        $check=null;
        $file=fopen($path,'r+b');
        if (!$file) throw new RuntimeException('Cannot open snapshot.');
        try {if (!fsync($file)) throw new RuntimeException('Cannot sync snapshot.');}
        finally {fclose($file);}
        clearstatcache(true,$path);
        $size=filesize($path);$digest=hash_file('sha256',$path);
        if (!is_int($size)||$size<=0||!is_string($digest)) throw new RuntimeException('Cannot verify snapshot bytes.');
        return ['schema'=>$version,'bytes'=>$size,'sha256'=>$digest];
    } catch (Throwable $e) {if (is_file($path)&&!is_link($path)) unlink($path);throw $e;}
    finally {umask($mask);}
}
function cms_db_snapshot(): string {
    $path=sps_private_area('core-backups').'/core-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)).'.sqlite3';
    cms_db_snapshot_file(cms_db(),$path);return basename($path);
}
