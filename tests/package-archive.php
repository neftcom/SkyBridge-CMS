<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/vendor-package.php';
$n=0;
function ck(bool $ok): void {global $n;if (!$ok) throw new LogicException('Archive contract check '.($n+1));++$n;}
function reject(callable $fn): void {try {$fn();} catch(InvalidArgumentException $e) {ck(true);return;}throw new LogicException('Invalid package accepted.');}
function record(string $name,int $size=1,int $mode=0,int $encryption=0): array {return compact('name','size','mode','encryption');}
ck(cms_package_archive_inventory([record('vendor/photo/a.js'),record('vendor/photo/',0,0040000),record('vendor/photo/empty',0)])===['vendor/photo/a.js'=>1,'vendor/photo/empty'=>0]);
foreach(['','/file','a//b','a/../b','a/./b','a/.htaccess','a\\b','C:/file',"a/\0b","a/\x7fb",'.env'] as $name)
    reject(fn()=>cms_package_archive_inventory([record($name)]));
foreach([
    [record('a'),record('A')],[record('a/b'),record('A/c')],[record('a/b'),record('A/',0)],
    [record('a/b'),record('a')],[record('a'),record('a/b')],[record('a/',0),record('a')],
    [record('a/',0),record('a/',0)],[record('a',1,0120000)],[record('a',1,0020000)],
    [record('a/',1)],[record('a',-1)],[record('a',1,0,1)]
] as $records) reject(fn()=>cms_package_archive_inventory($records));
$payload=['library/LICENSE'=>'original notice','library/main.js'=>'export {};',
    'adapter/LICENSE'=>'adapter notice','adapter/entry.js'=>'export {};',
    'adapter/skin.css'=>'body{}','sbom.json'=>'{"component":"fixture"}'];
$records=[];
foreach($payload as $path=>$bytes) $records[]=['path'=>$path,'bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)];
$m=['format'=>1,'id'=>'photo','version'=>'1.2.3','upstream_version'=>'5.0.0','upstream_url'=>'https://example.test/photo.zip',
    'upstream_sha256'=>str_repeat('a',64),'core_api'=>1,'license'=>'MIT','license_files'=>['library/LICENSE'],
    'adapter_license'=>'MIT','adapter_license_files'=>['adapter/LICENSE'],'requires'=>[],'php_extensions'=>[],
    'capabilities'=>['media.photo'],'adapter'=>'adapter/entry.js','resources'=>['library/main.js','adapter/skin.css'],
    'sbom'=>'sbom.json','files'=>$records];
$v=cms_vendor_package_manifest($m,'photo');
ck(count($v['inventory'])===count($records)&&$v['inventory']['library/main.js']['sha256']===hash('sha256',$payload['library/main.js']));
$files=['vendor/photo/vendor.json'=>100];
foreach($payload as $name=>$bytes) $files['vendor/photo/'.$name]=strlen($bytes);
ck(cms_vendor_package_members($files,$v)===['vendor/photo/vendor.json','vendor/photo/']);
foreach([
    ['format'=>2],['id'=>'other'],['version'=>'01.2.3'],['core_api'=>2],['upstream_url'=>'http://example.test/'],
    ['upstream_url'=>'https://user@example.test/'],['upstream_sha256'=>'bad'],['license'=>''],
    ['license_files'=>[]],['license_files'=>['adapter/LICENSE']],['license_files'=>['library/missing']],
    ['license_files'=>['library/LICENSE','library/LICENSE']],['adapter_license_files'=>[]],
    ['requires'=>['other-library']],['php_extensions'=>['ext-ssl']],['php_extensions'=>['openssl','openssl']],
    ['capabilities'=>[]],['capabilities'=>['system.exec']],['adapter'=>'library/main.js'],
    ['adapter'=>'adapter/missing.js'],['resources'=>['adapter/LICENSE']],['resources'=>['https://example.test/file.js']],
    ['sbom'=>'missing.json'],['files'=>[...$records,$records[0]]],
    ['files'=>[...$records,['path'=>'system/core/db.php','bytes'=>1,'sha256'=>str_repeat('a',64)]]],
    ['files'=>[...$records,['path'=>'library/.htaccess','bytes'=>1,'sha256'=>str_repeat('a',64)]]],
    ['files'=>[...$records,['path'=>'library/license','bytes'=>1,'sha256'=>str_repeat('a',64)]]],
    ['files'=>array_map(static fn($r)=>$r['path']==='library/LICENSE'?array_replace($r,['bytes'=>0]):$r,$records)]
] as $bad) reject(fn()=>cms_vendor_package_manifest(array_replace($m,$bad),'photo'));
reject(fn()=>cms_vendor_package_manifest($m+['handler'=>'exec'],'photo'));
reject(fn()=>cms_vendor_package_members($files+['system/core/db.php'=>1],$v));
reject(fn()=>cms_vendor_package_members(array_diff_key($files,['vendor/photo/library/LICENSE'=>true]),$v));
reject(fn()=>cms_vendor_package_members(array_replace($files,['vendor/photo/library/main.js'=>1]),$v));
cms_vendor_package_dependencies('package.json',['devDependencies'=>['rollup'=>'4']],[]);
cms_vendor_package_dependencies('composer.json',['require'=>['php'=>'>=8.4','ext-openssl'=>'*'],'suggest'=>['optional/oauth'=>'OAuth']],['openssl']);ck(true);
foreach(['dependencies','peerDependencies','optionalDependencies','bundledDependencies','bundleDependencies'] as $field)
    reject(fn()=>cms_vendor_package_dependencies('package.json',[$field=>['other'=>'1']],[]));
reject(fn()=>cms_vendor_package_dependencies('composer.json',['require'=>['other/library'=>'1']],[]));
reject(fn()=>cms_vendor_package_dependencies('composer.json',['require'=>['ext-openssl'=>'*']],[]));
cms_vendor_archive_budget(['vendor/a.js'=>CMS_VENDOR_MEMBER_LIMIT]);ck(true);
reject(fn()=>cms_vendor_archive_budget(['vendor/a.js'=>CMS_VENDOR_MEMBER_LIMIT+1]));
reject(fn()=>cms_vendor_archive_budget(array_combine(array_map(fn($i)=>'vendor/'.$i.'.js',range(1,5)),array_fill(0,5,CMS_VENDOR_MEMBER_LIMIT))));
reject(fn()=>cms_vendor_archive_budget(array_combine(array_map(fn($i)=>'vendor/'.$i.'.js',range(1,CMS_VENDOR_MEMBER_COUNT+1)),array_fill(0,CMS_VENDOR_MEMBER_COUNT+1,1))));
reject(fn()=>cms_vendor_archive_budget(['vendor/../a.js'=>1]));
foreach(['visualizer.spatial','visualizer.chart','astronomy.ephemeris'] as $cap)
    ck(cms_vendor_package_manifest(array_replace($m,['capabilities'=>[$cap]]),'photo')['capabilities']===[$cap]);
echo "PASS: $n shared archive and autonomous vendor manifest checks.\n";
