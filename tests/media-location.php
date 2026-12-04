<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/storage/media-location.php';
$n=0;
function ml_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function ml_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|RuntimeException|LogicException $e){ml_check(true,'rejected');return;}throw new RuntimeException('Invalid media location accepted.');}
$site=sys_get_temp_dir().'/cms-media-location-'.bin2hex(random_bytes(12));
mkdir($site.'/data/media/folder',0700,true);mkdir($site.'/data/private',0700);
$root=$site.'/data/media';
try {
    file_put_contents($root.'/folder/Отчет 1.txt','content');
    file_put_contents($root.'/a&b.txt','public');file_put_contents($root.'/a:b.txt','admin');file_put_contents($root.'/service.lock','lock');
    ml_check(cms_media_location('folder/new.txt',$site)===$root.'/folder/new.txt','candidate path without creation');
    ml_check(!file_exists($root.'/folder/new.txt')&&cms_media_existing('folder/new.txt',$site)===null,'missing file no side effect');
    ml_check(cms_media_existing('folder/Отчет 1.txt',$site)===$root.'/folder/Отчет 1.txt','Unicode resource');
    ml_check(cms_media_existing('folder',$site)===null,'folder is not a file');
    ml_check(cms_media_existing('folder',$site,'media-public','directory')===$root.'/folder','folder type');
    ml_check(cms_media_existing('folder',$site,'media-admin','any')===$root.'/folder','any kind');
    ml_check(cms_media_existing('folder/Отчет 1.txt',$site,'media-admin','directory')===null,'file is not directory');
    ml_check(cms_media_existing('',$site,'media-admin','directory',true)===$root,'explicit root');
    ml_reject(fn()=>cms_media_location('',$site));
    ml_check(cms_media_relative_path($root.'/folder/Отчет 1.txt',$site)==='folder/Отчет 1.txt','root-relative identity');
    ml_check(cms_media_relative_path($root,$site,true)==='','root identity');
    ml_reject(fn()=>cms_media_relative_path($site.'/data/private/secret',$site));
    ml_reject(fn()=>cms_media_existing('folder',$site,'media-admin','bogus'));
    ml_check(cms_media_existing('a&b.txt',$site)===$root.'/a&b.txt','public name preserved');
    ml_reject(fn()=>cms_media_existing('a&b.txt',$site,'media-admin'));
    ml_check(cms_media_existing('a:b.txt',$site,'media-admin')===$root.'/a:b.txt','administrative name preserved');
    ml_reject(fn()=>cms_media_existing('a:b.txt',$site));
    ml_reject(fn()=>cms_media_existing('service.lock',$site,'media-admin'));
    foreach(['../private/secret','folder/../secret','folder//file','/folder','folder/','folder/.hidden','a%20b.txt',"\xff"] as $ref) ml_reject(fn()=>cms_media_location($ref,$site));
    file_put_contents($site.'/data/private/secret','private');
    symlink($site.'/data/private/secret',$root.'/link.txt');symlink($site.'/data/private',$root.'/link-folder');
    ml_reject(fn()=>cms_media_existing('link.txt',$site));
    ml_reject(fn()=>cms_media_existing('link-folder/secret',$site));
    ml_check(file_get_contents($site.'/data/private/secret')==='private','outside data untouched');
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($site,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e)
        $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir($site);
}
echo "PASS: $n media location and resource boundary checks.\n";
