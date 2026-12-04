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
function cms_module_zip_check_schema(PDO $db,array $review,string $stage): void {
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
    $installed=cms_module_installed($db,$m['id']);
    // Released databases use the maintenance updater for a schema transition.
    if ($installed&&(int)$installed['version']!==$m['schema_version']) throw new DomainException(cms_t('module_zip_maintenance'));
    if ($m['storage']!=='sql') return;
    $receipts=cms_query($db,'SELECT version,sha256 FROM core_module_migrations WHERE module_id=?',[$m['id']])->fetchAll(PDO::FETCH_KEY_PAIR);
    $base=cms_module_schema_base($m);
    $raw=file_get_contents($stage.'/schema.sql');
    if (!is_string($raw)||!cms_module_ddl($raw,cms_module_prefix($m['id']))) throw new DomainException(cms_t('module_zip_storage'));
    $hash=hash('sha256',$raw);
    if ($installed&&!hash_equals($receipts[$base]??'',$hash)) throw new DomainException(cms_t('module_zip_storage'));
    if ($m['schema_version']>$base) {
        $current=file_get_contents($stage.'/schema-current.sql');
        if (!is_string($current)||!cms_module_ddl($current,cms_module_prefix($m['id']))) throw new DomainException(cms_t('module_zip_storage'));
        foreach($m['schema_steps'] as $v=>$digest)
            if ($installed&&!hash_equals($receipts[$v]??'',$digest)) throw new DomainException(cms_t('module_zip_storage'));
        // A code-only ZIP must preserve the already reviewed current DDL.
        if ($installed&&(!is_file(cms_package_directory($m['id']).'/schema-current.sql')||
            !hash_equals(hash_file('sha256',cms_package_directory($m['id']).'/schema-current.sql'),hash('sha256',$current))))
            throw new DomainException(cms_t('module_zip_storage'));
    }
}
function cms_module_zip_cleanup(string $dir): void {
    if (!is_dir($dir)) return;
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        if ($entry->isDir()&&!$entry->isLink()) rmdir($entry->getPathname()); else unlink($entry->getPathname());
    }
    rmdir($dir);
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
function cms_module_zip_recover(string $area,string $id): ?array {
    $pending=$area.'/'.$id.'.pending.json';
    if (!is_file($pending)) return null;
    $receipt=json_decode(file_get_contents($pending),true,32,JSON_THROW_ON_ERROR);
    if (($receipt['id']??null)!==$id||!preg_match('/^[a-f0-9]{32}$/D',$receipt['transaction']??'')||!is_array($receipt['roots']??null)) throw new RuntimeException('Invalid package transaction.');
    $job=$area.'/'.$receipt['transaction'];$base=dirname(__DIR__,2);
    foreach($receipt['roots'] as $relative=>$state)
        if (!cms_module_owned_root($id,$relative)||!is_array($state)||!is_bool($state['old']??null)||!is_bool($state['new']??null)) throw new RuntimeException('Invalid package root receipt.');
    if (is_file($job.'/committed')) {
        cms_module_zip_prune_template_parents($receipt['roots']);
        sps_storage_atomic($job.'/receipt.json',json_encode($receipt,JSON_THROW_ON_ERROR));
        unlink($pending);return $receipt;
    }
    foreach(array_reverse($receipt['roots'],true) as $relative=>$state) {
        $target=$base.'/'.$relative;$old=$job.'/old/'.$relative;$new=$job.'/new/'.$relative;
        if (is_dir($old)) {
            if (is_dir($target)) cms_module_zip_move($target,$new);
            cms_module_zip_move($old,$target);
        } elseif (!$state['old']&&$state['new']&&is_dir($target)&&!is_dir($new)) cms_module_zip_move($target,$new);
    }
    cms_module_zip_prune_template_parents($receipt['roots']);
    unlink($pending);cms_module_zip_cleanup($job);return null;
}
function cms_module_zip_switch(string $area,array $receipt): array {
    $id=$receipt['id'];$job=$area.'/'.$receipt['transaction'];$pending=$area.'/'.$id.'.pending.json';$base=dirname(__DIR__,2);
    sps_storage_atomic($pending,json_encode($receipt,JSON_THROW_ON_ERROR));
    // On removal withdraw executable code before its presentation. On install
    // publish it only after every template root has been staged and switched.
    $plan=$receipt['roots'];
    if (empty($plan['modules/'.$id]['new'])) $plan=array_reverse($plan,true);
    foreach($plan as $relative=>$state) {
        $target=$base.'/'.$relative;
        if ($state['old']) cms_module_zip_move($target,$job.'/old/'.$relative);
        if ($state['new']) cms_module_zip_move($job.'/new/'.$relative,$target);
    }
    sps_storage_atomic($job.'/committed','1');
    return cms_module_zip_recover($area,$id)??throw new RuntimeException('Incomplete package transaction.');
}
// Caller holds the common module-state lock and has checked dependencies.
function cms_module_zip_remove(string $id,string $area): bool {
    cms_module_zip_recover($area,$id);
    $p=cms_module_package($id);$receipt=['id'=>$id,'version'=>null,'previous'=>$p['version']??null,'time'=>time(),'transaction'=>bin2hex(random_bytes(16)),
        'roots'=>cms_module_zip_root_plan($id,cms_module_package_roots($p),[],$area)];
    $job=$area.'/'.$receipt['transaction'];if (!mkdir($job,0700)) return false;
    try {cms_module_zip_switch($area,$receipt);return true;}
    catch(Throwable $e) {if (is_file($area.'/'.$id.'.pending.json')) cms_module_zip_recover($area,$id);else cms_module_zip_cleanup($job);throw $e;}
}
function cms_module_zip_attach(PDO $db,string $path,array $offer): array {
    require_once dirname(__DIR__).'/runtime-check.php';sps_runtime_require_feature('archives');
    $id=$offer['id']??null;
    if (!cms_module_id_valid($id)||cms_core_package($id)) throw new DomainException(cms_t('module_zip_invalid'));
    $guard=sps_storage_lock(sps_data_path('config/module-state.lock'),true);
    try {
        $area=sps_private_area('module-packages');$target=cms_package_directory($id);
        $recovered=cms_module_zip_recover($area,$id);
        $registry=Module::registry();
        $review=cms_module_zip_review($db,$path,$registry);
        if (!cms_module_zip_trusted($review)||$id!==$review['id']||$review['sha256']!==($offer['sha256']??null)) throw new DomainException(cms_t('module_zip_untrusted'));
        if ($recovered&&$recovered['sha256']===$review['sha256']) return $recovered;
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
            'schema'=>$review['schema'],'time'=>time(),'transaction'=>bin2hex(random_bytes(16)),'roots'=>$roots];
        $job=$area.'/'.$receipt['transaction'];$pending=$area.'/'.$id.'.pending.json';
        if (!mkdir($job,0700)) throw new RuntimeException('Cannot stage module.');
        try {
            if (!mkdir($job.'/new',0700)) throw new RuntimeException('Cannot stage package.');
            cms_module_zip_unpack($path,$review['files'],$job.'/new');
            cms_module_zip_check_schema($db,$review,$job.'/new/modules/'.$id);
            if (!hash_equals($review['sha256'],hash_file('sha256',$path))) throw new DomainException('Package changed during staging.');
            return cms_module_zip_switch($area,$receipt);
        } catch(Throwable $failure) {
            if (is_file($pending)) cms_module_zip_recover($area,$id);
            else cms_module_zip_cleanup($job);
            throw $failure;
        }
    } finally {fclose($guard);}
}
