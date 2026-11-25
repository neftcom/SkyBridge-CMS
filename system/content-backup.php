<?php
require_once __DIR__.'/private-storage.php';

function sps_backup_lock($exclusive) {
    $file=fopen(DR.'/data/temp/content-backup.lock','c');
    if (!$file || !flock($file,$exclusive?LOCK_EX:LOCK_SH)) throw new RuntimeException('Не удалось зафиксировать состояние материалов.');
    return $file;
}
function sps_backup_folders() {
    $folders=['data/media','data/pages','data/navigation','data/history','data/config/site-files','data/modules/sps-expert','data/modules/file_manager','data/modules/site-editor','data/private/media-trash'];
    foreach (['advantages','documents','events','experts','gratitude','jobs','news-digest','newstape','scientific','snippets','mod.sitemap'] as $module)
        $folders[]='data/modules/'.$module;
    return $folders;
}
function sps_backup_walk($relative) {
    $abs=DR.'/'.$relative;
    if (is_link($abs)) throw new RuntimeException('В каталоге материалов обнаружена символическая ссылка.');
    if (is_file($abs)) {yield $relative;return;}
    if (!is_dir($abs)) return;
    yield $relative.'/';
    foreach (new FilesystemIterator($abs,FilesystemIterator::SKIP_DOTS) as $entry) {
        $name=$entry->getFilename();
        if ($name[0]==='.' || str_ends_with($name,'.lock')) continue;
        yield from sps_backup_walk($relative.'/'.$name);
    }
}
function sps_backup_files() {
    foreach (sps_backup_folders() as $folder) yield from sps_backup_walk($folder);
}
function sps_backup_day($day) {
    if (!is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day)) throw new RuntimeException('Выберите дату копии.');
    return $day;
}
function sps_backup_list($dir) {
    $dates=[];
    foreach (glob($dir.'/????-??-??.zip') ?: [] as $path) $dates[]=basename($path,'.zip');
    rsort($dates,SORT_STRING);return $dates;
}
function sps_backup_remove_tree($dir) {
    if (!is_dir($dir)) return;
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {if ($f->isDir() && !$f->isLink()) rmdir($f->getPathname());else unlink($f->getPathname());}
    rmdir($dir);
}
// Restore only into a newly created private staging directory. Every member is checked against the manifest.
function sps_backup_unpack($archive,$dest) {
    if (!class_exists('ZipArchive')) throw new RuntimeException('Для копий требуется расширение PHP ZIP.');
    if (!mkdir($dest,0700)) throw new RuntimeException('Каталог проверки уже существует или недоступен.');
    $zip=new ZipArchive();$opened=false;
    try {
        if ($zip->open($archive,ZipArchive::RDONLY)!==true) throw new RuntimeException('Не удалось открыть копию.');
        $opened=true;
        $manifest=json_decode((string)$zip->getFromName('manifest.json'),true,512,JSON_THROW_ON_ERROR);
        if (($manifest['version'] ?? null)!==1 || !is_array($manifest['files'] ?? null) || !$manifest['files']
            || $zip->numFiles!==count($manifest['files'])+1) throw new RuntimeException('Состав копии не совпадает с описью.');
        $roots=sps_backup_folders();
        // Version 1 archives from earlier installations remain restorable into staging.
        $roots=array_merge($roots,['files','data/bloks','data/storage/article-history','data/storage/module-settings','data/storage/site-files']);
        foreach (['advantages','documents','events','experts','gratitude','jobs','news-digest','newstape','scientific','snippets'] as $id) $roots[]='data/storage/module.'.$id;
        foreach ($manifest['files'] as $name=>$digest) {
            if (!is_string($name)) throw new RuntimeException('Недопустимое имя в копии.');
            $path=rtrim($name,'/');
            if (str_contains($path,'\\') || preg_match('~(^|/)(?:\.|$)|//|[\x00-\x1f:]~',$path)
                || !array_filter($roots,static fn($r)=>$r===$path || str_starts_with($path,$r.'/'))
                || $zip->locateName($name)===false) throw new RuntimeException('Недопустимый путь в копии.');
            $target=$dest.'/'.$path;
            $isDir=str_ends_with($name,'/');$parent=$isDir?$target:dirname($target);
            if (!is_dir($parent) && !mkdir($parent,0700,true)) throw new RuntimeException('Не удалось создать каталог восстановления.');
            if ($isDir) {if ($digest!==null) throw new RuntimeException('Повреждена опись каталога.');continue;}
            $in=$zip->getStream($name);$out=fopen($target,'xb');
            if (!$in || !$out) throw new RuntimeException('Не удалось восстановить файл.');
            try {if (stream_copy_to_stream($in,$out)===false) throw new RuntimeException('Ошибка распаковки.');}
            finally {fclose($in);fclose($out);}
            if (!is_string($digest) || !hash_equals($digest,(string)hash_file('sha256',$target))) throw new RuntimeException('Файл не прошел проверку SHA-256.');
        }
        return $manifest;
    } catch (Throwable $e) {sps_backup_remove_tree($dest);throw $e;}
    finally {if ($opened) $zip->close();}
}
function sps_backup_create($force=false) {
    $dir=sps_private_area('backups');$day=date('Y-m-d');$final=$dir.'/'.$day.'.zip';
    if (!$force && is_file($final)) return $day;
    $mutex=fopen($dir.'/backup.lock','c');
    if (!$mutex || !flock($mutex,LOCK_EX)) throw new RuntimeException('Копирование временно недоступно.');
    $tmp=$dir.'/.build-'.bin2hex(random_bytes(12));$stage=sps_private_mkdir(sps_data_path('temp/restore')).'/.check-'.bin2hex(random_bytes(12));
    try {
        if (!$force && is_file($final)) return $day;
        if (!class_exists('ZipArchive')) throw new RuntimeException('Для копий требуется расширение PHP ZIP.');
        $gate=sps_backup_lock(true);$zip=new ZipArchive();
        try {
            if ($zip->open($tmp,ZipArchive::CREATE|ZipArchive::EXCL)!==true) throw new RuntimeException('Не удалось создать архив.');
            $manifest=['version'=>1,'created'=>date(DATE_ATOM),'files'=>[]];
            foreach (sps_backup_files() as $name) {
                if (str_ends_with($name,'/')) {$ok=$zip->addEmptyDir(rtrim($name,'/'));$digest=null;}
                else {
                    $digest=hash_file('sha256',DR.'/'.$name);$ok=$digest!==false && $zip->addFile(DR.'/'.$name,$name);
                    if ($ok && preg_match('/\.(?:zip|pdf|jpe?g|webp|png|gif|mp4)$/i',$name)) $zip->setCompressionName($name,ZipArchive::CM_STORE);
                }
                if (!$ok) throw new RuntimeException('Не удалось скопировать материал.');
                $manifest['files'][$name]=$digest;
            }
            if (!$zip->addFromString('manifest.json',json_encode($manifest,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)) || !$zip->close())
                throw new RuntimeException('Не удалось завершить архив.');
        } finally {unset($zip);fclose($gate);}
        sps_backup_unpack($tmp,$stage);
        if (!chmod($tmp,0600) || !rename($tmp,$final)) throw new RuntimeException('Не удалось сохранить проверенную копию.');
        foreach (array_slice(sps_backup_list($dir),7) as $old) unlink($dir.'/'.$old.'.zip');
        return $day;
    } finally {if (is_file($tmp)) unlink($tmp);sps_backup_remove_tree($stage);fclose($mutex);}
}

// On a hosting account without cron, the first administrator visit each day is sufficient.
function sps_backup_dashboard() {
    $retry=DR.'/data/logs/backup-retry.dat';
    if (is_file($retry) && filemtime($retry)>time()-3600) return;
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    try {
        sps_backup_create();
        if (is_file($retry)) unlink($retry);
    } catch (Throwable $e) {
        touch($retry);
        error_log('SPS: не удалось создать ежедневную копию материалов.');
    }
}
