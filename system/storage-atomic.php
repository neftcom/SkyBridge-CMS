<?php
require_once __DIR__.'/storage/record-io.php';
function sps_storage_atomic($path,$body,$keepAccess=false) {
    $a=is_string($path)?cms_store_address($path):null;
    if ($a!==null) {if (!is_string($body)) throw new InvalidArgumentException('Invalid record.');cms_store_write($a,$body);return;}
    if (!is_string($path) || is_link($path) || (file_exists($path) && !is_file($path)) || !is_dir(dirname($path)))
        throw new RuntimeException('Недопустимый файл хранилища.');
    $tmp=tempnam(dirname($path),'.sps-');
    if (!$tmp) throw new RuntimeException('Не удалось создать временный файл.');
    try {
        if (dirname($tmp)!==realpath(dirname($path)) || file_put_contents($tmp,$body)!==strlen($body))
            throw new RuntimeException('Не удалось записать временный файл.');
        if ($keepAccess && is_file($path)) {
            if (is_link($path)) throw new RuntimeException('Настройки должны находиться в обычном файле.');
            // A privileged CLI password reset must keep the configuration readable by PHP.
            if (fileowner($tmp)===0) {
                if (!chown($tmp,fileowner($path)) || !chgrp($tmp,filegroup($path)))
                    throw new RuntimeException('Не удалось сохранить владельца конфигурации.');
            } elseif (filegroup($tmp)!==filegroup($path) && !@chgrp($tmp,filegroup($path))) {
                throw new RuntimeException('Не удалось сохранить группу конфигурации.');
            }
            if (!chmod($tmp,fileperms($path)&0777)) throw new RuntimeException('Не удалось сохранить режим доступа.');
        }
        if (!rename($tmp,$path))
            throw new RuntimeException('Не удалось сохранить материал.');
    } finally { if (file_exists($tmp)) unlink($tmp); }
}

// A caller holds the section write lock. Preflight every destination before
// replacing any of them; rollback on a normal write failure. This is not a WAL
// and does not claim crash-atomicity across multiple filesystem renames.
class SpsStorageRollbackException extends RuntimeException {}
function sps_storage_write_batch(array $files,array $expected=[],?array $catalogChange=null): void {
    $records=[];$disk=[];$before=[];
    foreach($files as $path=>$bytes) {
        if (!is_string($path)||!is_string($bytes)) throw new InvalidArgumentException('Invalid batch record.');
        $a=cms_store_address($path);
        if ($a===null) $disk[$path]=$bytes;
        else $records[$path]=[$a,$bytes];
    }
    if (!$records) {
        if ($catalogChange!==null) throw new LogicException('Catalog assignment requires a record batch.');
        sps_storage_write_batch_disk($disk,$expected);return;
    }
    $site=reset($records)[0]['site'];$db=cms_store_db($site,true);
    if ($db->inTransaction()&&$disk) throw new LogicException('Mixed nested batch.');
    $write=static function(PDO $db) use($records,$disk,$expected,$site,$catalogChange,&$before) {
        if ($catalogChange!==null) {
            require_once __DIR__.'/core/catalogs.php';
            $scopes=cms_catalog_change_before($db,$catalogChange);
            // Capture before the index removes the previous identity and cascades its rows.
            $metadata=$catalogChange['metadata']??(
                $catalogChange['old']!==null&&$catalogChange['old']!==$catalogChange['id']
                    ?cms_meta_snapshot($db,$catalogChange['module'],$catalogChange['old']):null);
        }
        foreach($records as $path=>[$a,$bytes]) {
            if ($a['site']!==$site) throw new LogicException('Cross-site batch.');
            $raw=cms_store_read($a);
            if (array_key_exists($path,$expected)&&$raw!==$expected[$path]) throw new RuntimeException('Logical record changed.');
            if ($raw!==$bytes) cms_store_write_inside($db,$a,$bytes);
        }
        if ($catalogChange!==null) {
            cms_catalog_replace_inside($db,$catalogChange['module'],$catalogChange['id'],$scopes);
            if ($metadata!==null) cms_meta_apply_inside($db,$catalogChange['module'],$catalogChange['id'],$metadata);
        }
        foreach($disk as $path=>$bytes) $before[$path]=sps_record_read_bytes($path,true);
        if ($disk) sps_storage_write_batch_disk($disk,$expected);
    };
    if ($db->inTransaction()) {$write($db);return;}
    $diskDone=false;
    $db->beginTransaction();
    try {$write($db);$diskDone=true;$db->commit();}
    catch(Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        // SQL writes are atomic. Remaining filesystem pages/navigation still
        // require compensating rollback if a final DB commit fails.
        if ($diskDone) foreach($before as $path=>$raw) {
            if ($raw===null) {if (is_file($path)&&!unlink($path)) throw new SpsStorageRollbackException('Disk rollback failed.',0,$e);}
            else sps_storage_atomic($path,$raw);
        }
        throw $e;
    }
}
function sps_storage_write_batch_disk(array $files,array $expected=[]): void {
    $before=[];$written=[];
    foreach ($files as $path=>$bytes) {
        if (!is_string($path) || !is_string($bytes) || is_link($path)
            || (file_exists($path) && !is_file($path)) || !is_dir(dirname($path))
            || realpath(dirname($path))!==dirname($path))
            throw new RuntimeException('Недопустимый файл хранилища.');
        $before[$path]=sps_record_read_bytes($path,true);
        if (array_key_exists($path,$expected) && $before[$path]!==$expected[$path])
            throw new RuntimeException('Исходный файл изменен или целевой адрес уже занят.');
    }
    try {
        foreach ($files as $path=>$bytes) {
            if ($before[$path]===$bytes) continue;
            sps_storage_atomic($path,$bytes);
            $written[]=$path;
        }
    } catch (Throwable $error) {
        $failed=false;
        foreach (array_reverse($written) as $path) {
            try {
                if ($before[$path]===null) {if (!unlink($path)) throw new RuntimeException('Не удалось отменить создание файла.');}
                else sps_storage_atomic($path,$before[$path]);
            } catch (Throwable $rollback) {$failed=true;error_log('SPS: rollback failed for '.basename($path));}
        }
        if ($failed) throw new SpsStorageRollbackException('Не удалось полностью отменить запись. Требуется проверка хранилища.',$error->getCode(),$error);
        throw $error;
    }
}

// Shared file lock for existing backup and section lock paths.
function sps_storage_lock(string $path,bool $exclusive,bool $readWrite=false,bool $nonblocking=false) {
    if (is_link($path) || realpath(dirname($path))!==dirname($path) || (file_exists($path) && !is_file($path)))
        throw new RuntimeException('Недопустимый файл блокировки.');
    $file=@fopen($path,$readWrite?'c+':'c');
    if (!$file) throw new RuntimeException('Не удалось зафиксировать состояние материалов.');
    $stat=fstat($file);
    if (!$stat || ($stat['mode']&0170000)!==0100000 || !flock($file,($exclusive?LOCK_EX:LOCK_SH)|($nonblocking?LOCK_NB:0))) {
        fclose($file);throw new RuntimeException('Не удалось зафиксировать состояние материалов.');
    }
    return $file;
}
