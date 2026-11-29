<?php
require_once dirname(__DIR__).'/private-storage.php';
require_once dirname(__DIR__).'/storage-atomic.php';
require_once __DIR__.'/module-lifecycle.php';

const CMS_SQLITE_TARGET='3.54.1';
const CMS_DB_SCHEMA=26;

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
    $access=file_get_contents(__DIR__.'/access-schema.sql');
    $content=file_get_contents(__DIR__.'/content-schema.sql');
    $languages=file_get_contents(__DIR__.'/content-language.sql');
    $sections=file_get_contents(__DIR__.'/site-sections.sql');
    $pages=file_get_contents(__DIR__.'/content-pages.sql');
    $scoped=file_get_contents(__DIR__.'/content-access.sql');
    $delivery=file_get_contents(__DIR__.'/content-delivery.sql');
    $imports=file_get_contents(__DIR__.'/content-import.sql');
    $branding=file_get_contents(__DIR__.'/branding.sql');
    if ($branding===false) throw new RuntimeException('Missing site identity schema.');
    if ($imports===false) throw new RuntimeException('Missing content import schema.');
    if ($delivery===false) throw new RuntimeException('Missing content delivery schema.');
    if ($scoped===false) throw new RuntimeException('Missing scoped access schema.');
    if ($pages===false) throw new RuntimeException('Missing typed page schema.');
    if ($sections===false) throw new RuntimeException('Missing site section schema.');
    if ($languages===false) throw new RuntimeException('Missing content language schema.');
    if ($content===false) throw new RuntimeException('Missing content schema.');
    if ($access===false) throw new RuntimeException('Missing access schema.');
    if ($records===false) throw new RuntimeException('Missing module store schema.');
    if ($schema===false) throw new RuntimeException('Missing SQLite schema.');
    cms_transaction($db,static function(PDO $db) use ($schema,$records,$access,$content,$languages,$sections,$pages,$scoped,$delivery,$imports,$branding) {
        $db->exec($schema);
        $db->exec($records);
        $db->exec($access);
        $db->exec($content);
        $db->exec($languages);
        $db->exec($sections);
        $db->exec($pages);
        $db->exec($scoped);
        $db->exec($delivery);
        $db->exec($imports);
        $db->exec($branding);
        require_once __DIR__.'/access.php';
        cms_access_initialize($db);
        require_once __DIR__.'/pages.php';
        cms_page_initialize($db);
        require_once __DIR__.'/content.php';
        cms_content_initialize($db);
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
function cms_db_snapshot(): string {
    $db=cms_db();$dir=sps_private_area('core-backups');
    $path=$dir.'/core-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)).'.sqlite3';
    $mask=umask(0077);
    try {
        $db->exec('VACUUM INTO '.$db->quote($path));
        if (!chmod($path,0600)) throw new RuntimeException('Cannot protect backup.');
        $check=cms_db_connect($path);
        $check->exec('DELETE FROM core_account_challenges; DELETE FROM core_user_sessions');
        // Expiring browser credentials are never restored from an archive.
        if ($check->query("SELECT 1 FROM sqlite_schema WHERE type='table' AND name='mod_ai_chat__guest_sessions'")->fetchColumn()!==false)
            $check->exec('DELETE FROM mod_ai_chat__guest_threads WHERE expires_at<=unixepoch(); DELETE FROM mod_ai_chat__guest_sessions');
        // Eliminate deleted credentials from free pages of the snapshot as well.
        $check->exec('VACUUM');
        if ($check->query('PRAGMA quick_check')->fetchColumn()!=='ok' || $check->query('PRAGMA foreign_key_check')->fetch()!==false)
            throw new RuntimeException('Backup verification failed.');
        $check=null;return basename($path);
    } catch (Throwable $e) {if (is_file($path)) unlink($path);throw $e;}
    finally {umask($mask);}
}
