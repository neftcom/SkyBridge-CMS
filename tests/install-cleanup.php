<?php
require_once dirname(__DIR__).'/system/admin-release.php';
require_once dirname(__DIR__).'/system/site-maintenance.php';
require_once dirname(__DIR__).'/system/storage-atomic.php';
function sps_private_area($name) {return $GLOBALS['sandbox'].'/private';}
$sandbox=sys_get_temp_dir().'/cms-cleanup-'.bin2hex(random_bytes(6));$site=$sandbox.'/site';
$install=$site.'/install';$state=$site.'/data/private/folder-deployment';
mkdir($install,0755,true);mkdir($state,0700,true);mkdir($sandbox.'/private',0700);
$write=static function($name,$data) use($state) {file_put_contents($state.'/'.$name.'.json',json_encode($data,JSON_THROW_ON_ERROR));};
$assert=static function($yes,$message) {if (!$yes) throw new LogicException($message);};
$refuse=static function($action) {try {$action();} catch (RuntimeException $e) {return;} throw new LogicException('Cleanup should have stopped');};
try {
    foreach (SPS_INSTALL_MEMBERS as $n) file_put_contents($install.'/'.$n,$n);
    $update=$site.'/update';mkdir($update.'/core',0755,true);
    $migration='ALTER TABLE fixture ADD COLUMN value TEXT;';
    file_put_contents($update.'/core/000041.sql',$migration);
    file_put_contents($update.'/.htaccess',"Require all denied\nOptions -Indexes\n");
    file_put_contents($update.'/manifest.json',json_encode(['format'=>1,'files'=>['core/000041.sql'=>hash('sha256',$migration)]]));
    $inventory=[];foreach(['.htaccess','manifest.json','core/000041.sql'] as $name) $inventory['update/'.$name]=hash_file('sha256',$update.'/'.$name);
    file_put_contents($install.'/release.json',json_encode(['zip'=>hash_file('sha256',$install.'/release.zip'),'files'=>$inventory]));
    $job=['phase'=>'done','package'=>hash_file('sha256',$install.'/release.json'),'launchers'=>['folder.php'=>hash_file('sha256',$install.'/folder.php')]];
    $write('deployment',['site'=>$site]);$write('folder-job',$job);$write('update',['phase'=>'trial']);
    $assert(sps_install_cleanup_target($site)===null,'Active job offered cleanup');
    $write('update',['phase'=>'accepted']);$write('update-request',['action'=>'apply']);
    $assert(sps_install_cleanup_target($site)===null,'Pending operation offered cleanup');
    unlink($state.'/update-request.json');$token=sps_install_cleanup_target($site)['token'];
    $run=static fn()=>sps_install_cleanup($site,$token);
    chmod($site,0555);clearstatcache();
    if (!is_writable($site)) {
        $host=sps_install_cleanup_target($site);
        $assert($host['kind']==='host','Protected host must request a handoff');
        $refuse(static fn()=>sps_install_cleanup($site,$host['token']));
    }
    chmod($site,0755);clearstatcache();
    file_put_contents($install.'/mine','preserve');$refuse($run);$assert(is_file($install.'/mine'),'Lost an unknown file');unlink($install.'/mine');
    symlink($state,$install.'/template.php');$refuse($run);unlink($install.'/template.php');
    file_put_contents($install.'/folder.php','changed');$refuse($run);file_put_contents($install.'/folder.php','folder.php');
    file_put_contents($install.'/release.zip','wrong');$refuse($run);file_put_contents($install.'/release.zip','release.zip');
    $refuse(static fn()=>sps_install_cleanup($site,str_repeat('1',64)));
    $held=sps_storage_lock($state.'/control.lock',true);$refuse($run);fclose($held);
    file_put_contents($update.'/foreign.txt','keep');$refuse($run);
    $assert(is_file($update.'/foreign.txt')&&is_file($install.'/index.php'),'Unrecognized update source removed');unlink($update.'/foreign.txt');
    file_put_contents($update.'/core/000041.sql','tampered');$refuse($run);
    file_put_contents($update.'/core/000041.sql',$migration);
    sps_install_detach($site,$state);
    $assert(!file_exists($install)&&!file_exists($update)&&is_dir($state.'/update-cleanup'),'Paired detachment failed');
    unlink($state.'/update-cleanup/core/000041.sql');
    unlink($state.'/install-cleanup/folder.php');
    mkdir($install);file_put_contents($install.'/my-new-installer','preserve');
    $assert(sps_install_cleanup_target($site)['token']===$token,'Cannot resume interrupted cleanup');
    $run();
    $assert(!file_exists($state.'/install-cleanup')&&!file_exists($state.'/update-cleanup')&&file_get_contents($install.'/my-new-installer')==='preserve','Removed the new installer or left private files');
    $assert(sps_install_cleanup_target($site)===null,'Cleanup still pending');
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sandbox,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        if ($entry->isDir()&&!$entry->isLink()) rmdir($entry->getPathname());else unlink($entry->getPathname());
    }
    rmdir($sandbox);
}
echo "PASS: paired install/update cleanup, active job, foreign files, digest, links, lock and interrupted cleanup.\n";
