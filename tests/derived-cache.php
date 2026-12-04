<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/storage/image-variants.php';
require_once dirname(__DIR__).'/system/storage/pdf-search.php';
$site=sys_get_temp_dir().'/cms-derived-'.bin2hex(random_bytes(12));mkdir($site.'/data/media',0700,true);
register_shutdown_function(static function() use($site) {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($site,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)
        $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir($site);
});
$n=0;function dc_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function dc_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|RuntimeException $e){dc_check(true,'rejected');return;}throw new LogicException('Invalid cache operation accepted.');}
$image=$site.'/data/media/picture.png';$pdf=$site.'/data/media/report.pdf';
file_put_contents($image,'image fixture');file_put_contents($pdf,'PDF fixture');
$i=sps_derived_cache_source($site,'picture.png','image');$p=sps_derived_cache_source($site,'report.pdf','pdf');
dc_check($i!==null&&$p!==null&&$i['key']!==$p['key'],'processor identity separation');
foreach([['image','picture.png',$i,'sps-image-v1'],['pdf','report.pdf',$p,'sps.pdf-text.v1']] as [$processor,$name,$record,$namespace]) {
    $stat=stat($record['path']);$expected=hash('sha256',json_encode([$namespace,$name,$stat['dev'],$stat['ino'],$stat['size'],$stat['mtime'],$stat['ctime']],JSON_THROW_ON_ERROR));
    dc_check($record['key']===$expected,'stable current key');
    dc_check(sps_derived_cache_source($site,$name,$processor)===$record,'stable source metadata');
}
dc_check(sps_derived_cache_source($site,'picture.png','pdf')===null&&sps_derived_cache_source($site,'report.pdf','image')===null,'processor format selection');
dc_check(sps_derived_cache_source($site,'../outside.png','image')===null,'path traversal');
dc_reject(fn()=>sps_derived_cache_source($site,'picture.png','unknown'));
dc_check(!is_dir(sps_derived_cache_dir($site,'image')),'read does not create cache');
sps_derived_cache_dir($site,'image',true);sps_derived_cache_dir($site,'pdf',true);
$ip=sps_derived_cache_file($site,'image',$i,'thumb');$pp=sps_derived_cache_file($site,'pdf',$p);
dc_check(str_ends_with($ip,'-thumb.webp')&&str_ends_with($pp,'.txt')&&dirname($ip)!==dirname($pp),'processor-specific result path');
dc_reject(fn()=>sps_derived_cache_file($site,'image',$i,'../../elsewhere'));
dc_reject(fn()=>sps_derived_cache_file($site,'pdf',['key'=>'../outside']));
file_put_contents($pp,'extracted text');
dc_check(sps_pdf_search_read($site,'report.pdf')==='extracted text','PDF reads common cache');
rename($pdf,$pdf.'.previous');file_put_contents($pdf,'replacement');
dc_check(sps_derived_cache_source($site,'report.pdf','pdf')['key']!==$p['key']&&sps_pdf_search_read($site,'report.pdf')==='','replacement invalidates derivative');
symlink($image,$site.'/data/media/alias.png');dc_reject(fn()=>sps_derived_cache_source($site,'alias.png','image'));
symlink($image,$ip);dc_check(!sps_derived_cache_regular($ip),'symlink result rejected');unlink($ip);
rename($site.'/data/cache/image-variants',$site.'/data/cache/old');symlink($site.'/data/media',$site.'/data/cache/image-variants');
dc_reject(fn()=>sps_derived_cache_dir($site,'image',true));
$empty=$site.'/data/media/empty.pdf';touch($empty);dc_check(sps_derived_cache_source($site,'empty.pdf','pdf')===null,'empty source rejected');
$large=$site.'/data/media/large.png';$f=fopen($large,'wb');ftruncate($f,20*1024*1024+1);fclose($f);dc_check(sps_derived_cache_source($site,'large.png','image')===null,'processor budget unchanged');
echo "PASS: $n shared derivative source, path, processor and invalidation checks.\n";
