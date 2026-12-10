<?php
// SPDX-License-Identifier: MIT
// Read-only fixtures, no vendor execution, web service or database.
if(PHP_SAPI!=='cli')exit(2);
require dirname(__DIR__).'/system/core/vendor-apps.php';
$n=0;
function ck(bool $ok,string $label): void {global $n;if(!$ok)throw new LogicException($label);++$n;}
function rejected(callable $fn): bool {try{$fn();}catch(InvalidArgumentException $e){return true;}return false;}
$r=cms_vendor_registry();$set=cms_vendor_browser_set('spatial-renderers');$pins=cms_vendor_browser_pins('spatial-renderers');
ck(count($r['vendors'])===12,'One registry of known vendors');
ck($r['vendors']['jodit']['consumers']===['core:wysiwyg'],'Core consumer');
foreach (array_keys($set['vendors']) as $vendor) ck($r['vendors'][$vendor]['consumers']===['core:visualizer','module:veda'],'Shared visualizer consumer');
ck($r['vendors']['astronomy-php']['consumers']===['block:astronomy'],'Block consumer');
ck(array_keys($pins)===['cesiumjs','threejs','echarts'],'Stable browser receipt pins');
$bad=$r;$bad['vendors']['cesiumjs']['consumers'][]='module:veda';
ck(rejected(fn()=>cms_vendor_registry_parse($bad)),'Duplicate consumer rejected');
$bad=$r;$bad['browser_sets']['spatial-renderers']['vendors'][]='jodit';
ck(rejected(fn()=>cms_vendor_registry_parse($bad)),'Unrelated browser vendor rejected');
$bad=$r;$bad['browser_sets']['spatial-renderers']['directory']='modules/../assets';
ck(rejected(fn()=>cms_vendor_registry_parse($bad)),'Unsafe staging directory rejected');
$bad=$r;$bad['browser_sets']['spatial-renderers']['directory']='modules/veda/assets';
ck(rejected(fn()=>cms_vendor_registry_parse($bad)),'Legacy consumer-owned staging refused');
$bad=$r;$bad['browser_sets']['spatial-renderers']['directory']='vendor/threejs/assets';
ck(rejected(fn()=>cms_vendor_registry_parse($bad)),'Vendor identity cannot be used as set directory');
$root=sys_get_temp_dir().'/cms-registry-'.bin2hex(random_bytes(6));mkdir($root,0700);
$base=$root.'/'.$set['directory'];$build='20261209008';
$previous=getenv($set['admission_env']);putenv($set['admission_env']);
try {
    $report=fn()=>cms_vendor_browser_report($root,'spatial-renderers',$build);
    ck($report()['status']==='receipt-missing'&&$report()['versions']===[],'Missing assets not installed');
    mkdir($root.'/modules/veda/assets',0700,true);
    file_put_contents($root.'/modules/veda/assets/receipt.json','{}');
    ck($report()['status']==='receipt-missing','Legacy location never supplies the new registry set');
    mkdir($base,0700,true);$files=[];
    foreach($set['vendors'] as $vendor=>$spec)foreach($spec['required'] as $member) {
        $name=$vendor.'/'.$member;$path=$base.'/'.$name;
        if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);
        $bytes='fixture '.$name;file_put_contents($path,$bytes);
        $files[]=['path'=>$name,'bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)];
    }
    file_put_contents($base.'/.htaccess',cms_vendor_browser_access_policy());
    $receipt=['format'=>1,'build'=>'20261209007','pins'=>$pins,'files'=>$files];
    $write=static function(array $r)use($base):void {file_put_contents($base.'/receipt.json',json_encode($r,JSON_THROW_ON_ERROR));};
    $write($receipt);
    ck($report()['status']==='receipt-build-mismatch'&&count($report()['versions'])===3&&!$report()['admitted'],'Old receipt retains observed versions, no admission');
    $receipt['build']=$build;$write($receipt);
    ck($report()['status']==='ready'&&!$report()['admitted'],'Receipt alone does not grant execution');
    putenv($set['admission_env'].'=20261209007');
    ck(!$report()['admitted'],'Old operator admission does not carry forward');
    putenv($set['admission_env'].'='.$build);
    ck($report()['admitted'],'Exact build admission');
    file_put_contents($base.'/.htaccess','modified guard');
    ck($report()['status']==='asset-integrity'&&!$report()['admitted'],'Changed public resource guard refused');
    file_put_contents($base.'/.htaccess',cms_vendor_browser_access_policy());
    $bad=$receipt;$bad['pins']['cesiumjs']['version']='9.9.9';$write($bad);
    ck($report()['status']==='receipt-pins-mismatch'&&$report()['versions']===[],'Foreign pin refused');
    $bad=$receipt;$bad['files'][]=$bad['files'][0];$write($bad);
    ck($report()['status']==='receipt-invalid','Duplicate member refused');
    $write($receipt);file_put_contents($base.'/extra.js','unregistered');
    ck($report()['status']==='asset-integrity'&&!$report()['admitted'],'Foreign physical file refused');
    unlink($base.'/extra.js');
    $target=$base.'/'.$files[0]['path'];$original=file_get_contents($target);file_put_contents($target,'tampered');
    ck($report()['status']==='asset-integrity','Changed asset refused');
    file_put_contents($target,$original);
    ck($report()['admitted'],'Original receipt and files restored');
    $spec=$r['vendors']['astronomy-php']['tree'];$lib=$root.'/'.$spec['directory'];$pin=$root.'/'.$spec['pin'];
    mkdir(dirname($pin),0700,true);$bytes='provider fixture';
    file_put_contents($pin,json_encode(['format'=>1,'version'=>'1.0.4','files'=>[
        ['path'=>'fixture.php','bytes'=>strlen($bytes),'git_blob_sha1'=>sha1('blob '.strlen($bytes)."\0".$bytes)]]]));
    $php=fn()=>cms_vendor_php_tree_report($root,$spec);
    ck($php()['expected_version']==='1.0.4'&&$php()['status']==='library-missing','Missing pinned provider');
    mkdir($lib,0700,true);file_put_contents($lib.'/fixture.php',$bytes);
    ck($php()['version']==='1.0.4'&&$php()['status']==='ready','Provider bytes verified without executing PHP');
    $model=fn()=>array_column(cms_vendor_inventory(['rows'=>[]],$root.'/vendor',$build)['rows'],null,'id');
    ck($model()['astronomy-php']['state']==='up_vendor_verified','Verified provider registered');
    ck($model()['cesiumjs']['directory']==='vendor/spatial-renderers/assets/cesiumjs','Central runtime directory');
    ck($model()['cesiumjs']['state']==='up_vendor_admitted'&&$model()['cesiumjs']['version']==='1.148.1','Browser inventory uses same report');
    file_put_contents($lib.'/fixture.php','tampered');
    ck($php()['status']==='asset-integrity'&&$model()['astronomy-php']['version']==='','Tampered provider not reported as installed version');
    mkdir($root.'/vendor/foreign-package');
    ck(cms_vendor_inventory(['rows'=>[]],$root.'/vendor',$build)['unregistered']===['foreign-package'],'Unknown vendor only reported for review');
} finally {
    putenv($previous===false?$set['admission_env']:$set['admission_env'].'='.$previous);
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e){if($e->isDir()&&!$e->isLink())rmdir($e->getPathname());else unlink($e->getPathname());}
    rmdir($root);
}
echo "VENDOR_REGISTRY=PASS checks=$n\n";
