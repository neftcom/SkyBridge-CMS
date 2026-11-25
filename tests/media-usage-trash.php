<?php
if (PHP_SAPI!=='cli') exit;
define('DR',sys_get_temp_dir().'/sps-usage-'.bin2hex(random_bytes(8)));
require dirname(__DIR__).'/system/storage/media-trash.php';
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
    usage_put('data/pages/page_demo.dat','<a href="/files/documents/live.pdf">document</a>');
    usage_put('data/modules/documents/list.dat',"1^License^/files/documents/hidden.pdf^company^hidden^\n");
    usage_put('data/private/editor-drafts/example.json',json_encode(['content'=>[rawurlencode('/files/editor/page/черновик.pdf')]]));
    usage_put('data/history/page/old.dat',json_encode(['source_html'=>'<a href="/files/news/past.pdf">old</a>']));
    usage_put('data/modules/newstape/media-aliases.json',json_encode(['aliases'=>['news/news_1.pdf'=>substr($alias,strlen(DR.'/data/media/'))]]));
    $r=sps_usage_report(DR);
    usage_check($r['errors']===[],'Complete scan');
    usage_check($r['files']===8&&$r['referenced']===5,'Live/hidden/draft/history/alias references');
    usage_check(count($r['duplicates'])===1&&$r['duplicates'][0]['files']===['custom/a.txt','custom/b.txt'],'Exact duplicates, not merely equal size');
    usage_check($r['candidates']===['custom/a.txt','custom/b.txt','custom/c.txt'],'Candidates not auto-deleted');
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
    usage_check((fileperms(sps_trash_dir())&0077)===0,'Private directory');
    file_put_contents($a,'occupied');
    usage_reject(fn()=>sps_trash_restore($id));
    usage_check(file_get_contents($a)==='occupied','Never overwrite destination');
    unlink($a);
    usage_check(sps_trash_restore($id)==='custom/a.txt'&&file_get_contents($a)==='duplicate','Restore original path');
    usage_check(sps_trash_entries()['entries']===[],'No stale entry');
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
