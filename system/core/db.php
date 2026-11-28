<?php
require_once dirname(__DIR__).'/private-storage.php';
require_once dirname(__DIR__).'/storage-atomic.php';

const CMS_SQLITE_TARGET='3.54.1';
const CMS_DB_SCHEMA=2;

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
    return is_file($path);
}
function cms_db_connect(string $file): PDO {
    $db=new PDO('sqlite:'.$file,null,null,[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_STRINGIFY_FETCHES=>false
    ]);
    $db->exec('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF; PRAGMA busy_timeout=5000');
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
        throw new RuntimeException('Unknown database schema; use an empty store for this distribution.');
    $schema=file_get_contents(__DIR__.'/schema.sql');
    $records=file_get_contents(__DIR__.'/module-store.sql');
    if ($records===false) throw new RuntimeException('Missing module store schema.');
    if ($schema===false) throw new RuntimeException('Missing SQLite schema.');
    cms_transaction($db,static function(PDO $db) use ($schema,$records) {
        $db->exec($schema);
        $db->exec($records);
        $db->exec('PRAGMA user_version='.CMS_DB_SCHEMA);
    });
}
function cms_db(): PDO {
    static $db=null;
    if ($db!==null) return $db;
    if (!class_exists('PDO') || !in_array('sqlite',PDO::getAvailableDrivers(),true))
        throw new RuntimeException('PDO_SQLITE is required.');
    $dir=sps_private_area('core');$path=cms_db_path();
    if (cms_db_exists()) {
        $candidate=cms_db_connect($path);
        cms_db_require_version($candidate);
        if ((int)$candidate->query('PRAGMA user_version')->fetchColumn()===CMS_DB_SCHEMA) {
            if ((fileperms($path)&0077)!==0) throw new RuntimeException('Invalid database permissions.');
            return $db=$candidate;
        }
        $candidate=null;
    }
    // Serialize only first-time creation, not ordinary reads. A nonempty
    // old file account store is not silently discarded or imported.
    $lock=sps_storage_lock($dir.'/schema.lock',true);
    try {
        if (is_file(sps_data_path('users/list.dat')) && sps_storage_json_read(sps_data_path('users/list.dat')) || glob(sps_data_path('users').'/user_*.dat')) throw new RuntimeException('This distribution requires a new, empty account store; existing data is not imported.');
        if (!cms_sqlite_supported(cms_sqlite_version())) throw new RuntimeException('SQLite '.CMS_SQLITE_TARGET.' or newer is required.');
        $mask=umask(0077);
        try {$candidate=cms_db_connect($path);} finally {umask($mask);}
        if (!chmod($path,0600)) throw new RuntimeException('Cannot protect SQLite database.');
        cms_db_initialize($candidate);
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
function cms_transaction(PDO $db,callable $fn): mixed {
    $db->beginTransaction();
    try {$result=$fn($db);$db->commit();return $result;}
    catch (Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
}
// Only modules registered by the deployment may load their fixed SQL.
function cms_module_db(string $id): PDO {
    $def=Module::registry()[$id] ?? [];
    if (!Module::enabled($id) || ($def['core_schema'] ?? null)!==1)
        throw new RuntimeException('Module not available.');
    $db=cms_db();
    $version=cms_query($db,'SELECT version FROM module_schema WHERE module_id=?',[$id])->fetchColumn();
    if ($version!==false) {
        if ((int)$version!==1) throw new RuntimeException('Unsupported module schema.');
        return $db;
    }
    $dir=sps_private_area('core');$lock=sps_storage_lock($dir.'/schema.lock',true);
    try {
        $version=cms_query($db,'SELECT version FROM module_schema WHERE module_id=?',[$id])->fetchColumn();
        if ($version===false) {
            $path=dirname(__DIR__,2).'/modules/'.$id.'/schema.sql';
            if (!is_file($path) || realpath($path)!==$path) throw new RuntimeException('Missing module schema.');
            $schema=file_get_contents($path);
            if ($schema===false) throw new RuntimeException('Missing module schema.');
            cms_transaction($db,static function(PDO $db) use ($id,$schema) {
                $db->exec($schema);
                cms_query($db,'INSERT INTO module_schema(module_id,version) VALUES(?,1)',[$id]);
            });
        } elseif ((int)$version!==1) throw new RuntimeException('Unsupported module schema.');
        return $db;
    } finally {fclose($lock);}
}
function cms_rate_reserve(string $scope,string $actor,int $limit,int $seconds): bool {
    if ($limit<1 || $seconds<1) throw new InvalidArgumentException('Invalid rate policy.');
    $db=cms_db();$bucket=intdiv(time(),$seconds)*$seconds;
    return cms_transaction($db,static function(PDO $db) use ($scope,$actor,$limit,$bucket,$seconds) {
        cms_query($db,'DELETE FROM rate_events WHERE scope=? AND bucket<?',[$scope,$bucket-$seconds]);
        $q=cms_query($db,'INSERT INTO rate_events(scope,actor,bucket,count) VALUES(?,?,?,1)
            ON CONFLICT(scope,actor,bucket) DO UPDATE SET count=count+1 WHERE count<?',[$scope,$actor,$bucket,$limit]);
        return $q->rowCount()===1;
    });
}
function cms_db_snapshot(): string {
    $db=cms_db();$dir=sps_private_area('core-backups');
    $path=$dir.'/core-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)).'.sqlite3';
    $mask=umask(0077);
    try {
        $db->exec('VACUUM INTO '.$db->quote($path));
        if (!chmod($path,0600)) throw new RuntimeException('Cannot protect backup.');
        $check=cms_db_connect($path);
        if ($check->query('PRAGMA quick_check')->fetchColumn()!=='ok' || $check->query('PRAGMA foreign_key_check')->fetch()!==false)
            throw new RuntimeException('Backup verification failed.');
        $check=null;return basename($path);
    } catch (Throwable $e) {if (is_file($path)) unlink($path);throw $e;}
    finally {umask($mask);}
}
