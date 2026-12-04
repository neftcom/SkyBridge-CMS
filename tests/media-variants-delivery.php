<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/storage/media-http.php';
$site=sys_get_temp_dir().'/sps-variant-delivery-'.bin2hex(random_bytes(8));
mkdir($site.'/data/media/editor/page',0700,true);mkdir($site.'/data/pages',0700,true);
function clean_delivery($dir) {foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f) {if($f->isDir()&&!$f->isLink())clean_delivery($f->getPathname());else unlink($f->getPathname());}rmdir($dir);}
$count=0;
function check_delivery($ok,$label) {global $count;if(!$ok)throw new LogicException($label);$count++;}
function delivery($site,$preset,$method='GET',$range=null,$admin=false,$etag=null) {
    $_GET=['variant'=>$preset];$_SERVER['REQUEST_METHOD']=$method;
    unset($_SERVER['HTTP_RANGE'],$_SERVER['HTTP_IF_RANGE'],$_SERVER['HTTP_IF_NONE_MATCH']);
    if ($range!==null) $_SERVER['HTTP_RANGE']=$range;
    if ($etag!==null) $_SERVER['HTTP_IF_NONE_MATCH']=$etag;
    http_response_code(200);ob_start();
    try {sps_serve_media($site,'/files/editor/page/a.png',$admin);return [http_response_code(),ob_get_contents()];}
    finally {ob_end_clean();}
}
try {
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAACAAAAAQCAIAAAD4YuoOAAAAIElEQVR4nGM0CChgoCVgoqnpoxaMWjBqwagFoxZQCQAAFEoBEPKTgHkAAAAASUVORK5CYII=');
    $webp=base64_decode('UklGRkAAAABXRUJQVlA4IDQAAAAQAwCdASogABAAPm0skkWkIqGYBABABsSxgF2XQABIogAA/vDEC+LYpDcz8Qu9jKdmAAAA');
    $file=$site.'/data/media/editor/page/a.png';file_put_contents($file,$png);
    file_put_contents($site.'/data/pages/list.dat','["sample"]');
    $cfg=$site.'/data/pages/cfg_sample.dat';$page=$site.'/data/pages/page_sample.dat';
    $visible='Sample<||>Sample<||><||><||>1<||>no/module<||>0<||>def/template<||>1';
    file_put_contents($cfg,$visible);file_put_contents($page,'<img src="/files/editor/page/a.png" alt="">');
    $key=sps_derived_cache_source($site,'editor/page/a.png','image')['key'];
    $dir=sps_derived_cache_dir($site,'image',true);$cache=$dir.'/'.$key.'-thumb.webp';
    check_delivery(delivery($site,'thumb')===[200,$png],'Missing cache falls back to original');
    file_put_contents($cache,$webp);
    check_delivery(sps_image_variant_path($site,'editor/page/a.png','thumb')===$cache,'Valid cached image');
    check_delivery(delivery($site,'thumb')===[200,$webp],'Cached representation served');
    check_delivery(delivery($site,'thumb','HEAD')===[200,''],'HEAD has no body');
    $stat=stat($cache);
    $tag='"'.hash('sha256',implode(':',[$stat['dev'],$stat['ino'],$stat['size'],$stat['mtime'],$stat['ctime'],basename($cache)])).'"';
    check_delivery(delivery($site,'thumb','GET',null,false,$tag)===[304,''],'Strong validator weakly matches current ETag');
    check_delivery(delivery($site,'thumb','HEAD',null,false,'W/'.$tag)===[304,''],'Weak HEAD validator');
    check_delivery(delivery($site,'thumb','GET',null,false,'"unrelated"')===[200,$webp],'Unrelated validator gets content');
    check_delivery(delivery($site,'thumb','GET','bytes=0-3')===[206,'RIFF'],'Variant range');
    check_delivery(delivery($site,'thumb','GET','bytes=999-')===[416,''],'Invalid range');
    check_delivery(delivery($site,'invalid')===[200,$png],'Unknown variant is original');
    check_delivery(delivery($site,[])===[200,$png],'Array variant is original');
    file_put_contents($cfg,$visible.'<||>hidden');
    check_delivery(delivery($site,'thumb')===[404,''],'Hidden original cannot be exposed through cache');
    check_delivery(delivery($site,'thumb','GET',null,false,$tag)===[404,''],'Hidden resource cannot return 304');
    check_delivery(delivery($site,'thumb','GET',null,true)===[200,$webp],'Explicit admin preview');
    file_put_contents($cfg,$visible);
    file_put_contents($cache,'corrupt');
    check_delivery(delivery($site,'thumb')===[200,$png],'Corrupt cache fallback');
    unlink($cache);symlink($file,$cache);
    check_delivery(delivery($site,'thumb')===[200,$png],'Symlink cache fallback');
    unlink($cache);file_put_contents($cache,$webp);
    // Force a new identity with different bytes and inode, even in the same second.
    rename($file,$file.'.old');file_put_contents($file,$png.'replacement');
    check_delivery(delivery($site,'thumb')===[200,$png.'replacement'],'Changed original invalidates cache');
    file_put_contents($page,'Unlinked');
    check_delivery(delivery($site,'thumb')===[404,''],'Unreferenced editorial asset denied');
    echo "PASS: $count media variant delivery checks (CLI handler, not full HTTP).\n";
} finally {clean_delivery($site);}
