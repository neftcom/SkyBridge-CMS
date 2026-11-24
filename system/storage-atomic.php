<?php
function sps_storage_atomic($path,$body) {
    $tmp=tempnam(dirname($path),'.sps-');
    if (!$tmp) throw new RuntimeException('Не удалось создать временный файл.');
    try {
        if (dirname($tmp)!==realpath(dirname($path)) || file_put_contents($tmp,$body)!==strlen($body) || !rename($tmp,$path))
            throw new RuntimeException('Не удалось сохранить материал.');
    } finally { if (file_exists($tmp)) unlink($tmp); }
}
