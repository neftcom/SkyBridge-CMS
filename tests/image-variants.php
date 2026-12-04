<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/storage/image-variants.php';
$root=sys_get_temp_dir().'/sps-images-'.bin2hex(random_bytes(8));
mkdir($root.'/data/media/news',0700,true);
$count=0;
function check_variant($ok,string $label) {global $count;if (!$ok) throw new LogicException($label);++$count;}
function clean_variant($dir) {foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f) {if($f->isDir()&&!$f->isLink())clean_variant($f->getPathname());else unlink($f->getPathname());}rmdir($dir);}
try {
    check_variant(sps_image_fit(1600,800,720)===[720,360],'Landscape fit');
    check_variant(sps_image_fit(800,1600,720)===[360,720],'Portrait fit');
    check_variant(sps_image_fit(200,100,720)===[200,100],'No upscale');
    check_variant(sps_image_fit(1,8192,320)===[1,320],'Narrow fit');
    check_variant(sps_image_variant_url('/files/news/a.jpg','card')==='/files/news/a.jpg?variant=card','Local URL');
    foreach (['https://example.test/a.jpg','/files/news/a.gif','/files/news/a.pdf','/files/news/a.png?old=1','/templates/a.webp'] as $url)
        check_variant(sps_image_variant_url($url,'card')===$url,'Unchanged original URL');
    $original=$root.'/data/media/news/a.png';
    // A valid one-pixel PNG plus a larger fixture when GD is present.
    file_put_contents($original,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4////fwAJ+wP9KobjigAAAABJRU5ErkJggg=='));
    $before=file_get_contents($original);
    check_variant(sps_image_is_static($original,'image/png'),'Static PNG');
    $source=sps_derived_cache_source($root,'news/a.png','image');
    check_variant($source!==null,'Source identity');
    check_variant(sps_image_variant_path($root,'news/a.png','thumb')===null,'Missing variant fallback');
    check_variant(sps_image_variant_path($root,'news/a.png',[])===null,'Invalid preset fallback');
    $dir=sps_derived_cache_dir($root,'image',true);
    $cache=$dir.'/'.$source['key'].'-thumb.webp';
    file_put_contents($cache,str_repeat('a',strlen($before)));
    check_variant(sps_image_variant_path($root,'news/a.png','thumb')===null,'No larger copy');
    unlink($cache);
    symlink($original,$cache);
    check_variant(sps_image_variant_path($root,'news/a.png','thumb')===null,'Symlink rejected');
    unlink($cache);
    $fake=$root.'/data/media/news/animated.png';
    file_put_contents($fake,"\x89PNG\r\n\x1a\n".pack('N',8).'acTL'.str_repeat("\0",12));
    check_variant(!sps_image_is_static($fake,'image/png'),'APNG not flattened');
    $fakeWebp=$root.'/data/media/news/animated.webp';
    file_put_contents($fakeWebp,'RIFF'.pack('V',22).'WEBPVP8X'.pack('V',10)."\x02".str_repeat("\0",9));
    check_variant(!sps_image_is_static($fakeWebp,'image/webp'),'Animated WebP not flattened');
    check_variant(file_get_contents($original)===$before,'Original preserved');
    if (function_exists('imagewebp') && function_exists('imagepng')) {
        $img=imagecreatetruecolor(1000,500);
        // Deterministic complex input to exercise a smaller WebP.
        for($y=0;$y<500;$y++)for($x=0;$x<1000;$x++)imagesetpixel($img,$x,$y,($x*7919+$y*104729)&0xffffff);
        imagepng($img,$original,0);imagedestroy($img);
        $hash=hash_file('sha256',$original);
        $r=sps_image_prepare($root,'news/a.png');
        check_variant($r['created']>=1,'Generated variants');
        $thumb=sps_image_variant_path($root,'news/a.png','thumb');
        $dimensions=getimagesize($thumb);
        check_variant($dimensions[0]===320&&$dimensions[1]===160&&$dimensions['mime']==='image/webp','Actual WebP dimensions');
        check_variant(hash_file('sha256',$original)===$hash,'Original bytes unchanged');
        check_variant(sps_image_prepare($root,'news/a.png')['created']===0,'Idempotent cache');
        unlink($original);file_put_contents($original,$before);
        check_variant(sps_image_variant_path($root,'news/a.png','thumb')===null,'Replacement invalidates old cache');
    } else {
        check_variant(sps_image_prepare($root,'news/a.png')['state']==='no-gd','No GD fallback');
        echo "SKIP: actual WebP generation requires PHP GD.\n";
    }
    echo "PASS: $count image cache checks.\n";
} finally {clean_variant($root);}
