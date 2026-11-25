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
