<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/vendor-package.php';
if (!class_exists('ZipArchive')) throw new RuntimeException('Native ZipArchive required.');
$root=sys_get_temp_dir().'/cms-vendor-zip-'.bin2hex(random_bytes(10));mkdir($root,0700);
register_shutdown_function(static function() use($root) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir($root);
});
$n=0;
function ck(bool $ok): void {global $n;if (!$ok) throw new LogicException('Vendor ZIP check '.($n+1));++$n;}
function reject(callable $fn): void {
    try {$fn();}catch(InvalidArgumentException|RuntimeException|JsonException $e){ck(true);return;}
    throw new LogicException('Invalid vendor ZIP accepted.');
}
function fixture_zip(string $root,string $case): string {
    $payload=['library/LICENSE'=>'original license fixture','library/src.php'=>'<?php throw new LogicException("library executed");',
        'library/composer.json'=>'{"name":"fixture/mail","require":{"php":">=8.4","ext-openssl":"*"}}',
        'adapter/LICENSE'=>'adapter license fixture','adapter/entry.php'=>'<?php throw new LogicException("adapter executed");',
        'sbom.json'=>'{"component":"fixture"}'];
    if ($case==='dependency') $payload['library/composer.json']='{"name":"fixture/mail","require":{"other/library":"1"}}';
    $files=[];
    foreach($payload as $path=>$bytes) $files[]=['path'=>$path,'bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)];
    $m=['format'=>1,'id'=>'mail-fixture','version'=>'1.0.0','upstream_version'=>'1.0.0','upstream_url'=>'https://example.test/original.zip',
        'upstream_sha256'=>str_repeat('a',64),'core_api'=>1,'license'=>'MIT','license_files'=>['library/LICENSE'],
        'adapter_license'=>'MIT','adapter_license_files'=>['adapter/LICENSE'],'requires'=>[],'php_extensions'=>['openssl'],
        'capabilities'=>['mail.transport'],'adapter'=>'adapter/entry.php','resources'=>[],'sbom'=>'sbom.json','files'=>$files];
    if ($case==='tampered') $payload['library/src.php']=str_replace('library','changed',$payload['library/src.php']);
    if ($case==='missing') unset($payload['library/LICENSE']);
    if ($case==='extra') $payload['library/extra.php']='<?php';
    if ($case==='unlisted-dependency') $m['requires']=['extra'];
    if ($case==='wrong-license') $m['license_files']=['library/missing'];
    $path=$root.'/'.$case.'.zip';$zip=new ZipArchive();
    if ($zip->open($path,ZipArchive::CREATE|ZipArchive::EXCL)!==true) throw new RuntimeException('Fixture creation failed.');
    $prefix='vendor/mail-fixture/';
    $zip->addFromString($prefix.'vendor.json',json_encode($m,JSON_THROW_ON_ERROR));
    foreach($payload as $name=>$bytes) $zip->addFromString($prefix.$name,$bytes);
    if ($case==='escape') $zip->addFromString('system/core/db.php','<?php');
    if ($case==='case') $zip->addFromString('vendor/mail-fixture/Library/extra.php','<?php');
    if ($case==='symlink') {
        $zip->setExternalAttributesName($prefix.'library/src.php',ZipArchive::OPSYS_UNIX,0120777<<16);
    }
    if (!$zip->close()) throw new RuntimeException('Fixture close failed.');
    return $path;
}
$path=fixture_zip($root,'good');$review=cms_vendor_zip_review($path);
ck($review['status']==='REVIEWED_NOT_QUALIFIED'&&$review['sha256']===hash_file('sha256',$path)&&$review['roots']===['vendor/mail-fixture']);
ck($review['php_extensions']===['openssl']&&$review['capabilities']===['mail.transport']);
$stage=$root.'/stage';mkdir($stage,0700);
cms_package_zip_unpack($path,$review['files'],$stage);
ck(is_file($stage.'/vendor/mail-fixture/library/LICENSE')&&str_contains(file_get_contents($stage.'/vendor/mail-fixture/adapter/entry.php'),'adapter executed'));
$other=$root.'/other';mkdir($other,0700);
reject(fn()=>cms_package_zip_unpack($path,array_diff_key($review['files'],['vendor/mail-fixture/library/LICENSE'=>true]),$other));
ck(scandir($other)===['.','..']);
foreach(['tampered','missing','extra','unlisted-dependency','wrong-license','dependency','escape','case','symlink'] as $case) {
    $bad=fixture_zip($root,$case);reject(fn()=>cms_vendor_zip_review($bad));
}
echo "PASS: $n native vendor ZIP review, tamper rejection and shared staging checks.\n";
