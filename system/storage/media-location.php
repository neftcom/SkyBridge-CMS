<?php
require_once __DIR__.'/paths.php';
require_once __DIR__.'/file-identity.php';
require_once dirname(__DIR__).'/core/media-records.php';
require_once dirname(__DIR__).'/core/media-references.php';

// Administrative paths are virtual tree labels only. No runtime opens the
// original bytes from data/media. Stable public addresses resolve by ID.
function cms_media_location(string $relative,?string $site=null,string $profile='media-public',bool $allowRoot=false): string {
    if (!cms_file_relative_valid($relative,$profile,$allowRoot)) throw new InvalidArgumentException('Invalid media location.');
    return sps_data_root($site).'/media'.($relative===''?'':'/'.$relative);
}
function cms_media_relative_path($path,?string $site=null,bool $allowRoot=false): string {
    return cms_file_relative_to_root(sps_data_root($site).'/media',$path,$allowRoot);
}
function cms_media_database(?string $site=null): ?PDO {
    $local=defined('DR')?DR:dirname(__DIR__,2);
    if ($site===null||$site===$local) return cms_db_exists()?cms_db():null;
    return cms_media_read_existing($site);
}
function cms_media_snapshot(?string $site,callable $read): mixed {
    $db=cms_media_database($site);
    if (!$db) return null;
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
function cms_media_admin_node(string $path): ?array {
    $relative=cms_media_relative_path($path,null,true);
    if ($relative==='') return ['node_id'=>'','kind'=>'folder','name'=>''];
    return cms_media_snapshot(null,static fn(PDO $db)=>cms_media_record_by_path($db,$relative));
}
function cms_media_public_node(string $address,?string $site=null): ?array {
    return cms_media_snapshot($site,static fn(PDO $db)=>cms_media_record_by_address($db,$address));
}
// A single request registry also permits long-running workers to release
// a verified projection immediately. Only paths created by this request
// can be released; never unlink an unrelated path or a symlink.
final class CmsMediaProjections {
    private static array $paths=[];
    private static bool $registered=false;
    public static function retain(string $path): void {
        if (!self::$registered) {
            register_shutdown_function(static function() {
                foreach(array_keys(self::$paths) as $path) {
                    try {self::release($path);} catch(Throwable $e) {error_log('CMS: media projection cleanup failed');}
                }
            });
            self::$registered=true;
        }
        self::$paths[$path]=true;
    }
    public static function release(string $path): void {
        if (!isset(self::$paths[$path])) return;
        clearstatcache(true,$path);
        if (is_link($path)||(file_exists($path)&&(!is_file($path)||realpath($path)!==$path||!@unlink($path))))
            throw new RuntimeException('Cannot release media projection.');
        unset(self::$paths[$path]);
    }
}
// Consumers that require an OS pathname (GD, fileinfo, PDF parser, ZIP export)
// receive a private, request-lifetime projection of an exact verified version.
// This is not a second media repository and never becomes a write target.
function cms_media_materialize(PDO $db,array $row,string $site): string {
    if (!$db->inTransaction()) throw new LogicException('Media snapshot required.');
    require_once dirname(__DIR__).'/private-storage.php';
    $dir=sps_private_mkdir(sps_data_path('temp/media-projection',$site));
    $path=$dir.'/'.bin2hex(random_bytes(16)).'.'.strtolower(pathinfo($row['name'],PATHINFO_EXTENSION));
    $mask=umask(0077);try {$out=fopen($path,'xb');} finally {umask($mask);}
    if (!$out) throw new RuntimeException('Cannot stage verified file.');
    try {cms_file_record_verify($db,$row+['version'=>(int)$row['head_version']],$out);if (!fflush($out)) throw new RuntimeException('Cannot flush media projection.');}
    catch(Throwable $e) {fclose($out);@unlink($path);throw $e;}
    fclose($out);
    CmsMediaProjections::retain($path);
    return $path;
}
// Use an exact already resolved version for path-only codecs. No second
// lookup by address and no accumulation of projected originals in a worker.
function cms_media_with_projection(PDO $db,array $row,string $site,callable $inspect): mixed {
    $path=cms_media_materialize($db,$row,$site);
    try {return $inspect($path);}
    finally {CmsMediaProjections::release($path);}
}
function cms_media_existing(string $relative,?string $site=null,string $profile='media-public',string $kind='file',bool $allowRoot=false): ?string {
    if ($kind!=='file'||$allowRoot||!cms_file_relative_valid($relative,$profile)) throw new InvalidArgumentException('Invalid media byte address.');
    $site??=defined('DR')?DR:dirname(__DIR__,2);
    return cms_media_snapshot($site,static function(PDO $db)use($relative,$site){
        $row=cms_media_record_by_address($db,$relative);
        return $row?cms_media_materialize($db,$row,$site):null;
    });
}
// The domain adapter must be called only after the existing admin request
// guard. Resolve the real owner under the same DB transaction as the write.
function cms_media_admin_write(callable $fn): mixed {
    if (($GLOBALS['status']??'')!=='admin') throw new DomainException('Media administration denied.');
    $db=cms_db();
    return cms_transaction($db,static function(PDO $db)use($fn){
        $actor=(int)$db->query('SELECT account_id FROM core_site_owner WHERE singleton=1')->fetchColumn();
        if ($actor<1) throw new DomainException('Media administrator unavailable.');
        return $fn($db,$actor);
    });
}
