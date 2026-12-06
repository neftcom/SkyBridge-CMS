<?php
if(PHP_SAPI!=='cli')exit;
$source=dirname(__DIR__);$root=sys_get_temp_dir().'/cms-admin-files-'.bin2hex(random_bytes(6));
define('DR',$root);mkdir(DR.'/data/media/folder',0700,true);symlink($source.'/templates',DR.'/templates');
register_shutdown_function(static function() use($root){$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $e)$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());rmdir($root);});
require $source.'/system/media-admin.php';require $source.'/templates/admin/components/icons.php';require $source.'/system/core/runtime-utilities.php';
function sps_admin_csrf_input(): string{return '<input type="hidden" name="csrf" value="fixture">';}
function cms_file_upload_enabled_for_request(): bool{return false;}
require_once __DIR__.'/media-record-fixture.php';
$db=fixture_media_database(DR);
for($i=0;$i<9;++$i)fixture_media($db,'folder/document-with-a-long-name-'.$i.'.txt','example');
$dir=DR.'/data/media/folder';$status='admin';$act='index';$file=null;$h='cms_h';$failed=false;$savedText=null;
$_GET=['lang'=>'de','q'=>'document','size'=>'8','type'=>'documents','order'=>'name','page'=>'1'];
require $source.'/system/core/file_manager/admin-panel.php';
