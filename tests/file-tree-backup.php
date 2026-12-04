<?php
if (PHP_SAPI!=='cli') exit;
define('DR',sys_get_temp_dir().'/cms-tree-backup-'.bin2hex(random_bytes(12)));
require_once dirname(__DIR__).'/system/content-backup.php';
require_once dirname(__DIR__).'/system/storage/media-usage.php';
$n=0;
function tb_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function tb_reject(callable $fn): void {try {$fn();}catch(RuntimeException|InvalidArgumentException $e){tb_check(true,'rejected');return;}throw new LogicException('Invalid backup or selection accepted.');}
function tb_list(iterable $iter): array {$out=iterator_to_array($iter,false);sort($out,SORT_STRING);return $out;}
mkdir(DR.'/data/media/folder/empty',0700,true);mkdir(DR.'/data/media/folder/.service');mkdir(DR.'/data/media/folder/work.lock');
mkdir(DR.'/data/media/news');mkdir(DR.'/data/private/media-trash/item',0700,true);
try {
    $dir=DR.'/data/media/folder';file_put_contents($dir.'/a.txt','abc');file_put_contents($dir.'/picture.PNG','image');
    file_put_contents($dir.'/.service/secret','hidden');file_put_contents($dir.'/work.lock/secret','hidden');
    file_put_contents(DR.'/data/private/media-trash/item/payload','deleted');
    $expected=['data/media/','data/media/folder/','data/media/folder/a.txt','data/media/folder/empty/','data/media/folder/picture.PNG','data/media/news/'];
    sort($expected,SORT_STRING);tb_check(tb_list(sps_backup_walk('data/media'))===$expected,'archive hierarchy and service exclusion');
    tb_check(tb_list(sps_backup_walk('data/media/missing'))===[],'optional absent area');
    tb_check(tb_list(sps_backup_walk('data/media/folder/a.txt'))===['data/media/folder/a.txt'],'single archive file');
    $images=tb_list(sps_backup_files(['images']));$files=tb_list(sps_backup_files(['files']));$trash=tb_list(sps_backup_files(['trash']));
    tb_check(in_array('data/media/folder/picture.PNG',$images,true)&&!in_array('data/media/folder/a.txt',$images,true),'image selection');
    tb_check(in_array('data/media/folder/a.txt',$files,true)&&!in_array('data/media/folder/picture.PNG',$files,true),'nonimage selection');
    tb_check(in_array('data/private/media-trash/item/payload',$trash,true)&&!in_array('data/media/folder/a.txt',$trash,true),'trash independently selected');
    tb_reject(fn()=>tb_list(sps_backup_walk('../data/media')));
    tb_reject(fn()=>sps_usage_assert_movable(DR,[$dir,$dir.'/a.txt']));
    tb_reject(fn()=>sps_usage_assert_movable(DR,[$dir.'/a.txt',$dir.'/a.txt']));
    tb_reject(fn()=>sps_usage_assert_movable(DR,[DR.'/data/media/news']));
    unlink($dir.'/.service/secret');unlink($dir.'/work.lock/secret');
    tb_reject(fn()=>sps_usage_assert_movable(DR,[$dir]));
    rmdir($dir.'/.service');
    tb_reject(fn()=>sps_usage_assert_movable(DR,[$dir]));
    rmdir($dir.'/work.lock');
    $inventory=sps_usage_inventory(DR);tb_check(array_keys($inventory)===['folder/a.txt','folder/picture.PNG'],'inventory uses shared traversal');
    tb_check($inventory['folder/a.txt']['bytes']===3,'inventory bytes');
    symlink(DR.'/data/private/media-trash/item/payload',$dir.'/link.txt');
    tb_reject(fn()=>tb_list(sps_backup_walk('data/media')));
    tb_reject(fn()=>sps_usage_inventory(DR));
    tb_reject(fn()=>sps_usage_assert_movable(DR,[$dir]));
    unlink($dir.'/link.txt');
    symlink(DR.'/data/private',$dir.'/.ignored');
    tb_check(tb_list(sps_backup_walk('data/media'))===$expected,'excluded service link never followed');
    unlink($dir.'/.ignored');
    $in=cms_file_open_regular($dir.'/a.txt');$out=cms_file_stream_temp();
    try {sps_backup_copy_checked($in,$out,3,hash('sha256','abc'));rewind($out);tb_check(stream_get_contents($out)==='abc','backup bytes');}
    finally {fclose($in);fclose($out);}
    sps_backup_verify_restored_file($dir.'/a.txt',3,hash('sha256','abc'));tb_check(true,'restored file checked');
    tb_reject(fn()=>sps_backup_verify_restored_file($dir.'/a.txt',2,hash('sha256','ab')));
    tb_reject(fn()=>sps_backup_verify_restored_file($dir.'/a.txt',3,hash('sha256','bad')));
    tb_check(file_get_contents($dir.'/a.txt')==='abc'&&file_get_contents(DR.'/data/private/media-trash/item/payload')==='deleted','refused operations preserve bytes');
} finally {sps_backup_remove_tree(DR);}
echo "PASS: $n shared backup traversal, media selection and integrity checks.\n";
