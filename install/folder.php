<?php
// The launcher and payload are placed by the owner through the hosting file manager.
if (!defined('SPS_FOLDER_PACKAGE')) {http_response_code(404);exit;}

require_once __DIR__.'/template.php';

function folder_files(): array {
    $meta=__DIR__.'/release.json';$payload=__DIR__.'/release.zip';
    if (!is_file($meta)||realpath($meta)!==$meta||!hash_equals(SPS_FOLDER_PACKAGE,hash_file('sha256',$meta)))
        throw new RuntimeException('files');
    $m=json_decode(file_get_contents($meta),true,512,JSON_THROW_ON_ERROR);
    if (!is_file($payload)||realpath($payload)!==$payload||!hash_equals($m['zip'],hash_file('sha256',$payload)))
        throw new RuntimeException('files');
    return $m;
}

function folder_path(string $root,string $name): string {
    $path=$root;
    foreach (explode('/',$name) as $part) {
        if ($part===''||$part==='.'||$part==='..'||str_contains($part,'\\')) throw new RuntimeException('files');
        $path.='/'.$part;
        if (is_link($path)) throw new RuntimeException('files');
    }
    return $path;
}

function folder_write(string $path,string $bytes,int $mode=0644): void {
    $parent=dirname($path);
    if ((!is_dir($parent)&&!mkdir($parent,0755,true))||realpath($parent)!==$parent) throw new RuntimeException('files');
    $tmp=tempnam($parent,'.cms-');
    try {
        if (!$tmp||dirname($tmp)!==$parent||file_put_contents($tmp,$bytes)!==strlen($bytes)||!chmod($tmp,$mode)||!rename($tmp,$path))
            throw new RuntimeException('files');
        clearstatcache(true,$path);
        if (function_exists('opcache_invalidate')) @opcache_invalidate($path,true);
    } finally {if ($tmp&&is_file($tmp)) unlink($tmp);}
}

function folder_record(string $dir,string $name,array $value): void {
    folder_write($dir.'/'.$name.'.json',json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),0600);
}

function folder_read(string $dir,string $name): array {
    $path=folder_path($dir,$name.'.json');
    return is_file($path)?json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR):[];
}

function folder_hash(string $path): ?string {
    if (!file_exists($path)) return null;
    if (!is_file($path)||realpath($path)!==$path) throw new RuntimeException('files');
    return hash_file('sha256',$path);
}

function folder_runtime_files(array $m): array {
    return array_filter($m['files'],static fn($name)=>!str_starts_with($name,'update/'),ARRAY_FILTER_USE_KEY);
}
function folder_verify_external_update(string $site,array $m): void {
    $root=$site.'/update';
    if (!file_exists($root)&&!is_link($root)) return;
    if (realpath($root)!==$root||!is_dir($root)) throw new DomainException('update');
    $expected=array_filter($m['files'],static fn($name)=>str_starts_with($name,'update/'),ARRAY_FILTER_USE_KEY);
    if (!$expected) throw new DomainException('update');
    $found=[];$allowed=[];
    foreach($expected as $name=>$sha) {
        if (!preg_match('~^update/(?:\.htaccess|manifest\.json|(?:core|modules/[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*)/[0-9]{6}\.sql)$~D',$name)) throw new DomainException('update');
        for($parent=dirname($name);$parent!=='update';$parent=dirname($parent)) $allowed[$parent]=true;
    }
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST) as $entry) {
        $path=$entry->getPathname();$name='update/'.substr($path,strlen($root)+1);
        if ($entry->isLink()||realpath($path)!==$path) throw new DomainException('update');
        if ($entry->isDir()) {if (!isset($allowed[$name])) throw new DomainException('update');continue;}
        if (!$entry->isFile()||!isset($expected[$name])||!hash_equals($expected[$name],hash_file('sha256',$path))) throw new DomainException('update');
        $found[$name]=true;
    }
    if (array_diff_key($expected,$found)) throw new DomainException('update');
}
function folder_plan(string $site,array $m,array $previous): array {
    folder_verify_external_update($site,$m);
    $changes=[];
    $known=$previous?:$m['prior'];
    foreach (array_keys($m['files']+$known) as $name) {
        if (str_starts_with($name,'install/')||str_starts_with($name,'update/')) continue;
        $path=folder_path($site,$name);$old=folder_hash($path);$new=$m['files'][$name]??null;
        $mutable=str_starts_with($name,'data/')&&!in_array($name,['data/.htaccess','data/layout.json'],true);
        if ($old===$new||($mutable&&($old!==null||$new===null))) continue;
        $allowed=(array)($known[$name]??[]);
        if ($old!==null&&$new!==null&&$allowed===[$new]) continue; // This release does not change the supplied file.
        if ($old!==null&&!in_array($old,$allowed,true)) throw new DomainException($name);
        $changes[$name]=['old'=>$old,'new'=>$new,'mode'=>$old===null?0644:fileperms($path)&0777];
    }
    return $changes;
}

function folder_overlay(string $site,string $backup,array $changes,bool $reverse=false): void {
    $zip=null;
    if (!$reverse) {
        if (!class_exists('ZipArchive')) throw new RuntimeException('zip_required');
        $zip=new ZipArchive();
        if ($zip->open(__DIR__.'/release.zip',ZipArchive::RDONLY)!==true) throw new RuntimeException('files');
    }
    try {
        foreach ($changes as $name=>$item) {
            $path=folder_path($site,$name);$actual=folder_hash($path);
            $dest=$item[$reverse?'old':'new'];$from=$item[$reverse?'new':'old'];
            if ($actual===$dest) continue;
            if ($actual!==$from) throw new DomainException($name);
            if ($dest===null) {
                if (!unlink($path)) throw new RuntimeException('files');
                if (function_exists('opcache_invalidate')) @opcache_invalidate($path,true);
            } else {
                $bytes=$reverse?file_get_contents($backup.'/'.hash('sha256',$name)):$zip->getFromName($name);
                if (!is_string($bytes)||hash('sha256',$bytes)!==$dest) throw new RuntimeException('files');
                folder_write($path,$bytes,$item['mode']);
            }
        }
    } finally {if ($zip!==null) $zip->close();}
}

function folder_dir(string $site,bool $create=false): ?string {
    $explicit=getenv('SKYBRIDGE_MAINTENANCE_DIR');
    if ($explicit==='') {if ($create) throw new RuntimeException('files');return null;}
    $external=dirname($site).'/.skybridge-'.basename($site);
    $internal=$site.'/data/private/folder-deployment';
    $paths=$explicit!==false&&$explicit!==''?[$explicit]:[$external,$internal];
    foreach ($paths as $dir) {
        if ($dir===''||$dir[0]!=='/'||is_link($dir)||($dir!==$internal&&($dir===$site||str_starts_with($dir,$site.'/')||str_starts_with($site,$dir.'/')))) throw new RuntimeException('files');
        if (!is_file($dir.'/deployment.json')) continue;
        if (realpath($dir)!==$dir||(fileperms($dir)&0077)!==0||(folder_read($dir,'deployment')['site']??null)!==$site) throw new RuntimeException('files');
        return $dir;
    }
    if (!$create) return null;
    // Older releases discover the private sibling. New sites also support a
    // private directory inside data on hosting with a read-only parent.
    $dir=$explicit!==false&&$explicit!==''?$explicit:(function_exists('sps_folder_offline')?$internal:$external);
    if (!is_dir($dir)&&!mkdir($dir,0700)&&!is_dir($dir)) throw new RuntimeException('files');
    if (realpath($dir)!==$dir||(fileperms($dir)&0077)!==0) throw new RuntimeException('files');
    foreach (['control','traffic'] as $name) {
        $path=folder_path($dir,$name.'.lock');
        $file=fopen($path,'c+b');if (!$file) throw new RuntimeException('files');fclose($file);
    }
    folder_record($dir,'deployment',['site'=>$site]);
    return $dir;
}

function folder_lock(string $dir,string $name) {
    $file=fopen(folder_path($dir,$name.'.lock'),'c+b');
    if (!$file||!flock($file,LOCK_EX|LOCK_NB)) {
        if ($file) fclose($file);
        throw new RuntimeException('busy');
    }
    return $file;
}

function folder_origin(): bool {
    $expected='https://'.strtolower($_SERVER['HTTP_HOST']??'');
    return strtolower($_SERVER['HTTP_ORIGIN']??'')===$expected;
}

function folder_cookie(string $name,string $token): void {
    setcookie('__Host-cms_folder_'.$name,$token,['expires'=>0,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
}



function folder_error(Throwable $e): void {
    $key=$e instanceof DomainException?'conflict':$e->getMessage();
    if (!in_array($key,['conflict','files','db','busy','empty','resume','zip_required','sqlite_backup'],true)) $key='files';
    error_log('CMS folder installer: '.get_class($e).' '.$e->getMessage());
    http_response_code($key==='busy'?409:422);
    folder_page($key,'',$e instanceof DomainException?$e->getMessage():'');
}

function folder_clean(string $site): void {
    $flag=__DIR__.'/.unpacking';
    if (($_SERVER['REQUEST_METHOD']??'GET')!=='POST') {
        $token=bin2hex(random_bytes(24));folder_cookie('setup',$token);
        folder_page('install',folder_form('install',$token));return;
    }
    $token=$_COOKIE['__Host-cms_folder_setup']??'';
    if (!folder_origin()||!is_string($token)||$token===''||!is_string($_POST['csrf']??null)||!hash_equals($token,$_POST['csrf'])||($_POST['folder']??'')!=='install') {http_response_code(403);return;}
    if (!class_exists('ZipArchive')) throw new RuntimeException('zip_required');
    $m=folder_files();
    $lock=folder_lock(__DIR__,'.unpack');
    try {
        if (!file_exists($flag)) {
            if (array_diff(scandir($site),['.','..','install','update','.well-known'])) throw new RuntimeException('empty');
            folder_verify_external_update($site,$m);
            folder_write($flag,SPS_FOLDER_PACKAGE,0600);
        }
        if (file_get_contents($flag)!==SPS_FOLDER_PACKAGE) throw new RuntimeException('files');
        $barrier="RewriteEngine On\nRewriteRule !^install(?:/|$) - [R=503,END]\nErrorDocument 503 default\n";
        $access=$site.'/.htaccess';
        $current=folder_hash($access);
        if ($current===null) folder_write($access,$barrier);
        elseif (!in_array($current,[hash('sha256',$barrier),$m['files']['.htaccess']],true)) throw new DomainException('.htaccess');
        $changes=[];
        foreach (folder_runtime_files($m) as $name=>$digest) $changes[$name]=['old'=>null,'new'=>$digest,'mode'=>0644];
        unset($changes['.htaccess']);
        folder_overlay($site,'',$changes);
        require_once $site.'/system/site-maintenance.php';
        $dir=folder_dir($site,true);
        folder_record($dir,'folder-baseline',['files'=>folder_runtime_files($m)]);
        folder_overlay($site,'',['.htaccess'=>['old'=>hash('sha256',$barrier),'new'=>$m['files']['.htaccess'],'mode'=>0644]]);
        unlink($flag);
    } finally {fclose($lock);}
    header('Location: /install/',true,303);
}

function folder_authorized(array $job): bool {
    $cookie=$_COOKIE['__Host-cms_folder_job']??null;
    return is_string($cookie)&&isset($job['secret'])&&hash_equals($job['secret'],hash('sha256',$cookie));
}

function folder_open_site(string $dir,array $job,bool $success,array $m): void {
    if ($success) {
        foreach (['.htaccess','folder.php','index.php','template.php'] as $name)
            $job['launchers'][$name]=folder_hash(__DIR__.'/'.$name);
        folder_record($dir,'folder-baseline',['files'=>folder_runtime_files($m)]);
        // A deployment which already used the optional scheduler can keep using it.
        if (is_file($dir.'/baseline.json')) folder_record($dir,'baseline',['sha'=>$m['zip'],'files'=>folder_runtime_files($m)]);
    }
    folder_record($dir,'update',$success?['phase'=>'accepted']:($job['previous']?:['phase'=>'rolled_back']));
    $job['phase']=$success?'done':'reverted';
    folder_record($dir,'folder-job',$job);
    $key=folder_path(dirname(__DIR__),'data/private/install-recovery.dat');
    if (is_file($key)&&!@unlink($key)) error_log('CMS folder installer: unused recovery file could not be removed');
}

function folder_stage_runtime(string $site,string $backup,array $meta,array $changes): void {
    $root=$backup.'/target';
    // Stage the actual post-update code and templates, including unchanged
    // locally installed extensions. Do not copy paths scheduled for removal
    // or replacement. Manifest discovery also checks owned template files.
    $isRuntime=static fn(string $name): bool=>str_starts_with($name,'system/')||
        str_starts_with($name,'modules/')||str_starts_with($name,'templates/');
    foreach(['system','modules','templates'] as $directory) {
        $live=folder_path($site,$directory);
        if(!is_dir($live)) continue;
        foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($live,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST) as $file) {
            $name=substr($file->getPathname(),strlen($site)+1);
            if($file->isLink()) throw new RuntimeException('files');
            if($file->isDir()) continue;
            if(!$file->isFile()) throw new RuntimeException('files');
            if(isset($changes[$name])) continue;
            $bytes=file_get_contents(folder_path($site,$name));
            if(!is_string($bytes)) throw new RuntimeException('files');
            folder_write(folder_path($root,$name),$bytes);
        }
    }
    $files=[];
    foreach($changes as $name=>$item) {
        if($isRuntime($name)&&$item['new']!==null)
            $files[$name]=['old'=>null,'new'=>$item['new'],'mode'=>0644];
    }
    foreach($meta['files'] as $name=>$hash) if(str_starts_with($name,'update/'))
        $files[$name]=['old'=>null,'new'=>$hash,'mode'=>0644];
    folder_overlay($root,'',$files);
}

function folder_step_runtime(string $site,string $backup): void {
    if (!defined('DR')) define('DR',$site);
    if (!defined('SPS_FOLDER_LIVE_SITE')) define('SPS_FOLDER_LIVE_SITE',$site);
    require_once $backup.'/target/system/core/db-update.php';
}

function folder_restore_database(string $site,string $backup,array $job): void {
    $file=$backup.'/before.sqlite3';
    if (!hash_equals($job['restore_sha'],(string)folder_hash($file))) throw new RuntimeException('db');
    if (!class_exists('SQLite3')||!method_exists('SQLite3','backup')) throw new RuntimeException('sqlite_backup');
    $src=new SQLite3($file,SQLITE3_OPEN_READONLY);
    $dst=new SQLite3(folder_path($site,'data/private/core/site.sqlite3'),SQLITE3_OPEN_READWRITE);
    try {
        if (!$src->backup($dst)||$dst->querySingle('PRAGMA integrity_check')!=='ok') throw new RuntimeException('db');
    } finally {$dst->close();$src->close();}
}

// Remove only the known private migration tree, never arbitrary user paths.
function folder_remove_staged_update(string $backup,array $meta): void {
    $root=$backup.'/target/update';
    if (!file_exists($root)&&!is_link($root)) return;
    if (realpath($root)!==$root||!is_dir($root)) throw new RuntimeException('files');
    $expected=array_filter($meta['files'],static fn($name)=>str_starts_with($name,'update/'),ARRAY_FILTER_USE_KEY);
    $found=[];$dirs=[];
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $path=$entry->getPathname();
        if ($entry->isLink()||realpath($path)!==$path) throw new RuntimeException('files');
        if ($entry->isDir()) {$dirs[]=$path;continue;}
        $name='update/'.substr($path,strlen($root)+1);
        if (!$entry->isFile()||!isset($expected[$name])||!hash_equals($expected[$name],hash_file('sha256',$path))) throw new RuntimeException('files');
        $found[]=$path;
    }
    foreach($found as $path) if (!unlink($path)) throw new RuntimeException('files');
    foreach($dirs as $path) if (!rmdir($path)) throw new RuntimeException('files');
    if (!rmdir($root)) throw new RuntimeException('files');
}
function folder_auto_cleanup(string $site): bool {
    try {
        if (!defined('DR')) define('DR',$site);
        require_once $site.'/system/site-maintenance.php';
        require_once $site.'/system/private-storage.php';
        require_once $site.'/system/storage-atomic.php';
        require_once $site.'/system/admin-release.php';
        $target=sps_install_cleanup_target($site);
        if ($target===null) return !file_exists($site.'/install')&&!file_exists($site.'/update');
        if ($target['kind']!=='local') return false;
        sps_install_cleanup($site,$target['token']);
        return !file_exists($site.'/install')&&!file_exists($site.'/update');
    } catch(Throwable $e) {error_log('CMS accepted package cleanup pending: '.get_class($e));return false;}
}
require_once __DIR__.'/folder-operations.php';

// Called only after primary-origin owner authentication. Detach the finished package
// in one rename before removing it, so a failed precondition leaves the wizard usable.
function folder_completed(string $dir): void {
    $site=dirname(__DIR__);
    // The accepted transaction already authorized cleanup. Repeat GET/POST
    // can finish an interrupted detachment without rerunning the update.
    if (folder_auto_cleanup($site)) {header('Location: /',true,303);return;}
    if (is_file($site.'/system/install-cleanup.php')&&is_file($site.'/vid/update.php')) {
        require_once $site.'/system/admin-release.php';
        $target=sps_install_cleanup_target($site);
        $form=$target&&$target['kind']!=='host'?folder_panel_cleanup_form($target['token'],$_SESSION['csrf']):'';
        folder_page('done',$form);return;
    }
    if ($_SERVER['REQUEST_METHOD']!=='POST'||($_POST['folder']??'')!=='cleanup') {
        folder_page('done',folder_form('cleanup',$_SESSION['csrf']));return;
    }
    sps_admin_post();
    $lock=folder_lock($dir,'control');
    try {
        $job=folder_read($dir,'folder-job');
        if (($job['package']??null)!==SPS_FOLDER_PACKAGE||($job['phase']??null)!=='done'
            ||(folder_read($dir,'update')['phase']??null)!=='accepted'||is_file($dir.'/update-request.json')) {
            http_response_code(409);folder_page('busy');return;
        }
        $names=['.htaccess','folder.php','index.php','release.json','release.zip','template.php'];
        if (($job['kind']??'')==='install'&&is_file(__DIR__.'/.unpack.lock')&&filesize(__DIR__.'/.unpack.lock')===0)
            array_splice($names,1,0,['.unpack.lock']);
        $found=array_values(array_diff(scandir(__DIR__),['.','..']));
        $dest=$dir.'/removed-install-'.bin2hex(random_bytes(12));
        if ($found!==$names) {http_response_code(409);folder_page('cleanup_blocked');return;}
        foreach($names as $n) if (realpath(__DIR__.'/'.$n)!==__DIR__.'/'.$n||!is_file(__DIR__.'/'.$n)) {
            http_response_code(409);folder_page('cleanup_blocked');return;
        }
        folder_files();
        if (!@rename(__DIR__,$dest)) {http_response_code(409);folder_page('cleanup_blocked');return;}
        foreach($names as $n) {
            if (function_exists('opcache_invalidate')) @opcache_invalidate(__DIR__.'/'.$n,true);
            if (!@unlink($dest.'/'.$n)) error_log('CMS folder installer: private package cleanup pending');
        }
        if (!@rmdir($dest)) {http_response_code(409);folder_page('cleanup_partial');return;}
        folder_page('cleared');
    } finally {fclose($lock);}
}

function folder_owner(string $site): void {
    try {
        $m=folder_files();$dir=folder_dir($site);$job=$dir?folder_read($dir,'folder-job'):[];
        if (($job['package']??'')===SPS_FOLDER_PACKAGE&&($job['phase']??'')==='done') {folder_completed($dir);return;}
        $post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';
        if ($post) sps_admin_post();
        $checked=false;
        if ($post&&in_array($_POST['folder']??'',['check','apply'],true)) {
            require_once $site.'/system/core/db-update.php';
            $file=folder_path($site,'data/private/core/site.sqlite3');
            if (!is_file($file)||(fileperms($file)&0077)!==0) throw new RuntimeException('db');
            $db=folder_readonly($file);
            $version=(int)$db->query('PRAGMA user_version')->fetchColumn();
            if ($version<$m['base']||$version>$m['target']) {
                http_response_code(422);folder_page('unsupported','','SQLite '.$version.' → '.$m['target']);return;
            }
            try {
                cms_db_require_version($db);$db->beginTransaction();
                try {$plan=cms_db_update_plan($db);} finally {$db->rollBack();}
            } catch (Throwable $e) {throw new RuntimeException('db',0,$e);}
            if (!function_exists('sps_maintenance_gate')||!is_writable($site.'/system')) {
                unset($_SESSION['folder_check']);
                folder_page('managed','','SQLite '.$version.' → '.$m['target']);return;
            }
            if (!$job||in_array($job['phase'],['done','reverted'],true))
                folder_plan($site,$m,$dir?(folder_read($dir,'folder-baseline')['files']??folder_read($dir,'baseline')['files']??[]):[]);
            $checked=true;
            if ($_POST['folder']==='check') $_SESSION['folder_check']=SPS_FOLDER_PACKAGE;
            if ($_POST['folder']==='apply') {
                if (!class_exists('ZipArchive')) throw new RuntimeException('zip_required');
                if (!empty($plan['changed'])&&(!class_exists('SQLite3')||!method_exists('SQLite3','backup'))) throw new RuntimeException('sqlite_backup');
                if (($_SESSION['folder_check']??'')!==SPS_FOLDER_PACKAGE||!sps_admin_password_verify($_POST['password']??null,$GLOBALS['Config']->adminPassword)) {http_response_code(403);return;}
                $dir=folder_dir($site,true);$control=folder_lock($dir,'control');
                try {
                    $job=folder_read($dir,'folder-job');$previous=folder_read($dir,'update');
                    if (!$job||in_array($job['phase'],['done','reverted'],true)) {
                        if (is_file($dir.'/update-request.json')||in_array($previous['phase']??'',['trial','switching','accepting','reverting'],true)) throw new RuntimeException('busy');
                        $job=['id'=>bin2hex(random_bytes(16)),'phase'=>'queued','package'=>SPS_FOLDER_PACKAGE,'previous'=>$previous];
                    } elseif ($job['package']!==SPS_FOLDER_PACKAGE) throw new RuntimeException('busy');
                    $secret=bin2hex(random_bytes(32));$job['secret']=hash('sha256',$secret);$job['csrf']=bin2hex(random_bytes(24));
                    folder_write(folder_path($site,'data/private/install-recovery.dat'),bin2hex(random_bytes(32)),0600);
                    folder_record($dir,'folder-job',$job);folder_cookie('job',$secret);
                    folder_record($dir,'update',['phase'=>'trial','deadline'=>PHP_INT_MAX,'ticket'=>$job['id']]);
                } finally {fclose($control);}
                header('Location: /install/',true,303);return;
            }
        }
        folder_page($checked?'checked':'title',folder_form($checked?'apply':'check',$_SESSION['csrf'],$checked),$checked?'SQLite '.$plan['from'].' → '.$m['target'].' · '.$m['version']:$m['version']);
    } catch (Throwable $e) {folder_error($e);}
}
