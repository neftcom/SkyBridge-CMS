<?php
if (PHP_SAPI!=='cli') exit;
define('DR',sys_get_temp_dir().'/sps-admin-storage-'.bin2hex(random_bytes(8)));
require dirname(__DIR__).'/system/storage/paths.php';
require dirname(__DIR__).'/system/admin-content.php';
// Same validPath contract as the CMS; no global web bootstrap in this test.
class System {public static function validPath($id) {return is_string($id)&&preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)===1;}}
$count=0;
function storage_check($ok,$label) {global $count;if(!$ok)throw new LogicException($label);++$count;}
function storage_reject(callable $run) {try{$run();}catch(RuntimeException|InvalidArgumentException $e){storage_check(true,'Rejected operation');return;}throw new LogicException('Unsafe operation accepted');}
function storage_clean($dir) {foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f){if($f->isDir()&&!$f->isLink())storage_clean($f->getPathname());else unlink($f->getPathname());}rmdir($dir);}
mkdir(DR,0700);mkdir(DR.'/data/modules/advantages',0700,true);mkdir(DR.'/data/modules/documents');mkdir(DR.'/data/modules/gratitude');
try {
    $dir=sps_module_data('advantages');$index=$dir.'/list.dat';$path=$dir.'/write.lock';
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
    file_put_contents($index,"first^Old^image^hidden^\r\nsecond^Keep^^\r\n");
    [$raw,$rows]=sps_content_index_read($index);storage_check(count($rows)===2&&str_contains($raw,"\r\n"),'CRLF index reads without data loss');
    sps_content_simple_save('advantages','first',['New','image']);
    storage_check(str_contains(file_get_contents($index),'first^New^image^hidden^'),'Visibility survives old field layout');
    sps_content_simple_save('advantages','first',['New','image'],'public');
    storage_check(!str_contains(file_get_contents($index),'^hidden^'),'Explicit activation');
    $before=file_get_contents($index);
    storage_reject(fn()=>sps_content_simple_save('advantages','first',['','image']));
    storage_reject(fn()=>sps_content_simple_save('advantages','first',["bad\nfield",'image']));
    storage_reject(fn()=>sps_content_simple_save('advantages','first',['bad^field','image']));
    storage_check(file_get_contents($index)===$before,'Invalid edit leaves index unchanged');
    file_put_contents($index,$before."first^Duplicate^^\n");$dup=file_get_contents($index);
    storage_reject(fn()=>sps_content_simple_save('advantages',null,['New','']));
    storage_check(file_get_contents($index)===$dup,'Duplicate index not overwritten');
    unlink($index);storage_reject(fn()=>sps_content_simple_save('advantages',null,['New','']));
    storage_check(!file_exists($index),'Missing index not recreated silently');fclose($lock);
    $dir=sps_module_data('documents');$index=$dir.'/list.dat';$body=$dir.'/txt-first.dat';
    $lock=sps_storage_lock($dir.'/write.lock',true);
    file_put_contents($index,"first^Title^/files/a.pdf^company^hidden^\n");file_put_contents($body,'original');
    sps_content_document_save('first','New','/files/b.pdf','laboratory','changed');
    storage_check(file_get_contents($body)==='changed'&&str_contains(file_get_contents($index),'^laboratory^hidden^'),'Document and metadata saved together');
    $before=file_get_contents($index);
    storage_reject(fn()=>sps_storage_write_batch([$body=>'wrong',$index=>'wrong'],[$body=>'stale',$index=>$before]));
    storage_check(file_get_contents($body)==='changed'&&file_get_contents($index)===$before,'Stale batch leaves both files unchanged');
    storage_reject(fn()=>sps_content_document_save('absent','New','/files/b.pdf','laboratory','new'));
    storage_check(!file_exists($dir.'/txt-absent.dat'),'No orphan body created');
    unlink($body);symlink($index,$body);
    storage_reject(fn()=>sps_content_document_save('first','New','/files/b.pdf','laboratory','new'));
    storage_check(file_get_contents($index)===$before,'Symlink target not modified');unlink($body);fclose($lock);
    $dir=sps_module_data('gratitude');$index=$dir.'/list.dat';file_put_contents($index,'');
    $lock=sps_storage_lock($dir.'/write.lock',true);
    sps_content_simple_save('gratitude',null,['Company','/files/scan.png','/files/scan.pdf']);
    $row=explode('^',trim(file_get_contents($index)));storage_check(System::validPath($row[0])&&$row[1]==='Company','Review creation');
    $revision=sps_editor_card_revision('gratitude',$row[0]);sps_content_simple_save('gratitude',$row[0],['Updated','/files/scan.png','/files/scan.pdf']);
    storage_reject(fn()=>sps_editor_revision_require(sps_editor_card_revision('gratitude',$row[0]),$revision));fclose($lock);
    echo "PASS: $count section lock, checked index and card save assertions.\n";
} finally {storage_clean(DR);}
