<?php
require_once dirname(__DIR__).'/core/module-store.php';
// Low-level record boundary. Callers resolve trusted storage paths and hold
// existing collection locks. Missing optional records are distinct from
// empty records; malformed paths and unreadable files never become empty data.
function sps_record_read_bytes(string $path,bool $optional=false,?PDO $snapshot=null): ?string {
    $a=cms_store_address($path);
    if ($a!==null) {
        $v=cms_store_read($a,$snapshot);
        if ($v===null&&!$optional) throw new RuntimeException('Logical record unavailable.');
        return $v;
    }
    if ($snapshot!==null) throw new LogicException('Physical file is not a database record.');
    if ($path==='' || is_link($path)) throw new RuntimeException('Недопустимый файл записи.');
    if (!file_exists($path)) {
        if ($optional) return null;
        throw new RuntimeException('Запись недоступна.');
    }
    if (!is_file($path)) throw new RuntimeException('Недопустимый файл записи.');
    $bytes=@file_get_contents($path);
    if ($bytes===false) throw new RuntimeException('Не удалось прочитать запись.');
    return $bytes;
}
// Length framing avoids collisions caused by joining arbitrary record fields.
function sps_record_revision(string ...$parts): string {
    $hash=hash_init('sha256');
    foreach ($parts as $part) {
        hash_update($hash,strlen($part).':');
        hash_update($hash,$part);
    }
    return hash_final($hash);
}
