<?php
require_once __DIR__.'/private-storage.php';
require_once __DIR__.'/backup-validation.php';
require_once __DIR__.'/storage-atomic.php';
require_once __DIR__.'/backup-retention.php';

function sps_backup_lock($exclusive) {
    $dir=sps_data_path('temp');
    // A first CLI run or a freshly unpacked site need not have temp yet.
    if (!is_dir($dir)) sps_private_mkdir($dir);
    return sps_storage_lock($dir.'/content-backup.lock',(bool)$exclusive);
}
// A missing policy (including an upgrade from an older release) is disabled.
function sps_backup_categories(): array {
    return [
        'articles'=>'База SQLite, настройки, учетные данные и личные файлы',
        'images'=>'Изображения (включая загруженные)',
        'files'=>'Прочие загруженные файлы (PDF, документы, видео, архивы)',
        'trash'=>'Корзина загруженных файлов (целиком)'
    ];
}
function sps_backup_selection($value): array {
    $allowed=array_keys(sps_backup_categories());
    if (!is_array($value) || !array_is_list($value) || !$value || count($value)>count($allowed))
        throw new InvalidArgumentException('Выберите хотя бы одну категорию копирования.');
    foreach ($value as $key) if (!is_string($key) || !in_array($key,$allowed,true))
        throw new InvalidArgumentException('Неизвестная категория копирования.');
    if (count(array_unique($value))!==count($value))
        throw new InvalidArgumentException('Повторяющаяся категория копирования.');
    return array_values(array_intersect($allowed,$value));
}
function sps_backup_policy(): array {
    $path=sps_data_path('private/backup-policy.json');
    $default=['enabled'=>false,'include'=>array_keys(sps_backup_categories()),'keep_dates'=>7];
    $stored=sps_storage_json_read($path,$default);
    if (!is_bool($stored['enabled'] ?? null)) throw new RuntimeException('Повреждены настройки копирования.');
    return ['enabled'=>$stored['enabled'],'include'=>sps_backup_selection($stored['include'] ?? null),
        'keep_dates'=>sps_backup_retention($stored['keep_dates'] ?? 7)];
}
function sps_backup_policy_save(bool $enabled,array $include,?int $keep=null): void {
    $include=sps_backup_selection($include);
    $dir=sps_private_mkdir(sps_data_path('private'));
    $lock=sps_storage_lock($dir.'/backup-policy.lock',true);
    try {
        if ($keep===null) {
            try {$keep=sps_backup_policy()['keep_dates'];} catch(Throwable $e) {$keep=7;}
        }
        sps_storage_json_write($dir.'/backup-policy.json',['enabled'=>$enabled,'include'=>$include,'keep_dates'=>sps_backup_retention($keep)]);
    } finally {fclose($lock);}
}
function sps_backup_enabled(): bool {
    try {return sps_backup_policy()['enabled'];}
    catch (Throwable $e) {error_log('SPS: backup policy unavailable; automatic backup disabled');return false;}
}
function sps_backup_folders() {
    return ['data/media','data/config/site-files','data/private/media-trash'];
}
function sps_backup_walk($relative) {
    if (!str_starts_with($relative,'data/')) throw new RuntimeException('Неизвестная область резервирования.');
    $abs=sps_data_path(substr($relative,5));
    if (is_file($abs)) {yield $relative;return;}
    if (!is_dir($abs)) {
        if (file_exists($abs)) throw new RuntimeException('Недопустимый объект в каталоге материалов.');
        return;
    }
    yield $relative.'/';
    foreach (new FilesystemIterator($abs,FilesystemIterator::SKIP_DOTS) as $entry) {
        $name=$entry->getFilename();
        if ($name[0]==='.' || str_ends_with($name,'.lock')) continue;
        yield from sps_backup_walk($relative.'/'.$name);
    }
}
function sps_backup_is_image(string $name): bool {
    return in_array(strtolower(pathinfo($name,PATHINFO_EXTENSION)),
        ['jpg','jpeg','jfif','png','gif','webp','avif','svg','ico','bmp','tif','tiff','heic','heif','jxl','apng'],true);
}
function sps_backup_files(?array $include=null) {
    $scope=sps_backup_selection($include ?? array_keys(sps_backup_categories()));
    // Database and private file payloads are one backup category.
    if (in_array('articles',$scope,true)) {
        require_once __DIR__.'/core/db.php';
        if (cms_db_exists()) foreach(cms_db()->query('SELECT file_id,bytes,sha256 FROM core_user_files ORDER BY file_id') as $row) {
            $id=$row['file_id'];
            if (!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new RuntimeException('Invalid private file identity.');
            $name='data/private/user-files/'.$id;$path=DR.'/'.$name;
            if (realpath($path)!==$path||!is_file($path)||filesize($path)!==(int)$row['bytes']||hash_file('sha256',$path)!==$row['sha256']) throw new RuntimeException('Missing or damaged private file.');
            yield $name;
        }
    }
    foreach (sps_backup_folders() as $folder) {
        if ($folder==='data/media') {
            if (!in_array('images',$scope,true) && !in_array('files',$scope,true)) continue;
            foreach (sps_backup_walk($folder) as $name) {
                if (str_ends_with($name,'/') || in_array(sps_backup_is_image($name)?'images':'files',$scope,true))
                    yield $name;
            }
        } elseif ($folder==='data/private/media-trash') {
            // A deleted directory can contain mixed file types. Preserve the
            // entire trash entry (metadata and payload) only if explicitly selected.
            if (in_array('trash',$scope,true)) yield from sps_backup_walk($folder);
        } elseif (in_array('articles',$scope,true)) yield from sps_backup_walk($folder);
    }
}
function sps_backup_scope_mask(array $include): int {
    $include=sps_backup_selection($include);$mask=0;
    foreach (array_keys(sps_backup_categories()) as $bit=>$key)
        if (in_array($key,$include,true)) $mask|=1<<$bit;
    return $mask;
}
function sps_backup_id_for(string $day,array $include): string {
    $day=sps_backup_day($day);$mask=sps_backup_scope_mask($include);
    return $day.($mask===15?'':'-s'.$mask);
}
// Legacy full archives keep their original filename. Partial archives must
// never replace full archives or archives with a different selection.
function sps_backup_id($id): string {
    if (!is_string($id) || !preg_match('/^(\\d{4}-\\d{2}-\\d{2})(?:-s([1-9]|1[0-4]))?$/D',$id,$m))
        throw new RuntimeException('Выберите копию.');
    sps_backup_day($m[1]);return $id;
}
function sps_backup_id_scope(string $id): array {
    $id=sps_backup_id($id);$mask=strlen($id)===10?15:(int)substr($id,12);$include=[];
    foreach (array_keys(sps_backup_categories()) as $bit=>$key) if ($mask&(1<<$bit)) $include[]=$key;
    return $include;
}
function sps_backup_day($day) {
    if (!is_string($day) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$day,$m)
        || !checkdate((int)$m[2],(int)$m[3],(int)$m[1])) throw new RuntimeException('Выберите дату копии.');
    return $day;
}
function sps_backup_list($dir) {
    $dates=[];
    foreach (glob($dir.'/????-??-??*.zip') ?: [] as $path) {
        if (is_link($path) || !is_file($path)) continue;
        try {$dates[]=sps_backup_id(basename($path,'.zip'));}
        catch (RuntimeException $error) {continue;}
    }
    usort($dates,static fn($a,$b)=>strcmp(substr($b,0,10),substr($a,0,10))
        ?: (filemtime($dir.'/'.$b.'.zip')<=>filemtime($dir.'/'.$a.'.zip')) ?: strcmp($b,$a));
    return $dates;
}
function sps_backup_remove_tree($dir) {
    if (!is_dir($dir) || is_link($dir)) return;
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $removed=$f->isDir() && !$f->isLink()?@rmdir($f->getPathname()):@unlink($f->getPathname());
        if (!$removed) throw new RuntimeException('Не удалось очистить временный каталог восстановления.');
    }
    if (!@rmdir($dir)) throw new RuntimeException('Не удалось очистить временный каталог восстановления.');
}
// Restore only into a newly created private staging directory. Validate the
// full directory, member types, lengths and free space before writing anything.
function sps_backup_unpack($archive,$dest) {
    if (!is_string($dest)) throw new RuntimeException('Выберите новый каталог проверки.');
    return sps_backup_verify_archive($archive,$dest);
}
// The same preflight and stream checks apply to verification and restoration.
// Verification alone never writes extracted files.
function sps_backup_verify_archive($archive,?string $dest=null) {
    if (!class_exists('ZipArchive')) throw new RuntimeException('Для копий требуется расширение PHP ZIP.');
    if (!is_string($archive) || is_link($archive) || !is_file($archive))
        throw new RuntimeException('Архив недоступен.');
    if ($dest!==null && (realpath(dirname($dest))!==dirname($dest) || file_exists($dest) || is_link($dest)))
        throw new RuntimeException('Выберите новый каталог проверки.');
    $zip=new ZipArchive();$opened=false;$created=false;
    try {
        if ($zip->open($archive,ZipArchive::RDONLY)!==true) throw new RuntimeException('Не удалось открыть копию.');
        $opened=true;
        $info=$zip->statName('manifest.json');
        if (!$info || $info['size']>8*1024*1024 || $zip->numFiles>200000)
            throw new RuntimeException('Недоступна опись копии или превышен размер описи.');
        $raw=$zip->getFromName('manifest.json',8*1024*1024);
        if (!is_string($raw)) throw new RuntimeException('Не удалось прочитать опись.');
        $manifest=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
        if (!is_array($manifest)) throw new RuntimeException('Повреждена опись копии.');
        $roots=sps_backup_folders();
        $entries=[];
        for ($i=0;$i<$zip->numFiles;$i++) {
            $entry=$zip->statIndex($i);
            if (!$entry || !$zip->getExternalAttributesIndex($i,$opsys,$attrs))
                throw new RuntimeException('Не удалось проверить тип элемента архива.');
            $mode=$opsys===3?(($attrs>>16)&0170000):0;
            $entry['special']=!in_array($mode,[0,str_ends_with($entry['name'],'/')?0040000:0100000],true);
            $entry['encrypted']=($entry['encryption_method'] ?? 0)!==0;
            $entries[]=$entry;
        }
        $space=$dest===null?PHP_INT_MAX:disk_free_space(dirname($dest));
        if ($space===false) throw new RuntimeException('Не удалось определить свободное место.');
        $plan=sps_backup_preflight($manifest,$entries,$roots,(int)min($space,PHP_INT_MAX));
        if ($dest!==null) {
            if (!mkdir($dest,0700)) throw new RuntimeException('Не удалось создать каталог проверки.');
            $created=true;
        }
        foreach ($manifest['files'] as $name=>$digest) {
            $isDir=str_ends_with($name,'/');$target=null;
            if ($dest!==null) {
                $target=$dest.'/'.rtrim($name,'/');
                $parent=$isDir?$target:dirname($target);
                if (!is_dir($parent) && !mkdir($parent,0700,true)) throw new RuntimeException('Не удалось создать каталог восстановления.');
            }
            if ($isDir) continue;
            $in=$zip->getStream($name);
            if (!$in) throw new RuntimeException('Не удалось прочитать файл архива.');
            $out=null;
            try {
                if ($target!==null) {
                    $out=fopen($target,'xb');
                    if (!$out) throw new RuntimeException('Не удалось восстановить файл.');
                }
                sps_backup_copy_checked($in,$out,$plan['members'][$name],$digest);
                if ($out!==null) {
                    $closed=fclose($out);$out=null;
                    if (!$closed) throw new RuntimeException('Не удалось завершить запись восстановленного файла.');
                    sps_backup_verify_restored_file($target,$plan['members'][$name],$digest);
                    if ($name==='data/private/core/site.sqlite3') {
                        require_once __DIR__.'/core/db.php';
                        if (!chmod($target,0600)) throw new RuntimeException('Cannot protect restored database.');
                        $check=cms_db_connect($target);cms_db_require_version($check);
                        $check->exec('PRAGMA query_only=ON');
                        if ((int)$check->query('PRAGMA user_version')->fetchColumn()!==CMS_DB_SCHEMA || $check->query('PRAGMA quick_check')->fetchColumn()!=='ok' || $check->query('PRAGMA foreign_key_check')->fetch()!==false) throw new RuntimeException('Restored database failed integrity checks.');
                        $check=null;
                    }
                }
            } finally {if (is_resource($out)) fclose($out);fclose($in);}
        }
        if ($dest!==null&&isset($manifest['files']['data/private/core/site.sqlite3'])) {
            $db=cms_db_connect($dest.'/data/private/core/site.sqlite3');$db->exec('PRAGMA query_only=ON');
            $expected=[];
            foreach($db->query('SELECT file_id,bytes,sha256 FROM core_user_files') as $row) {
                $name='data/private/user-files/'.$row['file_id'];$expected[$name]=true;$path=$dest.'/'.$name;
                if (!preg_match('/^[a-f0-9]{32}$/D',$row['file_id'])||!isset($manifest['files'][$name])||!is_file($path)||filesize($path)!==(int)$row['bytes']||hash_file('sha256',$path)!==$row['sha256']||!chmod($path,0600)) throw new RuntimeException('Private file does not match restored database.');
            }
            foreach($manifest['files'] as $name=>$digest) if (str_starts_with($name,'data/private/user-files/')&&!isset($expected[$name])) throw new RuntimeException('Unexpected private file.');
            $db=null;
        }
        return $manifest;
    } catch (Throwable $e) {
        if ($created) {
            try {sps_backup_remove_tree($dest);}
            catch (Throwable $cleanup) {error_log('SPS: failed restore staging cleanup');}
        }
        throw $e;
    } finally {if ($opened) $zip->close();}
}
function sps_backup_create($force=false,?array $include=null) {
    $include=sps_backup_selection($include ?? array_keys(sps_backup_categories()));
    $dir=sps_private_area('backups');$day=sps_backup_id_for(date('Y-m-d'),$include);$final=$dir.'/'.$day.'.zip';
    if (is_link($final) || (file_exists($final) && !is_file($final))) throw new RuntimeException('Недопустимый файл копии.');
    if (!$force && is_file($final)) return $day;
    $mutex=sps_storage_lock($dir.'/backup.lock',true);
    $tmp=$dir.'/.build-'.bin2hex(random_bytes(12));
    try {
        if (is_link($final) || (file_exists($final) && !is_file($final))) throw new RuntimeException('Недопустимый файл копии.');
        if (!$force && is_file($final)) return $day;
        if (!class_exists('ZipArchive')) throw new RuntimeException('Для копий требуется расширение PHP ZIP.');
        $gate=sps_backup_lock(true);$zip=new ZipArchive();$snapshot=null;
        try {
            if ($zip->open($tmp,ZipArchive::CREATE|ZipArchive::EXCL)!==true) throw new RuntimeException('Не удалось создать архив.');
            $manifest=['version'=>1,'created'=>date(DATE_ATOM),'include'=>$include,'files'=>[]];
            foreach (sps_backup_files($include) as $name) {
                if (str_ends_with($name,'/')) {$ok=$zip->addEmptyDir(rtrim($name,'/'));$digest=null;}
                else {
                    $digest=hash_file('sha256',DR.'/'.$name);$ok=$digest!==false && $zip->addFile(DR.'/'.$name,$name);
                    if ($ok && preg_match('/\.(?:zip|pdf|jpe?g|webp|png|gif|mp4)$/i',$name)) $zip->setCompressionName($name,ZipArchive::CM_STORE);
                }
                if (!$ok) throw new RuntimeException('Не удалось скопировать материал.');
                $manifest['files'][$name]=$digest;
            }
            require_once __DIR__.'/core/db.php';
            if (in_array('articles',$include,true)&&cms_db_exists()) {
                $snapshot=sps_data_path('private/core-backups/'.cms_db_snapshot());
                $name='data/private/core/site.sqlite3';
                $digest=hash_file('sha256',$snapshot);
                if ($digest===false||!$zip->addFile($snapshot,$name)) throw new RuntimeException('Could not archive SQLite snapshot.');
                $manifest['files'][$name]=$digest;
            }
            if (!$manifest['files']) throw new RuntimeException('Нет материалов в выбранных категориях.');
            if (!$zip->addFromString('manifest.json',json_encode($manifest,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)) || !$zip->close())
                throw new RuntimeException('Не удалось завершить архив.');
        } finally {unset($zip);if ($snapshot!==null&&is_file($snapshot)) unlink($snapshot);fclose($gate);}
        sps_backup_verify_archive($tmp);
        if (!chmod($tmp,0600) || !rename($tmp,$final)) throw new RuntimeException('Не удалось сохранить проверенную копию.');
        // Only a newly verified archive can trigger retention. A partial backup
        // never removes a full backup or another scope. Damaged policy => keep all.
        try {$keep=sps_backup_policy()['keep_dates'];} catch(Throwable $e) {$keep=0;}
        foreach (sps_backup_retention_candidates(sps_backup_list($dir),$day,$keep) as $old) {
            $candidate=$dir.'/'.$old.'.zip';
            if (!is_link($candidate) && is_file($candidate) && !@unlink($candidate))
                error_log('SPS: backup retention cleanup deferred');
        }
        return $day;
    } finally {if (is_file($tmp)) unlink($tmp);fclose($mutex);}
}

// Both automatic entry points use the same opt-in policy.
function sps_backup_daily(): ?string {
    $policy=sps_backup_policy();
    return $policy['enabled']?sps_backup_create(false,$policy['include']):null;
}
function sps_backup_dashboard() {
    if (!sps_backup_enabled()) return;
    $retry=sps_data_path('logs/backup-retry.dat');
    if (is_file($retry) && filemtime($retry)>time()-3600) return;
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    try {
        sps_backup_daily();
        if (is_file($retry)) unlink($retry);
    } catch (Throwable $e) {
        touch($retry);
        error_log('SPS: не удалось создать ежедневную копию материалов.');
    }
}
