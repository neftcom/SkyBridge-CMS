<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/module-catalog.php';
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('Package layout check '.($n+1));++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){ck(true);return;}throw new LogicException('Expected package rejection.');}
$p=cms_module_package('sitemap');$files=['modules/sitemap/module.json'=>1,'modules/sitemap/admin.php'=>1,'templates/base-minimal/modules/sitemap/block.php'=>1];
ck(cms_module_zip_manifest_member($files)==='modules/sitemap/module.json');
ck(cms_module_zip_members($files,$p,['admin.php'])===['templates/base-minimal/modules/sitemap','modules/sitemap']);
foreach(['module.json','system/core/db.php','templates/admin/core.php','templates/base-minimal/modules/other/block.php','templates/admin/modules/sitemap/unlisted.php'] as $bad) reject(fn()=>cms_module_zip_members($files+[$bad=>1],$p,['admin.php']));
reject(fn()=>cms_module_zip_manifest_member($files+['modules/other/module.json'=>1]));
reject(fn()=>cms_module_zip_manifest_member(['module.json'=>1]));
reject(fn()=>cms_module_zip_members(array_diff_key($files,['templates/base-minimal/modules/sitemap/block.php'=>1]),$p,['admin.php']));
foreach(['templates/admin/modules/other/file.php','templates/admin/modules/sitemap/../file.php','templates/admin/modules/sitemap/.htaccess','modules/sitemap/file.php'] as $bad) reject(fn()=>cms_module_template_files(array_replace($p,['template_files'=>[$bad]])));
ck(cms_module_template_files(array_replace($p,['template_files'=>['templates/admin/modules/sitemap/panel.php']]))===['templates/admin/modules/sitemap/panel.php']);
ck(cms_module_owned_root('sitemap','templates/admin/modules/sitemap')&&!cms_module_owned_root('sitemap','templates/admin'));
$feeds=cms_module_package('feeds');
ck(cms_module_package_roots($feeds)===['modules/feeds']);
reject(fn()=>cms_module_template_files(array_replace($feeds,['template_files'=>null])));
ck(cms_module_zip_members(['modules/feeds/module.json'=>1,'modules/feeds/rss.php'=>1,'modules/feeds/json.php'=>1],$feeds,['rss.php','json.php'])===['modules/feeds']);
// Isolate the actual multi-root filesystem transaction from SQLite and ZIP I/O.
$source=dirname(__DIR__);$root=sys_get_temp_dir().'/cms-root-package-'.bin2hex(random_bytes(12));
mkdir($root.'/system/core',0700,true);mkdir($root.'/modules',0700);mkdir($root.'/templates/admin',0700,true);mkdir($root.'/packages',0700);
register_shutdown_function(static function() use($root) {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)
        $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir($root);
});
copy($source.'/system/core/module-attach.php',$root.'/system/core/module-attach.php');
foreach(['core/module-zip.php','private-storage.php'] as $name) file_put_contents($root.'/system/'.$name,"<?php\n");
function sps_storage_atomic(string $path,string $value): void {if (file_put_contents($path,$value)!==strlen($value)) throw new RuntimeException('fixture write failed');}
require $root.'/system/core/module-attach.php';
$code='modules/demo';$view='templates/admin/modules/demo';$area=$root.'/packages';
$plan=cms_module_zip_root_plan('demo',[],[$code],$area);
ck(array_keys($plan)===[$code]&&!file_exists($root.'/templates/admin/modules'));
$plan=cms_module_zip_root_plan('demo',[],[$view,$code],$area);
ck(array_keys($plan)===[$view,$code]&&!file_exists($root.'/templates/admin/modules'));
$receipt=['id'=>'demo','transaction'=>bin2hex(random_bytes(16)),'roots'=>$plan];
$job=$area.'/'.$receipt['transaction'];mkdir($job.'/new/'.$view,0700,true);mkdir($job.'/new/'.$code,0700,true);
file_put_contents($job.'/new/'.$code.'/module.json','{}');file_put_contents($job.'/new/'.$view.'/panel.php','fixture');
// Simulate failure after a first root is published, before commit.
sps_storage_atomic($area.'/demo.pending.json',json_encode($receipt,JSON_THROW_ON_ERROR));
cms_module_zip_move($job.'/new/'.$view,$root.'/'.$view);
ck(is_file($root.'/'.$view.'/panel.php')&&cms_module_zip_recover($area,'demo')===null);
ck(!file_exists($root.'/templates/admin/modules')&&!file_exists($root.'/'.$code));
$receipt['transaction']=bin2hex(random_bytes(16));$job=$area.'/'.$receipt['transaction'];mkdir($job.'/new/'.$view,0700,true);mkdir($job.'/new/'.$code,0700,true);
file_put_contents($job.'/new/'.$code.'/module.json','{}');file_put_contents($job.'/new/'.$view.'/panel.php','fixture');
ck(cms_module_zip_switch($area,$receipt)===$receipt&&is_file($root.'/'.$view.'/panel.php')&&is_file($root.'/'.$code.'/module.json'));
mkdir($root.'/templates/admin/modules/other',0700);file_put_contents($root.'/templates/admin/modules/other/panel.php','other');
$remove=['id'=>'demo','transaction'=>bin2hex(random_bytes(16)),'roots'=>cms_module_zip_root_plan('demo',[$view,$code],[],$area)];
mkdir($area.'/'.$remove['transaction'],0700);cms_module_zip_switch($area,$remove);
ck(!file_exists($root.'/'.$view)&&!file_exists($root.'/'.$code)&&is_file($root.'/templates/admin/modules/other/panel.php'));
unlink($root.'/templates/admin/modules/other/panel.php');rmdir($root.'/templates/admin/modules/other');
cms_module_zip_prune_template_parents([$view=>[]]);ck(!file_exists($root.'/templates/admin/modules'));
echo "PASS: $n root module package layout and filesystem transaction checks.\n";
