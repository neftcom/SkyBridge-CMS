<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/storage/image-variants.php';
require_once dirname(__DIR__).'/system/storage/pdf-search.php';
require_once __DIR__.'/media-record-fixture.php';
$site=sys_get_temp_dir().'/cms-derived-'.bin2hex(random_bytes(12));mkdir($site,0700);
register_shutdown_function(static function() use($site) {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($site,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)
        $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir($site);
});
$n=0;function dc_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function dc_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|RuntimeException $e){dc_check(true,'rejected');return;}throw new LogicException('Invalid cache operation accepted.');}
$db=fixture_media_database($site);
$image=fixture_media($db,'picture.png','image fixture');$pdf=fixture_media($db,'report.pdf','PDF fixture');
$ia=$image['address'];$pa=$pdf['address'];
$i=sps_derived_cache_source($site,$ia,'image');$p=sps_derived_cache_source($site,$pa,'pdf');
dc_check($i!==null&&$p!==null&&$i['key']!==$p['key'],'processor identity separation');
dc_check(!isset($i['path'],$p['path'])&&!is_dir($site.'/data/temp/media-projection'),'metadata does not copy payload');
foreach([['image',$ia,$i,'sps-image-v1','image fixture'],['pdf',$pa,$p,'sps.pdf-text.v1','PDF fixture']] as [$processor,$address,$record,$namespace,$bytes]) {
    $expected=hash('sha256',json_encode([$namespace,$address,hash('sha256',$bytes),1],JSON_THROW_ON_ERROR));
    dc_check($record['key']===$expected&&$record['size']===strlen($bytes),'stable database version key');
    dc_check(sps_derived_cache_source($site,$address,$processor)===$record,'stable source metadata');
    $projected=sps_derived_cache_source($site,$address,$processor,true);
    dc_check($projected['key']===$record['key']&&file_get_contents($projected['path'])===$bytes,'explicit verified materialization');
}
dc_check(sps_derived_cache_source($site,$ia,'pdf')===null&&sps_derived_cache_source($site,$pa,'image')===null,'processor format selection');
dc_check(sps_derived_cache_source($site,'../outside.png','image')===null,'path traversal');
dc_reject(fn()=>sps_derived_cache_source($site,$ia,'unknown'));
dc_check(sps_derived_cache_source($site,'picture.png','image')===null,'no obsolete pathname identity');
dc_check(!is_dir(sps_derived_cache_dir($site,'image')),'read does not create cache');
sps_derived_cache_dir($site,'image',true);sps_derived_cache_dir($site,'pdf',true);
$ip=sps_derived_cache_file($site,'image',$i,'thumb');$pp=sps_derived_cache_file($site,'pdf',$p);
dc_check(str_ends_with($ip,'-thumb.webp')&&str_ends_with($pp,'.txt')&&dirname($ip)!==dirname($pp),'processor-specific result path');
dc_reject(fn()=>sps_derived_cache_file($site,'image',$i,'../../elsewhere'));
dc_reject(fn()=>sps_derived_cache_file($site,'pdf',['key'=>'../outside']));
file_put_contents($pp,'extracted text');
dc_check(sps_pdf_search_read($site,$pa)==='extracted text','PDF reads common cache');
file_put_contents($pp,"\xff");dc_check(sps_pdf_search_cached_text($site,$p)===null,'invalid cached UTF-8 rejected');
file_put_contents($pp,'extracted text');
fixture_media_replace($db,$pa,'replacement');
dc_check(sps_derived_cache_source($site,$pa,'pdf')['key']!==$p['key']&&sps_pdf_search_read($site,$pa)==='','replacement invalidates derivative');
dc_check(!sps_derived_cache_current($site,$pa,'pdf',$p),'stale generation cannot publish');
$current=sps_derived_cache_source($site,$pa,'pdf');
$currentPath=sps_derived_cache_file($site,'pdf',$current);
file_put_contents($currentPath,'current');
file_put_contents(dirname($pp).'/unrelated.txt','keep');
$alias=dirname($pp).'/'.str_repeat('f',64).'.txt';symlink($currentPath,$alias);
$lock=sps_derived_cache_lock($site,'pdf');dc_check(is_resource($lock),'shared maintenance lock');
try {dc_reject(fn()=>sps_derived_cache_clean($site,'pdf'));} finally {fclose($lock);}
$pruned=sps_derived_cache_clean($site,'pdf');
dc_check($pruned['removed']===1&&$pruned['kept']===1&&$pruned['bytes']===strlen('extracted text'),'only stale derivative pruned');
dc_check(!file_exists($pp)&&file_get_contents($currentPath)==='current'&&is_link($alias)&&is_file(dirname($pp).'/unrelated.txt'),'live file, foreign name and link preserved');
dc_check(sps_derived_cache_clean($site,'pdf')['removed']===0,'repeat cleanup is idempotent');
dc_check(sps_derived_cache_clean($site,'pdf',true)['removed']===1&&!file_exists($currentPath)&&is_link($alias),'explicit clear retains unrelated files');
unlink($alias);
file_put_contents($ip,'image derivative');
dc_check(sps_derived_cache_clean($site,'image')['kept']===1,'image cache preserves live key');
fixture_media_replace($db,$ia,'replacement image');
dc_check(sps_derived_cache_clean($site,'image')['removed']===1&&!file_exists($ip),'image cache drops obsolete key');
symlink($projected['path'],$ip);dc_check(!sps_derived_cache_regular($ip),'symlink result rejected');unlink($ip);
rename($site.'/data/cache/image-variants',$site.'/data/cache/old');symlink($site.'/data/temp',$site.'/data/cache/image-variants');
dc_reject(fn()=>sps_derived_cache_dir($site,'image',true));
$empty=fixture_media($db,'empty.pdf','');dc_check(sps_derived_cache_source($site,$empty['address'],'pdf')===null,'empty source rejected');
$large=fixture_media($db,'large.png',str_repeat('x',20*1024*1024+1));dc_check(sps_derived_cache_source($site,$large['address'],'image')===null,'processor budget unchanged');
// The single read-only opener is reused across both projections.
$read=cms_db_read_existing($site);
dc_check($read===cms_media_read_existing($site)&&$read===cms_store_db($site),'shared read-only connection');
dc_check((int)$read->query('PRAGMA query_only')->fetchColumn()===1,'query-only flag');
try {$read->exec('UPDATE core_records SET revision=revision WHERE 0');throw new LogicException('Read-only connection accepted write.');}
catch(PDOException $e){dc_check(true,'read-only write rejected');}
echo "PASS: $n shared derivative source, path, processor, read-only opening and invalidation checks.\n";
