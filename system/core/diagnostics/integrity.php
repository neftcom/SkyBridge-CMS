<?php
// The deployment owner imports a separately trusted release inventory. This
// is not trust-on-first-use, a signature verifier or a malware scanner.
function cms_diag_inventory_path(string $path): bool {
    return $path!==''&&!preg_match('~[\x00-\x1f\x7f:\\\\]|(?:^|/)\.{1,2}(?:/|$)|^/|//|/$~D',$path);
}
function cms_diag_source_path(string $path): bool {
    return preg_match('~^(?:system|modules|templates|vid|install)/[a-zA-Z0-9._/-]+$~D',$path)===1
        &&!preg_match('~(?:^|/)\.{1,2}(?:/|$)|//|/$~D',$path)
        ||cms_diag_vendor_guard_path($path)
        ||in_array($path,['vendor/.htaccess','.htaccess','index.php','error.php','account.php','block-action.php','workspace-file.php','VERSION','LICENSE-MIT.txt','NOTICE.md'],true);
}
function cms_diag_vendor_guard_path(string $path): bool {
    if(!preg_match('~^vendor/[a-z][a-z0-9._-]*/\.htaccess$~D',$path))return false;
    require_once dirname(__DIR__).'/vendor-registry.php';
    $id=explode('/',$path)[1];
    return (cms_vendor_registry()['browser_sets'][$id]['directory']??null)==='vendor/'.$id.'/assets';
}
function cms_diag_reviewed_vendor_source(string $path): bool {
    $parts=explode('/',$path,3);
    if(count($parts)!==3||$parts[0]!=='vendor')return false;
    require_once dirname(__DIR__).'/vendor-registry.php';
    return (cms_vendor_registry()['vendors'][$parts[1]]['kind']??null)==='browser';
}
function cms_diag_source_records(array $manifest): array {
    require_once dirname(__DIR__).'/dictionary.php';
    if (($manifest['schema']??null)!=='sps.release.manifest'||($manifest['version']??null)!==1
        ||!is_array($manifest['files']??null)||!array_is_list($manifest['files'])) throw new RuntimeException('Invalid source inventory.');
    $records=[];$seen=['docs/release-manifest.json'=>true];
    foreach($manifest['files'] as $row) {
        if (!is_array($row)) throw new RuntimeException('Invalid source record.');
        $p=$row['path']??null;$n=$row['bytes']??null;$sha=$row['git_blob_sha1']??null;
        if (!is_string($p)||!cms_diag_inventory_path($p)||isset($seen[$p])||!is_int($n)||$n<0||!is_string($sha)||!preg_match('/^[a-f0-9]{40}$/D',$sha))
            throw new RuntimeException('Invalid source record.');
        $seen[$p]=true;
        if (cms_diag_source_path($p)) $records[$p]=[$n,$sha];
        elseif (cms_diag_reviewed_vendor_source($p)) continue;
        elseif (!preg_match('~^(?:data|docs|tests|downloads)/[^\\\\\x00-\x1f]+$~D',$p)&&!preg_match('~^\.github/workflows/[a-zA-Z0-9._-]+\.ya?ml$~D',$p)&&!in_array($p,['.gitignore','README.md','package.json','.github/qualification-target.txt'],true))
            throw new RuntimeException('Unknown source inventory path.');
    }
    $logical=[];
    foreach($records as $path=>$_) {
        if (str_starts_with($path,'system/core/locales/')) throw new RuntimeException('Obsolete locale inventory.');
        $key=str_ends_with($path,'.gz')&&cms_locale_packable(substr($path,0,-3))?substr($path,0,-3):$path;
        if (isset($logical[$key])) throw new RuntimeException('Ambiguous locale inventory.');
        $logical[$key]=true;
    }
    foreach(['vendor/.htaccess','.htaccess','index.php','error.php','account.php','block-action.php','VERSION','LICENSE-MIT.txt','NOTICE.md','system/core/diagnostics/integrity.php','system/core/dictionary.php','system/locales/ids.json','vid/core.php',...array_map(static fn($lang)=>'system/locales/'.$lang.'.txt',CMS_LOCALE_IDS)] as $p)
        if (!isset($logical[$p])) throw new RuntimeException('Incomplete source inventory.');
    foreach($seen as $path=>$_) {
        for($parent=dirname($path);$parent!=='.';$parent=dirname($parent))
            if (isset($seen[$parent])) throw new RuntimeException('Conflicting source inventory paths.');
    }
    ksort($records,SORT_STRING);return $records;
}
function cms_diag_source_members(string $root): array {
    $actual=[];
    foreach(['system','modules','templates','vid','install'] as $dir) {
        $path=$root.'/'.$dir;
        if (is_link($path)) {$actual[$dir]=true;continue;}
        if (!is_dir($path)) continue;
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path,FilesystemIterator::SKIP_DOTS));
        foreach($it as $entry) $actual[substr($entry->getPathname(),strlen($root)+1)]=true;
    }
    // Optional vendor distributions have their own approval fingerprint; the shipped access policy is core code.
    if (is_file($root.'/vendor/.htaccess')||is_link($root.'/vendor')||is_link($root.'/vendor/.htaccess')) $actual['vendor/.htaccess']=true;
    if(is_dir($root.'/vendor')&&!is_link($root.'/vendor'))foreach(new DirectoryIterator($root.'/vendor') as $entry) {
        if($entry->isDot()||!cms_diag_source_path('vendor/'.$entry->getFilename().'/.htaccess'))continue;
        $guard='vendor/'.$entry->getFilename().'/.htaccess';
        if($entry->isLink()||is_file($root.'/'.$guard)||is_link($root.'/'.$guard))$actual[$guard]=true;
    }
    // Include unexpected executable/config files at the public root, but
    // do not inspect arbitrary runtime data, docs, tests or Git metadata.
    foreach(new DirectoryIterator($root) as $entry) {
        $p=$entry->getFilename();
        if (!$entry->isDot()&&(cms_diag_source_path($p)||preg_match('/\.(?:php[0-9]*|phtml|phar|dat|ini)$/iD',$p))) $actual[$p]=true;
    }
    return $actual;
}
// A path replacement or a write during the scan must not yield a verified result.
function cms_diag_source_same_stat($a,$b): bool {
    if (!is_array($a)||!is_array($b)||($a['mode']&0170000)!==0100000||($b['mode']&0170000)!==0100000) return false;
    foreach(['dev','ino','mode','size','mtime','ctime'] as $key) if ($a[$key]!==$b[$key]) return false;
    return true;
}
function cms_diag_source_check(string $root,array $manifest): array {
    clearstatcache(true);$records=cms_diag_source_records($manifest);$actual=cms_diag_source_members($root);
    $result=['checked'=>0,'changed'=>[],'missing'=>[],'unexpected'=>[],'unreadable'=>[]];
    foreach($records as $p=>[$bytes,$sha]) {
        $file=$root.'/'.$p;
        if (!isset($actual[$p])) {$result['missing'][]=$p;continue;}
        unset($actual[$p]);
        if (is_link($file)||realpath($file)!==$file||!is_file($file)) {$result['changed'][]=$p;continue;}
        clearstatcache(true,$file);$entry=@lstat($file);
        if (!$entry||($entry['mode']&0170000)!==0100000) {$result['unreadable'][]=$p;continue;}
        $fp=@fopen($file,'rb');if (!$fp) {$result['unreadable'][]=$p;continue;}
        try {
            $before=fstat($fp);
            if (!cms_diag_source_same_stat($entry,$before)) {$result['unreadable'][]=$p;continue;}
            if ($before['size']!==$bytes) {$result['changed'][]=$p;continue;}
            $ctx=hash_init('sha1');hash_update($ctx,'blob '.$bytes."\0");
            $read=hash_update_stream($ctx,$fp,$bytes);$digest=hash_final($ctx);$after=fstat($fp);
            clearstatcache(true,$file);$current=@lstat($file);
            if (!cms_diag_source_same_stat($before,$after)||!cms_diag_source_same_stat($after,$current)||realpath($file)!==$file||$read!==$bytes) $result['unreadable'][]=$p;
            else {++$result['checked'];if (!hash_equals($sha,$digest)) $result['changed'][]=$p;}
        } finally {fclose($fp);}
    }
    $result['unexpected']=array_keys($actual);sort($result['unexpected'],SORT_STRING);
    $bad=$result['changed']||$result['missing']||$result['unexpected'];
    return cms_diag_fact($bad?'error':($result['unreadable']?'unavailable':'ok'),$result);
}
function cms_diag_source_import(array $manifest): void {
    $lock=cms_diag_lock();
    try {
        $result=cms_diag_source_check(DR,$manifest);
        if ($result['status']!=='ok') throw new RuntimeException('Source does not match the supplied inventory. Existing baseline retained.');
        $files=[];foreach(cms_diag_source_records($manifest) as $path=>[$bytes,$sha]) $files[]=['path'=>$path,'bytes'=>$bytes,'git_blob_sha1'=>$sha];
        sps_storage_json_write(cms_diag_path('source-baseline.json'),['schema'=>'sps.release.manifest','version'=>1,'files'=>$files]);
    } finally {fclose($lock);}
}
function cms_diag_source_fact(): array {
    try {return cms_diag_source_check(DR,sps_storage_json_read(cms_diag_path('source-baseline.json')));}
    catch(Throwable $e) {return cms_diag_fact('unavailable');}
}
function cms_diag_backup_facts(bool $verify): array {
    $facts=['backup_age_hours'=>cms_diag_fact('unavailable'),'backup_integrity'=>cms_diag_fact('unavailable')];
    try {
        require_once dirname(__DIR__,2).'/content-backup.php';
        $dir=sps_data_path('backups');$ids=sps_backup_list($dir);
        if (!$ids) {$facts['backup_age_hours']=cms_diag_fact('warning');return $facts;}
        $file=$dir.'/'.$ids[0].'.zip';$time=@filemtime($file);
        if ($time!==false&&$time<=time()) {$age=round((time()-$time)/3600,1);$facts['backup_age_hours']=cms_diag_fact($age>48?'warning':'ok',$age);}
        if (!$verify||!class_exists('ZipArchive')||!cms_sqlite_supported(cms_sqlite_version())) return $facts;
        $lock=sps_storage_lock($dir.'/backup.lock',false,false,true);
        try {
            if (is_link($file)||!is_file($file)) return $facts;
            try {sps_backup_verify_archive($file);$facts['backup_integrity']=cms_diag_fact('ok',true);}
            catch(Throwable $e) {$facts['backup_integrity']=cms_diag_fact('warning',false);}
        } finally {fclose($lock);}
    } catch(Throwable $e) {}
    return $facts;
}
