<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/db-maintenance.php';

// A removed stateless module has only an empty receipt; no data is lost.
function cms_db_stateless_module_plan(PDO $db,string $id,array $row,?array $p,array $actual): ?array {
    if ($p!==null||$row['storage']!=='none') return null;
    if (file_exists(cms_package_directory($id))||is_link(cms_package_directory($id)))
        throw new DomainException('Invalid deployed stateless package: '.$id);
    if ((int)$row['version']!==1) throw new DomainException('Incompatible stateless package: '.$id);
    $owned=cms_module_owned_objects($db,$id);
    if ($owned) throw new DomainException('Stateless package has owned schema objects: '.$id);
    cms_module_check_receipts($db,['id'=>$id,'schema_version'=>1,'storage'=>'none'],$row,$actual,null,$owned);
    return ['from'=>1,'target'=>1,'storage'=>'none','steps'=>[],'objects'=>[],'detached'=>true];
}
// Plan every installed module in dependency order. Missing stateful packages
// and dependencies remain blockers; verified empty detached receipts do not.
function cms_db_update_plan(PDO $db): array {
    return cms_db_update_plan_for_packages($db,cms_module_installation_packages());
}
// The snapshot is built by the core scanner, never from a submitted manifest.
function cms_db_update_plan_for_packages(PDO $db,array $packages): array {
    $blockPlan=cms_core_distribution_block_preflight($packages);
    $blockPlan['site_selected']=cms_core_site_blocks_preflight($db,$packages);
    $pending=glob(sps_data_path('private/module-packages').'/*.pending.json')?:[];
    if ($pending) throw new DomainException('Recover pending module packages before database maintenance.');
    $from=(int)$db->query('PRAGMA user_version')->fetchColumn();
    cms_core_verify_schema($db,$from);
    cms_db_integrity($db,true);
    $core=cms_core_migration_hashes($from);
    $installed=array_column($db->query('SELECT * FROM core_module_schema ORDER BY module_id')->fetchAll(),null,'module_id');
    $ordered=[];$special=[];
    $objects=$installed?cms_module_schema_objects($db):[];
    foreach($installed as $id=>$row) {
        $step=cms_db_stateless_module_plan($db,$id,$row,$packages[$id]??null,$objects);
        if ($step!==null) $special[$id]=$step;
        if ($step!==null&&!isset($packages[$id])) {$ordered[$id]=true;continue;}
        foreach(cms_module_dependency_order($id,$packages) as $dep) {
            if (!isset($installed[$dep])) throw new DomainException('Installed module dependency has no registered schema: '.$dep);
            $ordered[$dep]=true;
        }
    }
    $modules=[];$changed=$core!==[];
    foreach(array_keys($ordered) as $id) {
        if (isset($special[$id])) {
            $modules[$id]=$special[$id];
            continue;
        }
        $p=$packages[$id];$row=$installed[$id];
        cms_module_check_receipts($db,$p,$row,$objects);
        $current=(int)$row['version'];$target=$p['schema_version'];$steps=[];
        foreach(cms_module_pending_steps($p,$current) as $version=>$step) $steps[$version]=$step['sha256'];
        $modules[$id]=['from'=>$current,'target'=>$target,'storage'=>$p['storage'],'steps'=>$steps,
            'objects'=>cms_module_owned_objects($db,$id)];
        if ($steps) $changed=true;
    }
    $plan=['from'=>$from,'target'=>CMS_DB_SCHEMA,'core'=>$core,'modules'=>$modules,'core_blocks'=>$blockPlan,'changed'=>$changed];
    $plan['id']=hash('sha256',json_encode($plan,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    return $plan;
}
// The browser installer can use this read-only operation before an update;
// it cannot use it to authorize a write or bypass the offline apply gate.
function cms_db_update_preflight(): array {
    $db=cms_db_open_readonly();cms_db_require_version($db);
    return cms_rollback_snapshot($db,static fn(PDO $db)=>cms_db_update_plan($db));
}
function cms_db_checkpoint_id($id): string {
    if (!is_string($id)||!preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{16}$/D',$id)) throw new InvalidArgumentException('Invalid checkpoint ID.');
    return $id;
}
function cms_db_checkpoint_directory(string $id): string {
    return sps_private_area('db-updates').'/'.cms_db_checkpoint_id($id);
}
// A checkpoint is a sealed single database file. Reading an unmanifested
// WAL/journal would invalidate the byte identity even on a read-only handle.
function cms_db_checkpoint_no_sidecars(string $file): void {
    foreach(['-wal','-shm','-journal'] as $suffix) {
        $side=$file.$suffix;clearstatcache(true,$side);
        if(file_exists($side)||is_link($side)) throw new RuntimeException('Unexpected checkpoint sidecar.');
    }
}
function cms_db_checkpoint_bytes(string $file,array $meta,$sink=null): void {
    require_once dirname(__DIR__).'/storage/file-stream.php';
    cms_db_checkpoint_no_sidecars($file);$stat=cms_file_regular_stat($file);
    if($stat===null||($stat['mode']&0077)!==0||!is_int($meta['bytes']??null)||$meta['bytes']<=0||
        $stat['size']!==$meta['bytes']||!is_string($meta['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$meta['sha256'])||
        !is_int($meta['schema']??null)) throw new RuntimeException('Checkpoint bytes or permissions do not match.');
    $actual=cms_file_measure_regular($file,$meta['bytes'],$sink);
    if($actual['bytes']!==$meta['bytes']||!hash_equals($meta['sha256'],$actual['sha256']))
        throw new RuntimeException('Checkpoint digest mismatch.');
    cms_db_checkpoint_no_sidecars($file);
}
function cms_db_checkpoint_check_file(string $file,array $meta,?Closure $inside=null): void {
    require_once dirname(__DIR__).'/storage/file-stream.php';
    $before=cms_file_regular_stat($file);cms_db_checkpoint_bytes($file,$meta);
    $db=cms_db_connect($file,true);
    try {
        cms_db_require_version($db);
        cms_rollback_snapshot($db,static function(PDO $db) use($meta,$inside): void {
            cms_core_verify_schema($db,$meta['schema']);cms_db_integrity($db,true);
            if($inside!==null) $inside($db);
        });
    } finally {unset($db);}
    cms_db_checkpoint_no_sidecars($file);$after=cms_file_regular_stat($file);
    if($before===null||$after===null||($after['mode']&0077)!==0||cms_file_stat_identity($before)!==cms_file_stat_identity($after))
        throw new RuntimeException('Checkpoint changed during verification.');
}
function cms_db_checkpoint_verify(string $id): array {
    $dir=cms_db_checkpoint_directory($id);$path=$dir.'/checkpoint.json';
    if (!is_dir($dir)||realpath($dir)!==$dir||(fileperms($dir)&0077)!==0||
        !is_file($path)||realpath($path)!==$path||(fileperms($path)&0077)!==0)
        throw new RuntimeException('Incomplete or unprotected checkpoint.');
    $m=json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);
    if (!is_array($m)||($m['format']??null)!==1||($m['id']??null)!==$id||
        !is_array($m['plan']??null)||!is_array($m['database']??null)) throw new RuntimeException('Invalid checkpoint manifest.');
    $plan=$m['plan'];$digest=$plan['id']??null;unset($plan['id']);
    if (!is_string($digest)||!hash_equals($digest,hash('sha256',json_encode($plan,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)))||
        ($plan['from']??null)!==($m['database']['schema']??null)) throw new RuntimeException('Checkpoint plan mismatch.');
    cms_db_checkpoint_check_file($dir.'/site.sqlite3',$m['database'],static function(PDO $db) use($plan): void {
        $modules=array_column($db->query('SELECT * FROM core_module_schema ORDER BY module_id')->fetchAll(),null,'module_id');
        if (!is_array($plan['modules']??null)||array_diff_key($modules,$plan['modules'])||array_diff_key($plan['modules'],$modules))
            throw new RuntimeException('Checkpoint module inventory mismatch.');
        foreach($modules as $id=>$row) {
            $p=$plan['modules'][$id];
            if (($p['from']??null)!==(int)$row['version']||($p['storage']??null)!==$row['storage']||
                ($p['objects']??null)!==cms_module_owned_objects($db,$id))
                throw new RuntimeException('Checkpoint module receipt mismatch.');
        }
    });
    return $m;
}
function cms_db_checkpoint_create(PDO $db,array $plan): array {
    $id=gmdate('Ymd-His').'-'.bin2hex(random_bytes(8));$dir=cms_db_checkpoint_directory($id);
    if (!mkdir($dir,0700)) throw new RuntimeException('Cannot create independent recovery point.');
    $mask=umask(0077);
    try {
        $meta=cms_db_snapshot_file($db,$dir.'/site.sqlite3');
        $manifest=['format'=>1,'id'=>$id,'created'=>gmdate(DATE_ATOM),'plan'=>$plan,'database'=>$meta];
        $raw=json_encode($manifest,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
        $file=fopen($dir.'/checkpoint.json','xb');
        if (!$file) throw new RuntimeException('Cannot create checkpoint receipt.');
        try {
            if (fwrite($file,$raw)!==strlen($raw)||!fflush($file)||!fsync($file)) throw new RuntimeException('Cannot persist checkpoint receipt.');
        } finally {fclose($file);}
        return cms_db_checkpoint_verify($id);
    } catch(Throwable $e) {
        foreach(['checkpoint.json','site.sqlite3'] as $name) if (is_file($dir.'/'.$name)&&!is_link($dir.'/'.$name)) unlink($dir.'/'.$name);
        rmdir($dir);throw $e;
    } finally {umask($mask);}
}
function cms_db_apply_update(PDO $db,string $expected): array {
    if ((PHP_SAPI!=='cli'&&!sps_folder_offline())||$db->inTransaction()) throw new DomainException('Offline CLI maintenance required.');
    $lock=sps_storage_lock(sps_private_area('core').'/schema.lock',true,false,true);
    $checkpoint=null;
    try {
        $dataVersion=(int)$db->query('PRAGMA data_version')->fetchColumn();
        cms_db_integrity($db,true);
        $packages=cms_module_installation_packages();
        $plan=cms_db_update_plan_for_packages($db,$packages);
        if (!hash_equals($plan['id'],$expected)) throw new DomainException('Update plan changed. Inspect a new plan.');
        if (!$plan['changed']) return ['status'=>'CURRENT','schema'=>CMS_DB_SCHEMA,'checkpoint'=>null];
        $checkpoint=cms_db_checkpoint_create($db,$plan);
        // VACUUM INTO cannot run inside a write transaction. Refuse an
        // intervening commit; reserve the SQLite writer before rechecking.
        $rebuild=false;
        foreach($plan['modules'] as $id=>$step) {
            if (!$step['steps']) continue;
            foreach(cms_module_pending_steps($packages[$id],$step['from']) as $migration)
                if (in_array('expand-locale',array_column($migration['operations'],'op'),true)) $rebuild=true;
        }
        $transaction=$rebuild?'cms_schema_rebuild_transaction':'cms_transaction';
        $transaction($db,static function(PDO $db) use($plan,$checkpoint,$dataVersion) {
            $db->exec('UPDATE core_module_schema SET updated_at=updated_at WHERE 0');
            $packages=cms_module_installation_packages();
            if ((int)$db->query('PRAGMA data_version')->fetchColumn()!==$dataVersion||
                !hash_equals($plan['id'],cms_db_update_plan_for_packages($db,$packages)['id']))
                throw new DomainException('Database changed after planning or checkpoint; retry offline.');
            cms_core_migrate_inside($db,$plan['from'],$checkpoint['id']);
            foreach($plan['modules'] as $id=>$step) {
                if ($step['from']<$step['target']) cms_module_prepare_one($db,$packages[$id],true);
            }
            $after=cms_db_update_plan($db);
            if ($after['changed']) throw new RuntimeException('Incomplete schema update.');
            cms_query($db,'INSERT INTO core_database_updates VALUES(?,?,?,?,?)',
                [$checkpoint['id'],$plan['id'],$plan['from'],CMS_DB_SCHEMA,time()]);
            cms_db_integrity($db,true);
        });
        return ['status'=>'UPDATED','schema'=>CMS_DB_SCHEMA,'checkpoint'=>$checkpoint['id']];
    } catch(Throwable $e) {
        if ($checkpoint!==null) throw new RuntimeException('Update stopped; checkpoint retained: '.$checkpoint['id'].'; '.$e->getMessage(),0,$e);
        throw $e;
    } finally {fclose($lock);}
}
// A verified database-only recovery point can be staged without overwriting
// the live site or claiming that media and other files have been restored.
function cms_db_checkpoint_stage(string $id,string $name): string {
    if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$/D',$name)) throw new InvalidArgumentException('Invalid recovery directory.');
    $manifest=cms_db_checkpoint_verify($id);
    $root=sps_private_mkdir(sps_data_path('temp/restore'));$dest=$root.'/'.$name;
    if (file_exists($dest)||is_link($dest)||!mkdir($dest,0700)) throw new RuntimeException('Select a new recovery directory.');
    $path=$dest.'/site.sqlite3';$mask=umask(0077);
    try {
        $out=fopen($path,'xb');if(!$out) throw new RuntimeException('Cannot stage recovery database.');
        try {
            if(!chmod($path,0600)) throw new RuntimeException('Cannot protect recovery database.');
            cms_db_checkpoint_bytes(cms_db_checkpoint_directory($id).'/site.sqlite3',$manifest['database'],$out);
            if(!fflush($out)||!fsync($out)) throw new RuntimeException('Cannot persist recovery database.');
        } finally {fclose($out);}
        cms_db_checkpoint_check_file($path,$manifest['database']);
        return $path;
    } catch(Throwable $e) {if (is_file($path)&&!is_link($path)) unlink($path);rmdir($dest);throw $e;}
    finally {umask($mask);}
}

function cms_db_checkpoint_list(): array {
    $out=[];$root=sps_private_area('db-updates');
    foreach(new FilesystemIterator($root,FilesystemIterator::SKIP_DOTS) as $entry) {
        $id=$entry->getFilename();
        if (!$entry->isDir()||$entry->isLink()||!preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{16}$/D',$id)) continue;
        $path=$entry->getPathname().'/checkpoint.json';$data=$entry->getPathname().'/site.sqlite3';
        $out[$id]=['id'=>$id,'bytes'=>is_file($data)&&!is_link($data)?filesize($data):0,
            'complete'=>is_file($path)&&!is_link($path)&&is_file($data)&&!is_link($data)];
    }
    krsort($out,SORT_STRING);return array_values($out);
}
