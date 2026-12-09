<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/system/core/vendor-catalog-intake.php';
$n=0;
function ck(bool $ok): void {global $n;if(!$ok)throw new LogicException('Catalogue check '.($n+1));++$n;}
function reject(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException $e){ck(true);return;}throw new LogicException('Invalid catalogue accepted');}
require_once dirname(__DIR__).'/system/core/locale.php';
$_GET['lang']='en';
function sps_admin_csrf_input(): string {return '<input name="csrf" value="fixture">';}
$old=getenv('SKYBRIDGE_VENDOR_PINS');$sha=str_repeat('a',64);
$row=['id'=>'phpmailer','title'=>'Fixture','description'=>'Fixture','purpose'=>'Mail','version'=>'1.2.3','file'=>'phpmailer-1.2.3.zip',
    'bytes'=>100,'sha256'=>$sha,'core_api'=>CMS_VENDOR_API,'upstream_version'=>'1.2.3','license'=>'MIT'];
$reader=static function(string $name,int $limit)use($row):string {
    ck($name==='vendor/manifest.json'&&$limit===1048576);
    return json_encode(['format'=>1,'kind'=>'vendor','packages'=>[$row]],JSON_THROW_ON_ERROR);
};
try {
    putenv('SKYBRIDGE_VENDOR_PINS={}');
    ck(cms_vendor_catalog_state($row)==='unpinned');
    reject(fn()=>cms_vendor_catalog_selection('phpmailer','1.2.3',$sha,$reader));
    putenv('SKYBRIDGE_VENDOR_PINS='.json_encode(['phpmailer'=>$sha,'jodit'=>$sha,'cesiumjs'=>$sha]));
    ck(cms_vendor_catalog_state($row)==='ready');
    ck(cms_vendor_catalog_selection('phpmailer','1.2.3',$sha,$reader)===$row);
    foreach([['../phpmailer','1.2.3',$sha],['phpmailer','1.2.4',$sha],['phpmailer','1.2.3',str_repeat('b',64)],['phpmailer',[], $sha],['jodit','1.2.3',$sha],['cesiumjs','1.2.3',$sha]] as $v)
        reject(fn()=>cms_vendor_catalog_selection(...[...$v,$reader]));
    foreach(['file'=>'../evil.zip','bytes'=>CMS_VENDOR_ARCHIVE_LIMIT+1,'core_api'=>999,'id'=>'unregistered','sha256'=>'invalid'] as $key=>$value)
        ck(cms_vendor_catalog_state(array_replace($row,[$key=>$value]))==='unsupported');
    foreach(['jodit','cesiumjs'] as $id)ck(cms_vendor_catalog_state(array_replace($row,['id'=>$id,'file'=>$id.'-1.2.3.zip']))==='unsupported');
    $review=$row+['status'=>'REVIEWED_NOT_QUALIFIED'];
    ck(cms_vendor_catalog_match($row,$review)['sha256']===$sha);
    foreach(['id'=>'other','version'=>'2.0.0','upstream_version'=>'2.0.0','license'=>'GPL','bytes'=>101,'core_api'=>2,'sha256'=>str_repeat('b',64)] as $key=>$value)
        reject(fn()=>cms_vendor_catalog_match($row,array_replace($review,[$key=>$value])));
    // Render a pinned, unpinned and unsupported row without sending requests.
    $packageCatalog=['kind'=>'vendor','state'=>'ready','rows'=>[]];
    foreach(['ready','unpinned','unsupported'] as $state)$packageCatalog['rows'][]=$row+['compatible'=>true,'installed'=>'','url'=>'https://example.test/fixture.zip','prepare_state'=>$state];
    ob_start();require dirname(__DIR__).'/templates/admin/components/package-catalog.php';$html=ob_get_clean();
    ck(substr_count($html,'value="prepare_catalog"')===1&&substr_count($html,'name="csrf"')===1);
    ck(str_contains($html,cms_h(cms_t('up_vendor_prepare_pin')))&&str_contains($html,cms_h(cms_t('up_vendor_prepare_unregistered'))));
    // A transfer with the wrong digest cannot publish a receipt, even before ZIP review.
    $area=sys_get_temp_dir().'/cms-catalog-'.bin2hex(random_bytes(8));mkdir($area,0700);
    try {
        $wrong=array_replace($row,['bytes'=>5]);
        try {cms_vendor_prepare_catalog_archive($area,$wrong,static fn($name,$limit,$write)=>$write('wrong'));throw new LogicException('Invalid download accepted');}
        catch(RuntimeException $e){ck($e->getMessage()==='up_offline');}
        ck(glob($area.'/.download-*')===[]&&cms_vendor_preparation_list($area)['rows']===[]);
    } finally {foreach(glob($area.'/*') as $path)unlink($path);rmdir($area);}
    putenv('SKYBRIDGE_VENDOR_PINS={}');
    reject(fn()=>cms_vendor_catalog_match($row,$review));
} finally {putenv($old===false?'SKYBRIDGE_VENDOR_PINS':'SKYBRIDGE_VENDOR_PINS='.$old);}
echo "PASS: $n catalogue selection, registry, API, pin and metadata checks.\n";
