<?php
if (PHP_SAPI!=='cli') exit;
define('DR',sys_get_temp_dir().'/sps-admin-storage-'.bin2hex(random_bytes(8)));
require dirname(__DIR__).'/system/storage/paths.php';
require dirname(__DIR__).'/system/storage-atomic.php';
// Same validPath contract as the CMS; no global web bootstrap in this test.
class System {public static function validPath($id) {return is_string($id)&&preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)===1;}}
$count=0;
function storage_check($ok,$label) {global $count;if(!$ok)throw new LogicException($label);++$count;}
function storage_reject(callable $run) {try{$run();}catch(RuntimeException|InvalidArgumentException $e){storage_check(true,'Rejected operation');return;}throw new LogicException('Unsafe operation accepted');}
function storage_clean($dir) {foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f){if($f->isDir()&&!$f->isLink())storage_clean($f->getPathname());else unlink($f->getPathname());}rmdir($dir);}
mkdir(DR,0700);mkdir(DR.'/fixture');
try {
    $dir=DR.'/fixture';$index=$dir.'/list.dat';$path=$dir.'/write.lock';
    $lock=sps_storage_lock($path,true);$other=fopen($path,'c');
    storage_check(!flock($other,LOCK_EX|LOCK_NB),'Exclusive lock protects section');fclose($lock);
    storage_check(flock($other,LOCK_EX|LOCK_NB),'Release permits writer');fclose($other);
    $shared=sps_storage_lock($path,false);$other=fopen($path,'c');
    storage_check(flock($other,LOCK_SH|LOCK_NB),'Concurrent readers');
    $third=fopen($path,'c');storage_check(!flock($third,LOCK_EX|LOCK_NB),'Reader blocks writer');
    fclose($third);fclose($other);fclose($shared);
    symlink($path,$dir.'/link.lock');storage_reject(fn()=>sps_storage_lock($dir.'/link.lock',true));unlink($dir.'/link.lock');
    mkdir($dir.'/directory.lock');storage_reject(fn()=>sps_storage_lock($dir.'/directory.lock',true));
    symlink($dir,DR.'/alias');storage_reject(fn()=>sps_storage_lock(DR.'/alias/write.lock',true));unlink(DR.'/alias');
    if(function_exists('posix_mkfifo')) {posix_mkfifo($dir.'/fifo.lock',0600);storage_reject(fn()=>sps_storage_lock($dir.'/fifo.lock',true));unlink($dir.'/fifo.lock');}
    $lock=sps_storage_lock($path,true);
    file_put_contents($index,'original');
    sps_storage_write_batch([$index=>'changed'],[$index=>'original']);
    storage_check(file_get_contents($index)==='changed','Checked atomic update');
    storage_reject(fn()=>sps_storage_write_batch([$index=>'wrong'],[$index=>'stale']));
    storage_check(file_get_contents($index)==='changed','Stale update preserves bytes');
    fclose($lock);
    echo "PASS: $count storage lock and atomic write assertions.\n";
} finally {storage_clean(DR);}
