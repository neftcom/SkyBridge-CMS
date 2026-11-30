<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/wysiwyg.php';
function editor_check(bool $ok): void {if (!$ok) throw new LogicException('Editor package check failed.');}
$root=sys_get_temp_dir().'/cms-editors-'.bin2hex(random_bytes(6));
$dir=$root.'/vendor/jodit';mkdir($dir.'/es2021',0700,true);
register_shutdown_function(static function() use($root) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir($root);
});
editor_check(!cms_wysiwyg_assets('jodit',$root)['ready']);
$m=['name'=>'jodit','version'=>'4.21.0','license'=>'MIT'];
foreach(['es2021/jodit.min.js','es2021/jodit.min.css','LICENSE'] as $name) file_put_contents($dir.'/'.$name,'test '.$name);
file_put_contents($dir.'/package.json',json_encode($m,JSON_THROW_ON_ERROR));
$a=cms_wysiwyg_assets('jodit',$root);
editor_check($a['ready']&&$a['directory']==='vendor/jodit'&&cms_wysiwyg_fingerprint_matches($a,$a['fingerprint']));
file_put_contents($dir.'/es2021/jodit.min.js','tampered');
editor_check(!cms_wysiwyg_fingerprint_matches(cms_wysiwyg_assets('jodit',$root),$a['fingerprint']));
$other=$root.'/vendor/suneditor';mkdir($other.'/dist',0700,true);
file_put_contents($other.'/package.json',json_encode(['name'=>'suneditor','version'=>'3.4.3','license'=>'MIT']));
foreach(['dist/suneditor.min.js','dist/suneditor.min.css','LICENSE'] as $name) file_put_contents($other.'/'.$name,'test '.$name);
editor_check(cms_wysiwyg_assets('suneditor',$root)['ready']);
unlink($other.'/dist/suneditor.min.css');
editor_check(!cms_wysiwyg_assets('suneditor',$root)['ready']);
echo "PASS: optional editor inventory, missing files and tampering.\n";
