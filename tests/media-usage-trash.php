<?php
if (PHP_SAPI!=='cli') exit;
define('DR',sys_get_temp_dir().'/sps-usage-'.bin2hex(random_bytes(8)));
require dirname(__DIR__).'/system/storage/media-trash.php';
require dirname(__DIR__).'/system/content-backup.php';
require dirname(__DIR__).'/system/content-trash.php';
require dirname(__DIR__).'/system/classes/System.dat';
$count=0;
function usage_check($ok,$label) {global $count;if(!$ok)throw new LogicException($label);++$count;}
function usage_reject(callable $fn) {try{$fn();}catch(RuntimeException|InvalidArgumentException $e){usage_check(true,'Rejected operation');return;}throw new LogicException('Unsafe operation accepted');}
function usage_put($name,$body) {$path=DR.'/'.$name;if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);file_put_contents($path,$body);return $path;}
function usage_clean($dir) {foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $entry) {if($entry->isDir()&&!$entry->isLink())usage_clean($entry->getPathname());else unlink($entry->getPathname());}rmdir($dir);}
mkdir(DR,0700);
try {
    $live=usage_put('data/media/documents/live.pdf','live');
    $hidden=usage_put('data/media/documents/hidden.pdf','hidden');
    $draft=usage_put('data/media/editor/page/черновик.pdf','draft');
    $past=usage_put('data/media/news/past.pdf','past');
    $alias=usage_put('data/media/news/news_new__'.str_repeat('a',32).'.pdf','alias');
    $a=usage_put('data/media/custom/a.txt','duplicate');
    $b=usage_put('data/media/custom/b.txt','duplicate');
    $c=usage_put('data/media/custom/c.txt','different');
    usage_put('data/pages/page_demo.dat','<a href="/files/documents/live.pdf">document</a><a href="/files/documents/missing.pdf">missing</a><a href="https://elsewhere.example/files/remote.pdf">external</a>');
    usage_put('data/modules/documents/list.dat',"1^License^/files/documents/hidden.pdf^company^hidden^\n");
    usage_put('data/private/editor-drafts/example.json',json_encode(['content'=>[rawurlencode('/files/editor/page/черновик.pdf')]]));
    usage_put('data/history/page/old.dat',json_encode(['source_html'=>'<a href="/files/news/past.pdf">old</a>']));
    usage_put('data/modules/newstape/media-aliases.json',json_encode(['schema'=>'sps.media.aliases','version'=>1,'aliases'=>['news/news_1.pdf'=>substr($alias,strlen(DR.'/data/media/'))]]));
    usage_put('data/pages/page_old.dat','<a href="/files/news/news_1.pdf">legacy link</a>');
    $deleted=usage_put('data/media/documents/deleted.pdf','deleted fixture');
    $section=DR.'/data/modules/documents';
    usage_put('data/modules/documents/txt-deleted.dat','<a href="/files/documents/deleted.pdf">deleted</a>');
    $token=sps_content_trash_capture('documents',$section,'deleted^Deleted^^company^',0);
    unlink($section.'/txt-deleted.dat');
    $snapshot=$section.'/trash/'.$token.'.json';
    $scan=sps_usage_references(DR,['documents/deleted.pdf']);
    usage_check($scan['errors']===[]&&$scan['references']['documents/deleted.pdf']===['data/modules/documents/trash/'.$token.'.json'],'Deleted article protects attachment');
    usage_reject(fn()=>sps_trash_move([$deleted]));
    usage_check(in_array('data/modules/documents/trash/'.$token.'.json',iterator_to_array(sps_backup_files(),false),true),'Deleted article included in backup');
    $raw=file_get_contents($snapshot);$bad=json_decode($raw,true);
    $bad['files']['txt-deleted.dat']['sha256']=str_repeat('0',64);
    file_put_contents($snapshot,json_encode($bad,JSON_THROW_ON_ERROR));
    usage_reject(fn()=>sps_trash_move([$deleted]));
    usage_check(is_file($deleted),'Corrupt snapshot fails closed');
    unlink($snapshot);unlink($deleted);
    $r=sps_usage_report(DR);
    usage_check($r['errors']===[],'Complete scan');
    usage_check($r['files']===8&&$r['referenced']===5,'Live/hidden/draft/history/alias references');
    usage_check(count($r['duplicates'])===1&&$r['duplicates'][0]['files']===['custom/a.txt','custom/b.txt'],'Exact duplicates, not merely equal size');
    usage_check($r['candidates']===['custom/a.txt','custom/b.txt','custom/c.txt'],'Candidates not auto-deleted');
    usage_check(array_keys($r['missing'])===['documents/missing.pdf'],'Missing file detected; external link and working alias ignored');
    usage_check($r['missing']['documents/missing.pdf']===['data/pages/page_demo.dat'],'Source of missing file');
    usage_check(str_contains(sps_usage_text(json_encode('/files/editor/page/черновик.pdf')),'/files/editor/page/черновик.pdf'),'Escaped Unicode path');
    foreach(['../secret','/absolute','a//b','a/.hidden','a\\b',"a\n.txt"] as $bad)
        usage_check(!sps_trash_relative_valid($bad),'Invalid trash path');
    foreach([$live,$hidden,$draft,$past,$alias] as $path)usage_reject(fn()=>sps_trash_move([$path]));
    usage_reject(fn()=>sps_trash_move([dirname($live)]));
    usage_reject(fn()=>sps_trash_move([dirname($a),$a]));
    usage_reject(fn()=>sps_trash_move([$a,$live]));
    usage_check(is_file($a)&&is_file($live),'Batch preflight leaves all files');
    $r=sps_trash_move([$a]);$id=$r['moved'][0];
    usage_check($r['error']===''&&!file_exists($a),'Moved to trash');
    $entry=sps_trash_read($id);
    usage_check(file_get_contents($entry['payload'])==='duplicate','Exact bytes retained');
    usage_check(count(sps_trash_entries()['entries'])===1,'Recoverable entry');
    usage_put('data/private/ai/secret.json','private fixture');
    $backup=iterator_to_array(sps_backup_files(),false);
    $prefix='data/private/media-trash/'.$id.'/';
    usage_check(in_array($prefix.'entry.json',$backup,true)&&in_array($prefix.'payload',$backup,true),'Trash metadata and payload included in backup inventory');
    usage_check(!in_array('data/private/ai/secret.json',$backup,true)
        && !in_array('data/private/editor-drafts/example.json',$backup,true),'Other private state excluded');
    $record=sps_storage_json_read($entry['dir'].'/entry.json');
    $record['payload']=$live;$record['dir']=dirname($live);
    sps_storage_json_write($entry['dir'].'/entry.json',$record);
    usage_check(sps_trash_read($id)['payload']===$entry['payload'],'Stored path cannot override actual payload');
    usage_check((fileperms(sps_trash_dir())&0077)===0,'Private directory');
    file_put_contents($a,'occupied');
    usage_reject(fn()=>sps_trash_restore($id));
    usage_check(file_get_contents($a)==='occupied','Never overwrite destination');
    unlink($a);
    usage_check(sps_trash_restore($id)==='custom/a.txt'&&file_get_contents($a)==='duplicate','Restore original path');
    usage_check(sps_trash_entries()['entries']===[],'No stale entry');
    usage_check(!in_array($prefix.'payload',iterator_to_array(sps_backup_files(),false),true),'Restored payload no longer in trash backup inventory');
    $r=sps_trash_move([dirname($a)]);$id=$r['moved'][0];
    usage_check(!is_dir(dirname($a)),'Folder moved as a unit');
    sps_trash_restore($id);
    usage_check(is_file($a)&&is_file($b)&&is_file($c),'Folder restored');
    symlink($a,DR.'/data/pages/unsafe.dat');
    usage_reject(fn()=>sps_trash_move([$a]));
    unlink(DR.'/data/pages/unsafe.dat');
    usage_reject(fn()=>sps_trash_restore('../bad'));
    usage_check(is_file($a),'Uncertain scan fails closed');
    echo "PASS: $count media usage, duplicate and reversible trash checks.\n";
} finally {usage_clean(DR);}
