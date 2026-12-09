<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/vendor-catalog-intake.php';
require dirname(__DIR__).'/system/core/vendor-deployed.php';
require dirname(__DIR__).'/system/core/vendor-apps.php';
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
    try {$fn();}catch(InvalidArgumentException|RuntimeException|JsonException|DomainException $e){ck(true);return;}
    throw new LogicException('Invalid vendor ZIP accepted.');
}
function fixture_zip(string $root,string $case,string $id='mail-fixture',string $version='1.0.0',string $upstream='1.0.0'): string {
    $payload=['library/LICENSE'=>'original license fixture','library/src.php'=>'<?php throw new LogicException("library executed");',
        'library/composer.json'=>'{"name":"fixture/mail","require":{"php":">=8.4","ext-hash":"*"}}',
        'adapter/LICENSE'=>'adapter license fixture','adapter/entry.php'=>'<?php throw new LogicException("adapter executed");',
        'sbom.json'=>'{"component":"fixture"}'];
    if ($case==='dependency') $payload['library/composer.json']='{"name":"fixture/mail","require":{"other/library":"1"}}';
    $extensions=['hash'];
    if($case==='operator-missing-extension') {
        $extensions[]='cms_fixture_missing_extension';
        $payload['library/composer.json']='{"name":"fixture/mail","require":{"ext-hash":"*","ext-cms_fixture_missing_extension":"*"}}';
    }
    $files=[];
    foreach($payload as $path=>$bytes) $files[]=['path'=>$path,'bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)];
    $m=['format'=>1,'id'=>$id,'version'=>$version,'upstream_version'=>$upstream,'upstream_url'=>'https://example.test/original.zip',
        'upstream_sha256'=>str_repeat('a',64),'core_api'=>1,'license'=>'MIT','license_files'=>['library/LICENSE'],
        'adapter_license'=>'MIT','adapter_license_files'=>['adapter/LICENSE'],'requires'=>[],'php_extensions'=>$extensions,
        'capabilities'=>[$id==='astronomy-php'?'astronomy.ephemeris':'mail.transport'],'adapter'=>'adapter/entry.php','resources'=>[],'sbom'=>'sbom.json','files'=>$files];
    if ($case==='tampered') $payload['library/src.php']=str_replace('library','changed',$payload['library/src.php']);
    if ($case==='missing') unset($payload['library/LICENSE']);
    if ($case==='extra') $payload['library/extra.php']='<?php';
    if ($case==='unlisted-dependency') $m['requires']=['extra'];
    if ($case==='wrong-license') $m['license_files']=['library/missing'];
    $path=$root.'/'.$case.'.zip';$zip=new ZipArchive();
    if ($zip->open($path,ZipArchive::CREATE|ZipArchive::EXCL)!==true) throw new RuntimeException('Fixture creation failed.');
    $prefix='vendor/'.$id.'/';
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
ck($review['php_extensions']===['hash']&&$review['capabilities']===['mail.transport']);
$stage=$root.'/stage';mkdir($stage,0700);
cms_package_zip_unpack($path,$review['files'],$stage);
ck(is_file($stage.'/vendor/mail-fixture/library/LICENSE')&&str_contains(file_get_contents($stage.'/vendor/mail-fixture/adapter/entry.php'),'adapter executed'));
$other=$root.'/other';mkdir($other,0700);
reject(fn()=>cms_package_zip_unpack($path,array_diff_key($review['files'],['vendor/mail-fixture/library/LICENSE'=>true]),$other));
ck(scandir($other)===['.','..']);
foreach(['tampered','missing','extra','unlisted-dependency','wrong-license','dependency','escape','case','symlink'] as $case) {
    $bad=fixture_zip($root,$case);reject(fn()=>cms_vendor_zip_review($bad));
}
ck(cms_vendor_preparation_offer($review)===null);
$area=$root.'/private-vendors';mkdir($area,0700);
$originalPins=getenv('SKYBRIDGE_VENDOR_PINS');
try {
    $registered=fixture_zip($root,'registered','phpmailer');
    $offer=cms_vendor_preparation_offer(cms_vendor_zip_review($registered));
    ck(is_array($offer));
    putenv('SKYBRIDGE_VENDOR_PINS={}');
    reject(fn()=>cms_vendor_prepare_archive($area,$registered,$offer));
    putenv('SKYBRIDGE_VENDOR_PINS='.json_encode(['phpmailer'=>$offer['sha256']],JSON_THROW_ON_ERROR));
    $receipt=cms_vendor_prepare_archive($area,$registered,$offer);
    ck($receipt['status']==='PREPARED_NOT_INSTALLED');
    ck(hash_file('sha256',$area.'/phpmailer/package.zip')===$offer['sha256']);
    ck(scandir($area.'/phpmailer')===['.','..','package.zip','prepared.json']);
    ck(cms_vendor_prepare_archive($area,$registered,$offer)===$receipt);
    ck(cms_vendor_preparation_list($area)['rows']===['phpmailer'=>$receipt]);
    $next=fixture_zip($root,'registered-next','phpmailer','1.0.1');
    $nextOffer=cms_vendor_preparation_offer(cms_vendor_zip_review($next));
    putenv('SKYBRIDGE_VENDOR_PINS='.json_encode(['phpmailer'=>$nextOffer['sha256']],JSON_THROW_ON_ERROR));
    reject(fn()=>cms_vendor_prepare_archive($area,$next,$nextOffer));
    reject(fn()=>cms_vendor_prepare_discard($area,'phpmailer',$nextOffer['sha256']));
    ck(cms_vendor_preparation_read($area,'phpmailer')===$receipt);
    cms_vendor_prepare_discard($area,'phpmailer',$offer['sha256']);
    ck(cms_vendor_preparation_list($area)['rows']===[]);
    ck(cms_vendor_prepare_archive($area,$next,$nextOffer)['version']==='1.0.1');
    cms_vendor_prepare_discard($area,'phpmailer',$nextOffer['sha256']);
    $row=cms_vendor_zip_review($next)+['file'=>'phpmailer-1.0.1.zip'];
    $fetch=static function(string $name,int $limit,callable $write)use($next):void {
        $raw=file_get_contents($next);
        ck($name==='vendor/phpmailer-1.0.1.zip'&&$limit===strlen($raw));
        foreach(str_split($raw,31) as $chunk)$write($chunk);
    };
    reject(fn()=>cms_vendor_prepare_catalog_archive($area,array_replace($row,['license'=>'Other']),$fetch));
    ck(cms_vendor_preparation_list($area)['rows']===[]);
    reject(fn()=>cms_vendor_prepare_catalog_archive($area,$row,static fn($name,$limit,$write)=>$write('wrong archive')));
    ck(cms_vendor_preparation_list($area)['rows']===[]&&glob($area.'/.download-*')===[]);
    $catalogReceipt=cms_vendor_prepare_catalog_archive($area,$row,$fetch);
    ck($catalogReceipt===$nextOffer+['status'=>'PREPARED_NOT_INSTALLED']);
    ck(cms_vendor_prepare_catalog_archive($area,$row,$fetch)===$catalogReceipt);
    ck(glob($area.'/.download-*')===[]);
} finally {putenv($originalPins===false?'SKYBRIDGE_VENDOR_PINS':'SKYBRIDGE_VENDOR_PINS='.$originalPins);}
// The same operator stage verifies real ZIP bytes, current registry,
// compatibility, a strictly newer managed version and the complete tree.
$live=$root.'/live-site';mkdir($live.'/vendor',0700,true);
$stage=$root.'/operator-stage';mkdir($stage,0700);
$missing=fixture_zip($root,'operator-missing-extension','phpmailer');
$missingStage=$root.'/operator-missing-stage';mkdir($missingStage,0700);
ck(!extension_loaded('cms_fixture_missing_extension'));
reject(fn()=>cms_vendor_stage_archive($missing,hash_file('sha256',$missing),$missingStage,$live));
ck(!file_exists($live.'/vendor/phpmailer'));
$archive=fixture_zip($root,'operator-first','phpmailer');
$sha=hash_file('sha256',$archive);
reject(fn()=>cms_vendor_stage_archive($archive,str_repeat('0',64),$stage,$live));
ck(scandir($stage)===['.','..']);
$plan=cms_vendor_stage_archive($archive,$sha,$stage,$live);
ck($plan['previous']===null&&$plan['prepared']['sha256']===$sha&&$plan['kind']==='candidate');
ck(!file_exists($live.'/vendor/phpmailer'));
rename($stage.'/vendor/phpmailer',$live.'/vendor/phpmailer');
$installed=cms_vendor_switch_previous($live,'phpmailer');
ck($installed['version']==='1.0.0'&&$installed['status']==='COMPATIBLE_NOT_ACTIVATED');
$rows=array_column(cms_vendor_inventory(['rows'=>[]],$live.'/vendor','20261209010')['rows'],null,'id');
ck($rows['phpmailer']['version']==='1.0.0'&&$rows['phpmailer']['state']==='admin_vendor_no_adapter');
$nextStage=$root.'/operator-next';mkdir($nextStage,0700);
$next=fixture_zip($root,'operator-second','phpmailer','1.0.1');
$plan=cms_vendor_stage_archive($next,hash_file('sha256',$next),$nextStage,$live);
ck($plan['previous']===$installed&&$plan['version']==='1.0.1');
$equalStage=$root.'/operator-equal';mkdir($equalStage,0700);
reject(fn()=>cms_vendor_stage_archive($archive,$sha,$equalStage,$live));
$path=$live.'/vendor/phpmailer/library/src.php';$saved=file_get_contents($path);
file_put_contents($path,'changed');
ck(cms_vendor_deployed_summary($live.'/vendor/phpmailer','phpmailer')['status']==='package-integrity');
reject(fn()=>cms_vendor_switch_previous($live,'phpmailer'));
file_put_contents($path,$saved);
file_put_contents($live.'/vendor/phpmailer/extra.php','extra');
reject(fn()=>cms_vendor_switch_previous($live,'phpmailer'));
unlink($live.'/vendor/phpmailer/extra.php');
ck(cms_vendor_switch_previous($live,'phpmailer')===$installed);
$browser=fixture_zip($root,'operator-browser','cesiumjs','1.148.1','1.148.1');
$browserStage=$root.'/operator-browser-stage';mkdir($browserStage,0700);
reject(fn()=>cms_vendor_stage_archive($browser,hash_file('sha256',$browser),$browserStage,$live));
ck(!file_exists($live.'/vendor/cesiumjs'));
$editor=fixture_zip($root,'operator-editor','jodit','4.21.0','4.21.0');
$editorStage=$root.'/operator-editor-stage';mkdir($editorStage,0700);
reject(fn()=>cms_vendor_stage_archive($editor,hash_file('sha256',$editor),$editorStage,$live));
ck(!file_exists($live.'/vendor/jodit'));
// A pinned PHP tree is accepted only when its library bytes and upstream
// version match the installed consumer contract. No provider is included.
$astro=fixture_zip($root,'operator-astro','astronomy-php','1.0.0','1.0.4');
$astroStage=$root.'/operator-astro-stage';mkdir($astroStage,0700);
$pin=$live.'/system/core/service-blocks/astronomy/provider-pin.json';
mkdir(dirname($pin),0700,true);
$zip=new ZipArchive();ck($zip->open($astro,ZipArchive::RDONLY)===true);
$files=[];
foreach(['LICENSE','src.php','composer.json'] as $member) {
    $data=$zip->getFromName('vendor/astronomy-php/library/'.$member);
    $files[]=['path'=>$member,'bytes'=>strlen($data),'git_blob_sha1'=>sha1('blob '.strlen($data)."\0".$data)];
}
$zip->close();
file_put_contents($pin,json_encode(['format'=>1,'version'=>'1.0.4','files'=>$files],JSON_THROW_ON_ERROR));
$plan=cms_vendor_stage_archive($astro,hash_file('sha256',$astro),$astroStage,$live);
ck($plan['kind']==='php-tree'&&$plan['upstream_version']==='1.0.4');
$astroRoot=$astroStage.'/vendor/astronomy-php';
mkdir($live.'/vendor/astronomy-php',0700);
rename($astroRoot.'/library',$live.'/vendor/astronomy-php/library');
ck(cms_vendor_switch_previous($live,'astronomy-php')['status']==='PINNED_LEGACY');
file_put_contents($live.'/vendor/astronomy-php/library/src.php','tampered');
reject(fn()=>cms_vendor_switch_previous($live,'astronomy-php'));
echo "PASS: $n native vendor ZIP, preparation and deployment compatibility checks.\n";
