<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/wysiwyg.php';
function editor_check(bool $ok): void {if (!$ok) throw new LogicException('Editor package check failed.');}
$root=sys_get_temp_dir().'/cms-editors-'.bin2hex(random_bytes(6));
$dir=$root.'/templates/admin/assets/wysiwyg/vendor/jodit';mkdir($dir,0700,true);
register_shutdown_function(static function() use($root) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir($root);
});
editor_check(!cms_wysiwyg_assets('jodit',$root)['ready']);
$m=['id'=>'jodit','version'=>'4.1.0','license'=>'MIT','sha256'=>[]];
foreach(['editor.js','editor.css','LICENSE.txt'] as $name){file_put_contents($dir.'/'.$name,'test '.$name);$m['sha256'][$name]=hash_file('sha256',$dir.'/'.$name);}
file_put_contents($dir.'/package.json',json_encode($m,JSON_THROW_ON_ERROR));
editor_check(cms_wysiwyg_assets('jodit',$root)['ready']);
file_put_contents($dir.'/editor.js','tampered');
editor_check(!cms_wysiwyg_assets('jodit',$root)['ready']);
editor_check(!cms_wysiwyg_assets('suneditor',$root)['ready']);
echo "PASS: optional editor inventory, missing files and tampering.\n";
