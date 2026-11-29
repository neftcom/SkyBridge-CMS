<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__).'/content-backup.php';
require_once __DIR__.'/backup-restore-plan.php';
require_once __DIR__.'/db-update.php';

function cms_recovery_name($name): string {
    if (!is_string($name)||!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$/D',$name)) throw new InvalidArgumentException('Choose a new recovery directory name.');
    return $name;
}
function cms_recovery_archive(string $id): string {
    return sps_data_path('backups/'.sps_backup_id($id).'.zip');
}
function cms_recovery_digest(string $file): string {
    if (!is_file($file)||realpath($file)!==$file||!is_readable($file)) throw new RuntimeException('Recovery source unavailable.');
    $digest=hash_file('sha256',$file);
    if (!is_string($digest)) throw new RuntimeException('Cannot hash recovery source.');
    return $digest;
}
function cms_recovery_write(string $path,string $raw): void {
    $file=@fopen($path,'xb');
    if (!$file) throw new RuntimeException('Cannot write recovery metadata.');
    try {
        if (!chmod($path,0600)||fwrite($file,$raw)!==strlen($raw)||!fflush($file)||!fsync($file))
            throw new RuntimeException('Cannot persist recovery metadata.');
    } finally {fclose($file);}
}
// Complete a full data tree with deployment-owned layout/HTTP protection,
// never with executable files supplied by an archive.
function cms_recovery_full(string $archive,string $stage): array {
    $manifest=sps_backup_unpack($archive,$stage);
    if (($manifest['version']??null)!==1||sps_backup_selection($manifest['include']??[])!==array_keys(sps_backup_categories())||
        !isset($manifest['files']['data/private/core/site.sqlite3'])) throw new DomainException('A complete initialized database and file archive is required.');
    $data=$stage.'/data';
    foreach(['config/site-files','media','private/core','private/user-files','private/media-trash','backups','temp','cache','logs','users','pages','navigation','history','modules'] as $dir)
        sps_private_mkdir($data.'/'.$dir);
    $source=dirname(__DIR__,2).'/data';
    foreach(['layout.json','.htaccess'] as $file) {
        $raw=file_get_contents($source.'/'.$file);
        if ($raw===false) throw new RuntimeException('Missing deployment data layout.');
        cms_recovery_write($data.'/'.$file,$raw);
    }
    // Operational logs are not restored as live state.
    cms_recovery_write($data.'/logs/notifications.dat','');
    $db=cms_db_connect($data.'/private/core/site.sqlite3');cms_db_require_version($db);
    $plan=cms_db_update_plan($db);$db=null;
    return ['schema'=>$manifest['schema']??$plan['from'],'update_required'=>$plan['changed'],'update_plan'=>$plan['id']];
}
function cms_recovery_publish(string $stage,string $dest,array $receipt): void {
    $lock=sps_storage_lock(dirname($dest).'/.recovery.lock',true);
    try {
        cms_recovery_write($stage.'/recovery.json',json_encode($receipt,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");
        if (file_exists($dest)||is_link($dest)||!rename($stage,$dest)) throw new RuntimeException('Cannot publish staged recovery.');
    } finally {fclose($lock);}
}
function cms_recovery_stage_full(string $id,string $name): array {
    $root=sps_private_mkdir(sps_data_path('temp/restore'));$dest=$root.'/'.cms_recovery_name($name);
    $stage=$root.'/.stage-'.bin2hex(random_bytes(16));$archive=cms_recovery_archive($id);
    $lock=sps_storage_lock(sps_private_area('backups').'/backup.lock',false);
    try {
        if (file_exists($dest)||is_link($dest)) throw new DomainException('Recovery directory exists.');
        $hash=cms_recovery_digest($archive);
        $report=cms_recovery_full($archive,$stage);
        if (!hash_equals($hash,cms_recovery_digest($archive))) throw new DomainException('Archive changed during recovery.');
        $receipt=['status'=>'STAGED_FULL','archive'=>$id,'sha256'=>$hash,'inventory'=>cms_recovery_inventory($stage)]+$report;
        cms_recovery_publish($stage,$dest,$receipt);
        return $receipt+['directory'=>$name];
    } finally {
        if (is_dir($stage)&&!is_link($stage)) sps_backup_remove_tree($stage);
        fclose($lock);
    }
}
// Plan and apply use precisely the same two immutable archive inputs. All
// operations target an unpublished clone. No SQL or identity changes are
// applied to the live database, and no existing file is overwritten.
function cms_recovery_selection(string $baseId,string $selectionId,?string $name=null,?string $expected=null): array {
    if (($name===null)!==($expected===null)) throw new InvalidArgumentException('Specify both plan ID and destination.');
    $root=sps_private_mkdir(sps_data_path('temp/restore'));$dest=$name===null?null:$root.'/'.cms_recovery_name($name);
    $stage=$root.'/.base-'.bin2hex(random_bytes(16));$selected=$root.'/.selection-'.bin2hex(random_bytes(16));
    $base=cms_recovery_archive($baseId);$archive=cms_recovery_archive($selectionId);
    $lock=sps_storage_lock(sps_private_area('backups').'/backup.lock',false);$stream=null;$db=null;
    try {
        if ($dest!==null&&(file_exists($dest)||is_link($dest))) throw new DomainException('Recovery directory exists.');
        $hashes=['base'=>cms_recovery_digest($base),'selection'=>cms_recovery_digest($archive)];
        $full=cms_recovery_full($base,$stage);
        if ($full['update_required']) throw new DomainException('Prepare a full recovery archive with current module and core schemas first.');
        $manifest=sps_backup_unpack($archive,$selected);
        if (($manifest['kind']??null)!=='selection') throw new DomainException('A logical selection archive is required.');
        $db=cms_db_connect($stage.'/data/private/core/site.sqlite3');
        $stream=fopen($selected.'/selection/records.jsonl','rb');
        if (!$stream) throw new RuntimeException('Verified selection stream missing.');
        $prepared=[];$prepareError=null;
        try {$prepared=cms_backup_restore_prepare_modules($db,$manifest);}
        catch(Throwable $e) {$prepareError='prepare-compatible-module-schemas';error_log('CMS: staged module preparation failed: '.get_class($e));}
        $report=cms_backup_restore_preview($db,$stream,$manifest,$stage);
        $report['prepared_modules']=$prepared;
        if ($prepareError!==null) {
            $report['ready_for_merge_review']=false;
            $report['issues'][]=['kind'=>'module-preparation','action'=>$prepareError];
        }
        if ($report['ready_for_merge_review']) {
            try {
                // Add only files absent from the clone, using verified bytes.
                foreach($manifest['files'] as $path=>$digest) if (str_starts_with($path,'data/media/')) {
                    $target=sps_data_path(substr($path,5),$stage);
                    if (is_file($target)) continue;
                    sps_private_mkdir(dirname($target));
                    if (!copy($selected.'/'.$path,$target)||!chmod($target,0600)||
                        hash_file('sha256',$target)!==$digest) throw new RuntimeException('Cannot copy staged attachment.');
                }
                $report['inserted']=cms_transaction($db,static function(PDO $db) use($stream,$manifest,$stage) {
                    $count=cms_backup_restore_insert($db,$stream,$manifest);
                    $after=cms_backup_restore_preview($db,$stream,$manifest,$stage);
                    if (!$after['ready_for_merge_review']||$after['absent']!==0) throw new DomainException('Selection verification after insert failed.');
                    return $count;
                });
            } catch(Throwable $e) {
                $report['ready_for_merge_review']=false;
                $report['issues'][]=['kind'=>'constraint-or-write','action'=>'resolve-on-source-and-replan'];
                error_log('CMS: staged selection validation failed: '.get_class($e));
            }
        }
        $db=null;
        if ($hashes!==['base'=>cms_recovery_digest($base),'selection'=>cms_recovery_digest($archive)]) throw new DomainException('Recovery archives changed.');
        $result=['base'=>$baseId,'selection'=>$selectionId,'sha256'=>$hashes,'schema'=>$full['schema'],'report'=>$report,
            'policy'=>'same-site-trusted-insert-only'];
        $result['id']=hash('sha256',json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION));
        if ($dest===null) return $result;
        if (!$report['ready_for_merge_review']||!hash_equals($result['id'],$expected)) throw new DomainException('Resolve conflicts or inspect a new recovery plan.');
        $receipt=['status'=>'STAGED_SELECTION','inventory'=>cms_recovery_inventory($stage)]+$result;
        cms_recovery_publish($stage,$dest,$receipt);
        return $receipt+['directory'=>$name];
    } finally {
        unset($db);
        if (is_resource($stream)) fclose($stream);
        foreach([$selected,$stage] as $path) if (is_dir($path)&&!is_link($path)) sps_backup_remove_tree($path);
        fclose($lock);
    }
}

// A sealed data tree is checked again before an operator transfers it to
// a separate site. No executable files are accepted from the archive.
function cms_recovery_inventory(string $stage): array {
    $root=$stage.'/data';
    if (!is_dir($root)||realpath($root)!==$root) throw new RuntimeException('Recovery data directory unavailable.');
    $members=[];$bytes=0;$files=0;
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
    foreach($it as $e) {
        $path=$e->getPathname();$name=substr($path,strlen($root)+1);
        if ($e->isLink()||realpath($path)!==$path||(!$e->isDir()&&!$e->isFile()))
            throw new RuntimeException('Unexpected recovery tree member.');
        if ($e->isDir()) {$members[$name]=['directory'];continue;}
        if (preg_match('/\.sqlite3-(?:wal|shm|journal)$/D',$name))
            throw new RuntimeException('Recovery database still has sidecar state.');
        $size=$e->getSize();$members[$name]=[$size,cms_recovery_digest($path)];$bytes+=$size;++$files;
    }
    ksort($members,SORT_STRING);
    return ['files'=>$files,'directories'=>count($members)-$files,'bytes'=>$bytes,
        'sha256'=>hash('sha256',json_encode($members,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))];
}
function cms_recovery_verify_stage(string $name): array {
    $stage=sps_data_path('temp/restore/'.cms_recovery_name($name));$file=$stage.'/recovery.json';
    if (!is_file($file)||realpath($file)!==$file||(fileperms($file)&0077)!==0)
        throw new RuntimeException('Recovery receipt unavailable.');
    $receipt=json_decode(file_get_contents($file),true,64,JSON_THROW_ON_ERROR);
    if (!in_array($receipt['status']??null,['STAGED_FULL','STAGED_SELECTION'],true)||
        ($receipt['inventory']??null)!==cms_recovery_inventory($stage)) throw new RuntimeException('Recovery tree differs from its receipt.');
    $db=cms_db_connect($stage.'/data/private/core/site.sqlite3');$db->exec('PRAGMA query_only=ON');
    $plan=cms_db_update_plan($db);$db=null;
    return ['status'=>'VERIFIED_STAGED_DATA','directory'=>$name,'schema'=>$plan['from'],'update_required'=>$plan['changed'],'inventory'=>$receipt['inventory']];
}
