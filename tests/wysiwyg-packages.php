<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/wysiwyg.php';
require dirname(__DIR__).'/system/core/vendor-apps.php';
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
// Only real vendor packages and reviewed external adapters belong here.
$library=$root.'/vendor/library-fixture';mkdir($library,0700);
file_put_contents($library.'/package.json','{"version":"1.0.0"}');
mkdir($root.'/vendor/native',0700);
$external=['rows'=>[cms_wysiwyg_assets('jodit',$root)+['enabled'=>true,'approved'=>true],
    cms_wysiwyg_assets('suneditor',$root)+['enabled'=>false,'approved'=>false]]];
mkdir($root.'/vendor/astronomy-php',0700);
mkdir($root.'/vendor/cesiumjs',0700);
$vendors=array_column(cms_vendor_apps($external,$root.'/vendor'),null,'id');
editor_check(count($vendors)===12&&isset($vendors['jodit'],$vendors['suneditor'],$vendors['glightbox'],$vendors['phpmailer'],$vendors['video.js'],$vendors['photoswipe'],$vendors['highlight.js'],$vendors['sortablejs'],$vendors['astronomy-php'],$vendors['cesiumjs'],$vendors['threejs'],$vendors['echarts']));
editor_check($vendors['jodit']['target']==='4.x'&&$vendors['jodit']['version']==='4.21.0'&&$vendors['jodit']['qualified_version']==='');
editor_check($vendors['video.js']['target']==='10.x'&&$vendors['video.js']['state']==='admin_vendor_candidate'&&$vendors['video.js']['adapter']===null);
editor_check($vendors['jodit']['adapter']==='editor'&&$vendors['jodit']['state']==='editor_ready');
editor_check($vendors['suneditor']['state']==='editor_missing');
editor_check(!isset($vendors['library-fixture'])&&!isset($vendors['native']));
editor_check($vendors['astronomy-php']['consumers']===['block:astronomy']&&$vendors['cesiumjs']['consumers']===['core:visualizer','module:veda']);
editor_check($vendors['jodit']['consumers']===['core:wysiwyg']);
editor_check(cms_vendor_inventory($external,$root.'/vendor')['unregistered']===['library-fixture','native']);
editor_check($vendors['glightbox']['adapter']===null&&$vendors['glightbox']['state']==='admin_vendor_candidate');
editor_check(count(cms_vendor_apps(['rows'=>[]],$root.'/absent'))===12);
mkdir($root.'/vendor/phpmailer');file_put_contents($root.'/vendor/phpmailer/composer.json','{"version":"7.0.0"}');
$detected=array_column(cms_vendor_apps($external,$root.'/vendor'),null,'id');
editor_check($detected['phpmailer']['version']==='7.0.0'&&$detected['phpmailer']['qualified_version']===''&&$detected['phpmailer']['adapter']===null);
echo "PASS: external-only vendor inventory, optional editor files and tampering.\n";
