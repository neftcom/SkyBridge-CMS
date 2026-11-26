<?php
function sps_storage_atomic($path,$body,$keepAccess=false) {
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
function sps_storage_write_batch(array $files,array $expected=[]): void {
    $before=[];$written=[];
    foreach ($files as $path=>$bytes) {
        if (!is_string($path) || !is_string($bytes) || is_link($path)
            || (file_exists($path) && !is_file($path)) || !is_dir(dirname($path))
            || realpath(dirname($path))!==dirname($path))
            throw new RuntimeException('Недопустимый файл хранилища.');
        $before[$path]=is_file($path)?file_get_contents($path):null;
        if ($before[$path]===false) throw new RuntimeException('Не удалось прочитать исходный файл.');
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
