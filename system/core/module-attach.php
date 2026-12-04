<?php
require_once __DIR__.'/module-zip.php';
require_once dirname(__DIR__).'/private-storage.php';

// Pins are supplied by the deployment owner independently of the uploaded file.
function cms_module_zip_trusted(array $review): bool {
    $pins=json_decode(getenv('SKYBRIDGE_MODULE_PINS')?:'{}',true);
    $pin=is_array($pins)?($pins[$review['id']]??null):null;
    return is_string($pin)&&hash_equals($pin,$review['sha256']);
}
function cms_module_target_stamp(string $id,array $roots=[]): ?string {
    $base=dirname(__DIR__,2);$code=cms_package_directory($id);
    if (!file_exists($code)&&!is_link($code)) return null;
    $known=cms_module_discovery()['packages'][$id]??throw new DomainException('Invalid deployed package.');
    $manifest=$code.'/module.json';
    if (!is_file($manifest)||realpath($manifest)!==$manifest||
        cms_module_manifest_validate(json_decode(file_get_contents($manifest),true,32,JSON_THROW_ON_ERROR),$id)!==$known)
        throw new DomainException('Deployed manifest changed; review again in a new request.');
    $roots=array_values(array_unique([...cms_module_package_roots($known),...$roots]));sort($roots,SORT_STRING);
    $files=[];
    foreach($roots as $relative) {
        if (!cms_module_owned_root($id,$relative)) throw new DomainException('Invalid package root.');
        $root=$base.'/'.$relative;
        if (!file_exists($root)&&!is_link($root)) {$files[$relative]=null;continue;}
        if (realpath($root)!==$root||!is_dir($root)) throw new DomainException(cms_t('module_zip_invalid'));
        $files[$relative]=[];
        foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST) as $entry) {
            if ($entry->isLink()||(!$entry->isDir()&&!$entry->isFile())) throw new DomainException(cms_t('module_zip_invalid'));
            if ($entry->isFile()) $files[$relative][substr($entry->getPathname(),strlen($root)+1)]=hash_file('sha256',$entry->getPathname());
        }
        ksort($files[$relative],SORT_STRING);
    }
    return hash('sha256',json_encode($files,JSON_THROW_ON_ERROR));
}
function cms_module_zip_offer(array $review): array {
    return ['id'=>$review['id'],'sha256'=>$review['sha256'],'installed'=>$review['installed'],'target'=>cms_module_target_stamp($review['id'],$review['roots'])];
}
function cms_module_zip_unpack(string $path,array $files,string $dir): void {
    require_once dirname(__DIR__).'/runtime-check.php';sps_runtime_require_feature('archives');
    $zip=new ZipArchive();
    if ($zip->open($path,ZipArchive::RDONLY|ZipArchive::CHECKCONS)!==true) throw new DomainException(cms_t('module_zip_invalid'));
    try {
        foreach($files as $name=>$size) {
            $dest=$dir.'/'.$name;$parent=dirname($dest);
            if (!is_dir($parent)&&!mkdir($parent,0700,true)) throw new RuntimeException('Cannot create package directory.');
            $input=$zip->getStream($name);
            if (!$input) throw new RuntimeException('Cannot read package entry.');
            try {
                $output=fopen($dest,'xb');
                if (!$output) throw new RuntimeException('Cannot create package entry.');
                try {
                    if (stream_copy_to_stream($input,$output,$size+1)!==$size||!fflush($output)) throw new RuntimeException('Incomplete package entry.');
                } finally {fclose($output);}
            } finally {fclose($input);}
        }
    } finally {$zip->close();}
}
// A single reviewed schema contract is reused by both the independent ZIP
// installer and the ordinary lifecycle. No package PHP is invoked here.
function cms_module_zip_check_schema(PDO $db,array $review,string $stage): array {
    $rawManifest=json_decode(file_get_contents($stage.'/module.json'),true,32,JSON_THROW_ON_ERROR);
    $m=cms_module_manifest_validate($rawManifest,$review['id']);
    $known=cms_module_discovery()['packages'];$prospective=[$m['id']=>$m]+$known;
    cms_module_public_route_require_unique($prospective);
    cms_module_api_check_upgrade($known[$m['id']]??null,$m);
    foreach($prospective as $package) cms_module_api_validate_links($package,$prospective);
    foreach(cms_module_required_members($m) as $member) {
        $file=$stage.'/'.$member;
        if (!is_file($file)||realpath($file)!==$file||!is_readable($file)) throw new DomainException('Missing module provider.');
    }
    $installed=cms_module_installed($db,$m['id']);$from=(int)($installed['version']??0);
    if ($from!==$review['installed']||$m['schema_version']!==$review['schema']) throw new DomainException('Module schema changed.');
    if ($installed) cms_module_check_receipts($db,$m,$installed,stage:$stage);
    $rebuild=false;
    if ($m['storage']==='sql') {
        $prefix=cms_module_prefix($m['id']);
        if (!cms_module_ddl(cms_module_migration_sql($m,cms_module_schema_base($m),$stage),$prefix)||
            !cms_module_ddl(cms_module_current_sql($m,$stage),$prefix)) throw new DomainException('Invalid module installation schema.');
        foreach($review['migrations'] as $v=>$step) {
            $plan=cms_module_migration_plan(cms_module_zip_migration_sql($m,$v,$stage),$prefix,true);
            if (!$plan) throw new DomainException('Empty module migration.');
            if ($from>0&&$v>$from&&in_array('expand-locale',array_column($plan,'op'),true)) $rebuild=true;
        }
    }
    return ['package'=>$m,'from'=>$from,'rebuild'=>$rebuild];
}
function cms_module_zip_verify_current(PDO $db,array $p,string $stage): void {
    if ($p['storage']!=='sql') return;
    $prefix=cms_module_prefix($p['id']);
    $ref=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $ref->exec('PRAGMA foreign_keys=OFF;PRAGMA trusted_schema=OFF');
    foreach(cms_module_ddl(cms_module_current_sql($p,$stage),$prefix) as $ddl) $ref->exec($ddl);
    if (cms_module_baseline_objects($db,$prefix)!==cms_module_baseline_objects($ref,$prefix))
        throw new DomainException('Migrated module does not match the current installation schema.');
}
function cms_module_zip_cleanup(string $dir): void {
    if (!file_exists($dir)&&!is_link($dir)) return;
    if (!is_dir($dir)||realpath($dir)!==$dir) throw new RuntimeException('Invalid package cleanup root.');
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $ok=$entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
        if (!$ok) throw new RuntimeException('Cannot clean staged package.');
    }
    if (!rmdir($dir)) throw new RuntimeException('Cannot remove package staging root.');
}
// All moves are between canonical directories on the same filesystem.
// Existing roots outside the previous manifest's ownership are never adopted.
function cms_module_zip_root_plan(string $id,array $old,array $new,string $area): array {
    $base=dirname(__DIR__,2);$code='modules/'.$id;
    $roots=array_values(array_unique([...$old,...$new]));$roots=array_values(array_diff($roots,[$code]));sort($roots,SORT_STRING);$roots[]=$code;
    $plan=[];
    foreach($roots as $relative) {
        if (!cms_module_owned_root($id,$relative)) throw new DomainException('Invalid module package root.');
        $target=$base.'/'.$relative;$parent=dirname($target);
        // Planning is read-only. A template parent is created only when
        // a staged, nonempty owned root is actually switched into place.
        $check=$parent;
        if (!file_exists($parent)&&!is_link($parent)&&str_starts_with($relative,'templates/')) $check=dirname($parent);
        if (realpath($check)!==$check||!is_dir($check)||!is_writable($check)||stat($check)['dev']!==stat($area)['dev']) throw new DomainException(cms_t('module_remove_host'));
        $exists=file_exists($target)||is_link($target);
        if ($exists&&(!in_array($relative,$old,true)||realpath($target)!==$target||!is_dir($target))) throw new DomainException('Package root already belongs to another installation.');
        $plan[$relative]=['old'=>$exists,'new'=>in_array($relative,$new,true)];
    }
    return $plan;
}
function cms_module_zip_move(string $from,string $to): void {
    if (realpath($from)!==$from||!is_dir($from)||file_exists($to)||is_link($to)) throw new RuntimeException('Invalid package move.');
    $parent=dirname($to);
    if (!is_dir($parent)&&!mkdir($parent,0700,true)) throw new RuntimeException('Cannot stage package root.');
    if (realpath($parent)!==$parent||!rename($from,$to)) throw new RuntimeException('Cannot switch package root.');
}
// Remove only empty shared template parents; never remove a theme or
// another module's files. Recheck under the common module-state lock.
function cms_module_zip_prune_template_parents(array $roots): void {
    $base=dirname(__DIR__,2);
    foreach(array_keys($roots) as $relative) if (str_starts_with($relative,'templates/')) {
        $parent=dirname($base.'/'.$relative);
        if (realpath($parent)===$parent&&is_dir($parent)&&scandir($parent)===['.','..']) {
            if (!@rmdir($parent)) throw new RuntimeException('Cannot remove empty template module directory.');
        }
    }
}
function cms_module_zip_recover(string $area,string $id,?PDO $db=null): ?array {
    $pending=$area.'/'.$id.'.pending.json';
    if (!file_exists($pending)&&!is_link($pending)) return null;
    if (!is_file($pending)||realpath($pending)!==$pending) throw new RuntimeException('Invalid package recovery journal.');
    $receipt=json_decode(file_get_contents($pending),true,32,JSON_THROW_ON_ERROR);
    if (($receipt['id']??null)!==$id||!preg_match('/^[a-f0-9]{32}$/D',$receipt['transaction']??'')||!is_array($receipt['roots']??null)) throw new RuntimeException('Invalid package transaction.');
    $job=$area.'/'.$receipt['transaction'];$base=dirname(__DIR__,2);
    if (!is_dir($job)||realpath($job)!==$job||!isset($receipt['roots']['modules/'.$id])) throw new RuntimeException('Invalid package recovery area.');
    foreach($receipt['roots'] as $relative=>$state)
        if (!cms_module_owned_root($id,$relative)||!is_array($state)||!is_bool($state['old']??null)||!is_bool($state['new']??null)) throw new RuntimeException('Invalid package root receipt.');
    $database=$receipt['database']??false;
    if (!is_bool($database)) throw new RuntimeException('Invalid package commit contract.');
    // SQLite is the authoritative commit marker for a DB+filesystem switch.
    // An unreadable database is not proof of rollback: leave the journal intact.
    if ($database) {
        if (!is_int($receipt['from_schema']??null)||$receipt['from_schema']<0||!is_int($receipt['schema']??null)||$receipt['schema']<max(1,$receipt['from_schema']))
            throw new RuntimeException('Invalid package schema receipt.');
        $db??=cms_db();
        if ($db->inTransaction()) throw new LogicException('Recovery requires an idle database.');
        $committed=cms_query($db,"SELECT 1 FROM core_operation_events WHERE kind='module.package.committed' AND subject=? AND revision=? LIMIT 1",
            [$receipt['transaction'],$receipt['schema']])->fetchColumn()!==false;
        $version=(int)(cms_module_installed($db,$id)['version']??0);
        if ($version!==($committed?$receipt['schema']:$receipt['from_schema']))
            throw new RuntimeException('Package journal and database disagree; recovery journal retained.');
    } else {
        $marker=$job.'/committed';
        if (file_exists($marker)||is_link($marker)) {
            if (!is_file($marker)||realpath($marker)!==$marker||file_get_contents($marker)!=='1') throw new RuntimeException('Invalid package commit marker.');
            $committed=true;
        } else $committed=false;
    }
    if ($committed) {
        foreach($receipt['roots'] as $relative=>$state) {
            $target=$base.'/'.$relative;
            if ($state['new']?(!is_dir($target)||realpath($target)!==$target):(file_exists($target)||is_link($target)))
                throw new RuntimeException('Committed module package has an inconsistent root; retain recovery journal.');
        }

        cms_module_zip_prune_template_parents($receipt['roots']);
        sps_storage_atomic($job.'/receipt.json',json_encode($receipt,JSON_THROW_ON_ERROR));
        if (!unlink($pending)) throw new RuntimeException('Cannot finalize package journal.');
        return $receipt;
    }
    foreach(array_reverse($receipt['roots'],true) as $relative=>$state) {
        $target=$base.'/'.$relative;$old=$job.'/old/'.$relative;$new=$job.'/new/'.$relative;
        if (is_dir($old)) {
            if (is_dir($target)) cms_module_zip_move($target,$new);
            cms_module_zip_move($old,$target);
        } elseif (!$state['old']&&$state['new']&&is_dir($target)&&!is_dir($new)) cms_module_zip_move($target,$new);
    }
    foreach($receipt['roots'] as $relative=>$state) {
        $target=$base.'/'.$relative;
        if ($state['old']?(!is_dir($target)||realpath($target)!==$target):(file_exists($target)||is_link($target)))
            throw new RuntimeException('Package rollback left an inconsistent root; retain recovery journal.');
    }
    cms_module_zip_prune_template_parents($receipt['roots']);
    // The failed upgrade checkpoint is kept for diagnosis, never restored
    // over a live database automatically. Its SQL transaction already rolled back.
    if ($database&&is_file($job.'/db-before.sqlite3')) {
        cms_module_zip_cleanup($job.'/new');
        cms_module_zip_cleanup($job.'/old');
        sps_storage_atomic($job.'/rollback.json',json_encode($receipt,JSON_THROW_ON_ERROR));
        if (!unlink($pending)) throw new RuntimeException('Cannot finalize rollback journal.');
    } else {
        if (!unlink($pending)) throw new RuntimeException('Cannot finalize rollback journal.');
        cms_module_zip_cleanup($job);
    }
    return null;
}
function cms_module_zip_switch_roots(string $area,array $receipt): void {
    $id=$receipt['id'];$job=$area.'/'.$receipt['transaction'];$base=dirname(__DIR__,2);
    // On removal withdraw executable code before its presentation. On install
    // publish it only after every template root has been staged and switched.
    $plan=$receipt['roots'];
    if (empty($plan['modules/'.$id]['new'])) $plan=array_reverse($plan,true);
    foreach($plan as $relative=>$state) {
        $target=$base.'/'.$relative;
        if ($state['old']) cms_module_zip_move($target,$job.'/old/'.$relative);
        if ($state['new']) cms_module_zip_move($job.'/new/'.$relative,$target);
    }
}
function cms_module_zip_switch(string $area,array $receipt): array {
    if (!empty($receipt['database'])) throw new LogicException('Use transactional package switch.');
    $id=$receipt['id'];$job=$area.'/'.$receipt['transaction'];
    sps_storage_atomic($area.'/'.$id.'.pending.json',json_encode($receipt,JSON_THROW_ON_ERROR));
    cms_module_zip_switch_roots($area,$receipt);
    sps_storage_atomic($job.'/committed','1');
    return cms_module_zip_recover($area,$id)??throw new RuntimeException('Incomplete package transaction.');
}
// Caller holds the common module-state lock and has checked dependencies.
function cms_module_zip_remove(string $id,string $area): bool {
    if (cms_module_package_pending($id)) throw new DomainException('Recover the interrupted module package first.');
    $p=cms_module_package($id);$receipt=['id'=>$id,'version'=>null,'previous'=>$p['version']??null,'time'=>time(),'transaction'=>bin2hex(random_bytes(16)),
        'roots'=>cms_module_zip_root_plan($id,cms_module_package_roots($p),[],$area)];
    $job=$area.'/'.$receipt['transaction'];if (!mkdir($job,0700)) return false;
    try {cms_module_zip_switch($area,$receipt);return true;}
    catch(Throwable $e) {if (is_file($area.'/'.$id.'.pending.json')) cms_module_zip_recover($area,$id);else cms_module_zip_cleanup($job);throw $e;}
}
function cms_module_zip_attach(PDO $db,string $path,array $offer,bool $offline=false): array {
    require_once dirname(__DIR__).'/runtime-check.php';sps_runtime_require_feature('archives');
    $id=$offer['id']??null;
    if (!cms_module_id_valid($id)||cms_core_package($id)) throw new DomainException(cms_t('module_zip_invalid'));
    if ($db->inTransaction()) throw new LogicException('Idle package database required.');
    require_once dirname(__DIR__).'/content-backup.php';
    require_once __DIR__.'/operation-events.php';
    require_once __DIR__.'/module-store.php';
    $schemaGuard=sps_storage_lock(sps_private_area('core').'/schema.lock',true);$backup=null;$guard=null;
    try {
        $backup=sps_backup_lock(true);
        $guard=sps_storage_lock(sps_data_path('config/module-state.lock'),true);
        $area=sps_private_area('module-packages');$target=cms_package_directory($id);
        if (cms_module_package_pending($id)) throw new DomainException('Recover the interrupted module package first.');
        $registry=Module::registry();
        $review=cms_module_zip_review($db,$path,$registry);
        if (!cms_module_zip_trusted($review)||$id!==$review['id']||$review['sha256']!==($offer['sha256']??null)) throw new DomainException(cms_t('module_zip_untrusted'));
        if ($offer!==cms_module_zip_offer($review)) throw new DomainException(cms_t('mt_stale'));
        if ($offer['target']!==null) {
            if (!$review['current']||version_compare($review['version'],$review['current'],'<=')) throw new DomainException(cms_t('mt_stale'));
            $row=['installed'=>true,'requested'=>Module::requested($id)];
            $states=sps_storage_json_read(sps_data_path('config/module-state.dat'));
            $allowed=cms_module_removal_state($id,$registry,$row,null,$states);
            if ($allowed!=='ready') throw new DomainException(cms_t($allowed));
        } elseif (Module::requested($id)||!empty(sps_storage_json_read(sps_data_path('config/module-state.dat'))[$id]))
            throw new DomainException(cms_t('module_remove_off'));
        $old=$offer['target']===null?[]:cms_module_package_roots(cms_module_package($id));
        $roots=cms_module_zip_root_plan($id,$old,$review['roots'],$area);
        $receipt=['id'=>$id,'version'=>$review['version'],'previous'=>$review['current'],'sha256'=>$review['sha256'],
            'schema'=>$review['schema'],'time'=>time(),'transaction'=>bin2hex(random_bytes(16)),'roots'=>$roots,'database'=>true,'from_schema'=>$review['installed']];
        $job=$area.'/'.$receipt['transaction'];$pending=$area.'/'.$id.'.pending.json';
        if (!mkdir($job,0700)) throw new RuntimeException('Cannot stage module.');
        try {
            if (!mkdir($job.'/new',0700)) throw new RuntimeException('Cannot stage package.');
            cms_module_zip_unpack($path,$review['files'],$job.'/new');
            $stage=$job.'/new/modules/'.$id;
            $checked=cms_module_zip_check_schema($db,$review,$stage);$package=$checked['package'];
            if (!hash_equals($review['sha256'],hash_file('sha256',$path))) throw new DomainException('Package changed during staging.');
            if ($checked['rebuild']&&!(PHP_SAPI==='cli'&&$offline)&&!sps_folder_offline())
                throw new DomainException(cms_t('module_zip_maintenance'));
            $version=(int)$db->query('PRAGMA data_version')->fetchColumn();
            if ($checked['from']>0&&$checked['from']<$package['schema_version'])
                $receipt['checkpoint']=cms_db_snapshot_file($db,$job.'/db-before.sqlite3');
            sps_storage_atomic($pending,json_encode($receipt,JSON_THROW_ON_ERROR));
            $transaction=$checked['rebuild']?'cms_schema_rebuild_transaction':'cms_transaction';
            $transaction($db,static function(PDO $db) use($version,$checked,$package,$receipt,$stage,$area,$id) {
                // Reserve the writer before rechecking the reviewed data. A
                // concurrent commit after the checkpoint must not be hidden.
                $db->exec('UPDATE core_module_schema SET updated_at=updated_at WHERE 0');
                if ((int)$db->query('PRAGMA data_version')->fetchColumn()!==$version||
                    (int)(cms_module_installed($db,$id)['version']??0)!==$checked['from'])
                    throw new DomainException('Database changed during package staging; review again.');
                cms_module_prepare_one($db,$package,true,$stage);
                cms_module_zip_verify_current($db,$package,$stage);
                cms_db_integrity($db,true);
                // New packages are explicitly disabled, including distributed
                // default-active packages. Activation remains a separate action.
                $address=cms_store_address(sps_data_path('config/module-state.dat'));
                if (!$address) throw new LogicException('Invalid module state address.');
                $raw=cms_query($db,"SELECT payload FROM core_records WHERE space='core' AND record_key='module-state.dat'")->fetchColumn();
                $state=json_decode($raw===false?cms_store_defaults()['@core/module-state.dat']:$raw,true,32,JSON_THROW_ON_ERROR);
                if (!is_array($state)) throw new RuntimeException('Invalid module state.');
                foreach($state as $name=>$value) if (!is_string($name)||!is_bool($value)) throw new RuntimeException('Invalid module state.');
                $state[$id]=false;
                cms_store_write_inside($db,$address,json_encode($state,JSON_THROW_ON_ERROR));
                cms_module_zip_cleanup($stage.'/migrations');
                cms_module_zip_switch_roots($area,$receipt);
                cms_core_event_append($db,'module.package.committed',null,$receipt['transaction'],$package['schema_version'],time());
            });
            return cms_module_zip_recover($area,$id,$db)??throw new RuntimeException('Incomplete package transaction.');
        } catch(Throwable $failure) {
            if (is_file($pending)) {
                $done=cms_module_zip_recover($area,$id,$db);
                if ($done!==null) return $done;
            } else cms_module_zip_cleanup($job);
            throw $failure;
        }
    } finally {if (is_resource($guard)) fclose($guard);if (is_resource($backup)) fclose($backup);fclose($schemaGuard);}
}

// An interrupted package may have no live directory at all. Recovery must
// therefore not depend on Module::registry() or execute the package.
function cms_module_zip_pending_ids(): array {
    $ids=[];
    foreach(glob(sps_data_path('private/module-packages').'/*.pending.json')?:[] as $path) {
        $id=substr(basename($path),0,-strlen('.pending.json'));
        if (!cms_module_id_valid($id)||is_link($path)||!is_file($path)) throw new RuntimeException('Invalid package journal.');
        $ids[]=$id;
    }
    sort($ids,SORT_STRING);return $ids;
}
function cms_module_zip_recover_locked(PDO $db,string $id): ?array {
    if (!cms_module_id_valid($id)||cms_core_package($id)||$db->inTransaction()) throw new InvalidArgumentException('Invalid module recovery.');
    require_once dirname(__DIR__).'/content-backup.php';
    $schema=sps_storage_lock(sps_private_area('core').'/schema.lock',true);$backup=null;$guard=null;
    try {
        $backup=sps_backup_lock(true);
        $guard=sps_storage_lock(sps_data_path('config/module-state.lock'),true);
        return cms_module_zip_recover(sps_private_area('module-packages'),$id,$db);
    } finally {if (is_resource($guard)) fclose($guard);if (is_resource($backup)) fclose($backup);fclose($schema);}
}
