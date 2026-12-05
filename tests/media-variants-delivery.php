<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/storage/media-http.php';
require_once dirname(__DIR__).'/system/core/page-media.php';
require_once __DIR__.'/document-fixture.php';
require __DIR__.'/media-record-fixture.php';
require_once dirname(__DIR__).'/system/core/db.php';
if (!cms_sqlite_supported(cms_sqlite_version())) {echo 'BLOCKED: target PDO_SQLITE required for published-media fixture.'.PHP_EOL;exit(1);}
$site=sys_get_temp_dir().'/sps-variant-delivery-'.bin2hex(random_bytes(8));
define('DR',$site);
mkdir($site.'/data/media/editor/page',0700,true);
function clean_delivery($dir) {foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f) {if($f->isDir()&&!$f->isLink())clean_delivery($f->getPathname());else unlink($f->getPathname());}rmdir($dir);}
$count=0;
function check_delivery($ok,$label) {global $count;if(!$ok)throw new LogicException($label);$count++;}
function delivery($site,$preset,$method='GET',$range=null,$admin=false,$etag=null) {
    $_GET=['variant'=>$preset];$_SERVER['REQUEST_METHOD']=$method;
    unset($_SERVER['HTTP_RANGE'],$_SERVER['HTTP_IF_RANGE'],$_SERVER['HTTP_IF_NONE_MATCH']);
    if ($range!==null) $_SERVER['HTTP_RANGE']=$range;
    if ($etag!==null) $_SERVER['HTTP_IF_NONE_MATCH']=$etag;
    http_response_code(200);ob_start();
    try {sps_serve_media($site,cms_media_url($GLOBALS['fixtureAddress']),$admin);return [http_response_code(),ob_get_contents()];}
    finally {ob_end_clean();}
}
try {
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAACAAAAAQCAIAAAD4YuoOAAAAIElEQVR4nGM0CChgoCVgoqnpoxaMWjBqwagFoxZQCQAAFEoBEPKTgHkAAAAASUVORK5CYII=');
    $webp=base64_decode('UklGRkAAAABXRUJQVlA4IDQAAAAQAwCdASogABAAPm0skkWkIqGYBABABsSxgF2XQABIogAA/vDEC+LYpDcz8Qu9jKdmAAAA');
    $file=$site.'/cache-source.png';file_put_contents($file,$png);
    mkdir($site.'/data/private/core',0700,true);
    $dbPath=$site.'/data/private/core/site.sqlite3';$db=cms_db_connect($dbPath);chmod($dbPath,0600);
    cms_db_initialize($db);
    $asset=fixture_media($db,'editor/page/a.png',$png);$fixtureAddress=$asset['address'];
    $uid=str_repeat('a',32);$record=sps_article_empty();$record['source_html']='<img src="'.cms_media_url($fixtureAddress).'" alt="">';
    $body=json_encode($record,JSON_THROW_ON_ERROR);
    cms_transaction($db,static function(PDO $db) use($uid,$body): void {
        cms_fixture_document_insert($db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,'sample','Sample','Sample',1,1,1,0,1,?)",[$uid,$body]);
        cms_page_media_sync($db,$uid,$body);
    });
    $key=sps_derived_cache_source($site,$fixtureAddress,'image')['key'];
    $dir=sps_derived_cache_dir($site,'image',true);$cache=$dir.'/'.$key.'-thumb.webp';
    check_delivery(delivery($site,'thumb')===[200,$png],'Missing cache falls back to original');
    file_put_contents($cache,$webp);
    check_delivery(sps_image_variant_path($site,$fixtureAddress,'thumb')===$cache,'Valid cached image');
    check_delivery(delivery($site,'thumb')===[200,$webp],'Cached representation served');
    check_delivery(delivery($site,'thumb','HEAD')===[200,''],'HEAD has no body');
    $tag='"'.hash('sha256',$fixtureAddress.':'.hash('sha256',hash('sha256',$png).':'.basename($cache)).':1').'"';
    check_delivery(delivery($site,'thumb','GET',null,false,$tag)===[304,''],'Strong validator weakly matches current ETag');
    check_delivery(delivery($site,'thumb','HEAD',null,false,'W/'.$tag)===[304,''],'Weak HEAD validator');
    check_delivery(delivery($site,'thumb','GET',null,false,'"unrelated"')===[200,$webp],'Unrelated validator gets content');
    check_delivery(delivery($site,'thumb','GET','bytes=0-3')===[206,'RIFF'],'Variant range');
    check_delivery(delivery($site,'thumb','GET','bytes=999-')===[416,''],'Invalid range');
    check_delivery(delivery($site,'invalid')===[200,$png],'Unknown variant is original');
    check_delivery(delivery($site,[])===[200,$png],'Array variant is original');
    cms_query($db,'UPDATE core_pages SET published=0 WHERE uid=?',[$uid]);
    check_delivery(delivery($site,'thumb')===[404,''],'Hidden original cannot be exposed through cache');
    check_delivery(delivery($site,'thumb','GET',null,false,$tag)===[404,''],'Hidden resource cannot return 304');
    check_delivery(delivery($site,'thumb','GET',null,true)===[200,$webp],'Explicit admin preview');
    cms_query($db,'UPDATE core_pages SET published=1 WHERE uid=?',[$uid]);
    file_put_contents($cache,'corrupt');
    check_delivery(delivery($site,'thumb')===[200,$png],'Corrupt cache fallback');
    unlink($cache);symlink($file,$cache);
    check_delivery(delivery($site,'thumb')===[200,$png],'Symlink cache fallback');
    unlink($cache);file_put_contents($cache,$webp);
    // Force a new identity with different bytes and inode, even in the same second.
    cms_transaction($db,static function(PDO $db)use($asset,$png){cms_file_record_write_inside($db,CMS_MEDIA_WORKSPACE,$asset['node_id'],2,1,fixture_media_source($png.'replacement',false),'image/png',strlen($png)+11);cms_file_record_advance_inside($db,CMS_MEDIA_WORKSPACE,$asset['node_id'],1,2);});
    check_delivery(delivery($site,'thumb')===[200,$png.'replacement'],'Changed original invalidates cache');
    cms_query($db,'UPDATE core_content_documents SET body=? WHERE subject=?',[json_encode(sps_article_empty(),JSON_THROW_ON_ERROR),$uid]);
    check_delivery(delivery($site,'thumb')===[404,''],'Unreferenced editorial asset denied');
    echo "PASS: $count media variant delivery checks (CLI handler, not full HTTP).\n";
} finally {clean_delivery($site);}
