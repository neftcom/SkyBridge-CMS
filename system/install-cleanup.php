<?php
// The admin endpoint accepts only an opaque package identity. All paths originate on the server.
const SPS_INSTALL_MEMBERS=['.htaccess','folder.php','index.php','release.json','release.zip'];
function sps_install_identity(string $dir): array {
    clearstatcache(true,$dir);
    $st=lstat($dir);
    if (!$st||($st['mode']&0170000)!==0040000||realpath($dir)!==$dir) throw new RuntimeException('up_cleanup_failed');
    return [$st['dev'],$st['ino']];
}
function sps_install_names(string $dir): array {
    $names=scandir($dir);
    if ($names===false) throw new RuntimeException('up_cleanup_failed');
    return array_values(array_diff($names,['.','..']));
}
function sps_install_check_receipt(string $dir,array $receipt): array {
    $files=$receipt['files']??null;
    if (($receipt['identity']??null)!==sps_install_identity($dir)||!is_array($files)
        ||array_diff(SPS_INSTALL_MEMBERS,array_keys($files))
        ||array_diff(array_keys($files),[...SPS_INSTALL_MEMBERS,'template.php','.unpack.lock']))
        throw new RuntimeException('up_cleanup_failed');
    $names=sps_install_names($dir);
    foreach ($names as $n) {
        $p=$dir.'/'.$n;
        if (!isset($files[$n])||realpath($p)!==$p||!is_file($p)||!hash_equals($files[$n],(string)hash_file('sha256',$p)))
            throw new RuntimeException('up_cleanup_failed');
    }
    return $names;
}
function sps_install_managed_receipt(string $site): ?array {
    $spool=dirname($site).'/.cms-cleanup-'.basename($site);
    $dir=$spool.'/pending';
    if (!is_dir($dir)) return null;
    $receipt=$spool.'/receipt.json';
    if (realpath($receipt)!==$receipt||realpath($spool)!==$spool||!is_file($receipt)
        ||fileowner($spool)!==0||fileowner($receipt)!==0||(fileperms($spool)&0022)!==0||(fileperms($receipt)&0022)!==0)
        throw new RuntimeException('up_cleanup_failed');
    $meta=json_decode(file_get_contents($receipt),true,8,JSON_THROW_ON_ERROR);
    if (($meta['identity']??null)!==sps_install_identity($dir)) throw new RuntimeException('up_cleanup_failed');
    return sps_install_names($dir)?$meta:null;
}
function sps_install_cleanup_token(string $kind,array $identity,string $package): string {
    return hash('sha256',json_encode([$kind,$identity,$package],JSON_THROW_ON_ERROR));
}
function sps_install_cleanup_target(string $site): ?array {
    $managed=sps_install_managed_receipt($site);
    if ($managed) {
        $kind='managed';$id=$managed['identity'];$package=$managed['files']['release.json'];
    } else {
        $state=sps_maintenance_dir($site);
        if (!$state) return null;
        $pending=$state.'/install-cleanup';
        if (is_dir($pending)) {
            $receipt=sps_maintenance_read($state,'install-cleanup');
            $id=sps_install_identity($pending);$package=$receipt['files']['release.json']??null;
            if (($receipt['identity']??null)!==$id||!is_string($package)) throw new RuntimeException('up_cleanup_failed');
            $kind='local';
        } else {
            if (!sps_release_folder_completed($site)) return null;
            $kind=is_writable($site)&&is_writable($site.'/install')?'local':'host';
            $id=sps_install_identity($site.'/install');$package=hash_file('sha256',$site.'/install/release.json');
        }
    }
    return ['kind'=>$kind,'token'=>sps_install_cleanup_token($kind,$id,$package)];
}
// An optional separately uploaded update/ must be the exact temporary
// inventory of the accepted release. Normal folder packages extract SQL
// privately and do not create this directory in the live site.
function sps_install_update_files(string $root,array $expected,bool $complete): array {
    if (realpath($root)!==$root||!is_dir($root)) throw new RuntimeException('up_cleanup_failed');
    $found=[];$dirs=[];$allowed=[];
    foreach($expected as $name=>$sha) {
        if (!is_string($name)||!preg_match('~^update/(?:\.htaccess|manifest\.json|(?:core|modules/[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*)/[0-9]{6}\.sql)$~D',$name)||
            !is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha)) throw new RuntimeException('up_cleanup_failed');
        for($parent=dirname($name);$parent!=='update';$parent=dirname($parent)) $allowed[$parent]=true;
    }
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $path=$entry->getPathname();$name='update/'.substr($path,strlen($root)+1);
        if ($entry->isLink()||realpath($path)!==$path) throw new RuntimeException('up_cleanup_failed');
        if ($entry->isDir()) {
            if (!isset($allowed[$name])) throw new RuntimeException('up_cleanup_failed');
            $dirs[]=$path;continue;
        }
        if (!$entry->isFile()||!isset($expected[$name])||!hash_equals($expected[$name],hash_file('sha256',$path)))
            throw new RuntimeException('up_cleanup_failed');
        $found[$name]=$path;
    }
    if ($complete&&(!$expected||array_diff_key($expected,$found))) throw new RuntimeException('up_cleanup_failed');
    return ['files'=>array_values($found),'dirs'=>$dirs];
}
function sps_install_detach(string $site,string $state): void {
    $dir=$site.'/install';$dest=$state.'/install-cleanup';
    if (is_link($dest)||file_exists($dest)||!sps_release_folder_completed($site)) throw new RuntimeException('up_cleanup_failed');
    $names=sps_install_names($dir);
    if (array_diff(SPS_INSTALL_MEMBERS,$names)||array_diff($names,[...SPS_INSTALL_MEMBERS,'template.php','.unpack.lock']))
        throw new RuntimeException('up_cleanup_failed');
    $files=[];
    foreach ($names as $n) {
        $p=$dir.'/'.$n;
        if (realpath($p)!==$p||!is_file($p)||($n==='.unpack.lock'&&filesize($p)!==0))
            throw new RuntimeException('up_cleanup_failed');
        $files[$n]=hash_file('sha256',$p);
    }
    $meta=json_decode(file_get_contents($dir.'/release.json'),true,512,JSON_THROW_ON_ERROR);
    $job=sps_maintenance_read($state,'folder-job');
    foreach ($job['launchers']??[] as $name=>$digest) if (($files[$name]??null)!==$digest)
        throw new RuntimeException('up_cleanup_failed');
    if ($files['release.json']!==$job['package']||$files['release.zip']!==($meta['zip']??null))
        throw new RuntimeException('up_cleanup_failed');
    $receipt=['identity'=>sps_install_identity($dir),'files'=>$files];
    $update=$site.'/update';$private=$state.'/update-cleanup';
    $expected=array_filter($meta['files']??[],static fn($name)=>str_starts_with($name,'update/'),ARRAY_FILTER_USE_KEY);
    if (file_exists($update)||is_link($update)) {
        if (file_exists($private)||is_link($private)) throw new RuntimeException('up_cleanup_failed');
        sps_install_update_files($update,$expected,true);
        $receipt['update']=['identity'=>sps_install_identity($update),'files'=>$expected];
    } elseif (file_exists($private)||is_link($private)) {
        $saved=sps_maintenance_read($state,'install-cleanup');
        if (($saved['identity']??null)!==$receipt['identity']||($saved['files']??null)!==$files||
            ($saved['update']['identity']??null)!==sps_install_identity($private)||($saved['update']['files']??null)!==$expected)
            throw new RuntimeException('up_cleanup_failed');
        sps_install_update_files($private,$expected,true);
        $receipt['update']=$saved['update'];
    }
    sps_storage_atomic($state.'/install-cleanup.json',json_encode($receipt,JSON_THROW_ON_ERROR));
    // Both detached directories are covered by one durable cleanup receipt.
    if (isset($receipt['update'])&&is_dir($update)&&!rename($update,$private)) throw new RuntimeException('up_cleanup_failed');
    if (!rename($dir,$dest)) throw new RuntimeException('up_cleanup_failed');
    foreach ($names as $n) if (str_ends_with($n,'.php')&&function_exists('opcache_invalidate')) @opcache_invalidate($dir.'/'.$n,true);
}
// The fixed private directory survives interruption. Repeat requests can only purge its remaining verified files.
function sps_install_cleanup(string $site,string $token): void {
    $lock=sps_storage_lock(sps_private_area('updates').'/cleanup.lock',true,false,true);
    try {
        $target=sps_install_cleanup_target($site);
        if (!$target||!hash_equals($target['token'],$token)||$target['kind']==='host') throw new RuntimeException('up_cleanup_failed');
        $control=null;
        try {
            if ($target['kind']==='managed') {
                $dir=dirname($site).'/.cms-cleanup-'.basename($site).'/pending';
                $receipt=sps_install_managed_receipt($site);
            } else {
                $state=sps_maintenance_dir($site);
                $control=sps_storage_lock($state.'/control.lock',true,false,true);
                if (sps_install_cleanup_target($site)!==$target) throw new RuntimeException('up_cleanup_failed');
                $dir=$state.'/install-cleanup';
                if (!is_dir($dir)) sps_install_detach($site,$state);
                $receipt=sps_maintenance_read($state,'install-cleanup');
            }
            if (!$receipt||!hash_equals($target['token'],sps_install_cleanup_token($target['kind'],$receipt['identity'],$receipt['files']['release.json'])))
                throw new RuntimeException('up_cleanup_failed');
            $names=sps_install_check_receipt($dir,$receipt);
            if ($target['kind']==='local'&&isset($receipt['update'])) {
                $private=$state.'/update-cleanup';$spec=$receipt['update'];
                if (file_exists($site.'/update')||is_link($site.'/update')) throw new RuntimeException('up_cleanup_failed');
                if (file_exists($private)||is_link($private)) {
                    if (($spec['identity']??null)!==sps_install_identity($private)) throw new RuntimeException('up_cleanup_failed');
                    $items=sps_install_update_files($private,$spec['files'],false);
                    foreach($items['files'] as $path) if (!unlink($path)) throw new RuntimeException('up_cleanup_failed');
                    foreach([...$items['dirs'],$private] as $path) if (!rmdir($path)) throw new RuntimeException('up_cleanup_failed');
                }
            }
            foreach ($names as $n) if (!unlink($dir.'/'.$n)) throw new RuntimeException('up_cleanup_failed');
            if ($target['kind']==='local'&&(!rmdir($dir)||!unlink($state.'/install-cleanup.json'))) throw new RuntimeException('up_cleanup_failed');
            if ($target['kind']==='managed'&&sps_install_names($dir)) throw new RuntimeException('up_cleanup_failed');
        } finally {if ($control) fclose($control);}
    } finally {fclose($lock);}
}
