<?php
require_once dirname(__DIR__).'/core/module-store.php';
// Low-level record boundary. Callers resolve trusted storage paths and hold
// existing collection locks. Missing optional records are distinct from
// empty records; malformed paths and unreadable files never become empty data.
function sps_record_read_bytes(string $path,bool $optional=false,?PDO $snapshot=null,?int $limit=null): ?string {
    if ($limit!==null&&$limit<0) throw new InvalidArgumentException('Invalid record read budget.');
    $a=cms_store_address($path);
    if ($a!==null) {
        $v=cms_store_read($a,$snapshot);
        if ($v===null&&!$optional) throw new RuntimeException('Logical record unavailable.');
        if ($limit!==null&&$v!==null&&strlen($v)>$limit) throw new LengthException('Record read budget exceeded.');
        return $v;
    }
    if ($snapshot!==null) throw new LogicException('Physical file is not a database record.');
    if ($path==='' || is_link($path)) throw new RuntimeException('Недопустимый файл записи.');
    if (!file_exists($path)) {
        if ($optional) return null;
        throw new RuntimeException('Запись недоступна.');
    }
    if (!is_file($path)) throw new RuntimeException('Недопустимый файл записи.');
    if ($limit!==null) {
        require_once __DIR__.'/file-stream.php';
        $stream=cms_file_open_regular($path);
        if ($stream===null) throw new RuntimeException('File source unavailable.');
        try {
            $before=fstat($stream);
            if (!$before) throw new RuntimeException('File metadata unavailable.');
            if ($before['size']>$limit) throw new LengthException('Record read budget exceeded.');
            $bytes=stream_get_contents($stream,$before['size']===PHP_INT_MAX?-1:$before['size']+1);
            $after=fstat($stream);
            if ($bytes===false||!$after||cms_file_stat_identity($before)!==cms_file_stat_identity($after)||strlen($bytes)!==$before['size'])
                throw new RuntimeException('File source changed.');
            return $bytes;
        } finally {fclose($stream);}
    }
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
