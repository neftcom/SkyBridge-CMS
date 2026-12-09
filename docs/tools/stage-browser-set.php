<?php
// SPDX-License-Identifier: MIT
// Deployment-only preparation of verified public program assets. Never a web controller.
if(PHP_SAPI!=='cli'||$argc!==5)exit(2);
require_once dirname(__DIR__,2).'/system/core/vendor-inventory.php';
require_once dirname(__DIR__,2).'/system/core/release-identity.php';
$id=$argv[1];$set=cms_vendor_browser_set($id);
// The only reviewed source/derivation implementation for now. Never load a path from the registry or request.
if($id!=='spatial-renderers')throw new InvalidArgumentException('No reviewed browser staging implementation.');
require __DIR__.'/vendor-spatial-assets.php';
$root=realpath($argv[2]);$dest=realpath($argv[3]);$build=$argv[4];
$relative=$set['directory'];
if(!$root||!$dest||$root!==$argv[2]||$dest!==$argv[3]||!is_dir($root)||!is_dir($dest)||
    $root===$dest||str_starts_with($dest,$root.'/')||str_starts_with($root,$dest.'/')||
    !preg_match('/^[0-9]{11}$/D',$build)||file_exists($dest.'/'.$relative)||
    (string)cms_release_identity($dest)['build']!==$build)
    throw new InvalidArgumentException('Use a new private composition staging tree.');
// Check the complete input set before creating any destination directory.
// A missing optional source must not prevent a later, corrected attempt.
$pins=cms_visualizer_vendor_pins();
foreach($pins as $id=>$pin){
    $receipt=$root.'/vendor/'.$id.'/receipt.json';
    if(realpath($receipt)!==$receipt||!is_file($receipt)||
        !hash_equals($pin['receipt'],hash_file('sha256',$receipt)))
        throw new RuntimeException('Vendor source unavailable: '.$id);
}
$final=$dest.'/'.$relative;
if(file_exists($final)||is_link($final)||realpath(dirname($final))!==dirname($final))
    throw new RuntimeException('Asset destination unavailable.');
$target=dirname($final).'/.browser-assets-'.bin2hex(random_bytes(12));
if(!mkdir($target,0700))throw new RuntimeException('Asset staging directory.');
$rows=[];
try {
$write=static function(string $name,string $bytes)use($target,&$rows):void{
    if(!preg_match('~^(cesiumjs|threejs|echarts)/[A-Za-z0-9_-][A-Za-z0-9_.-]*(?:/[A-Za-z0-9_-][A-Za-z0-9_.-]*)*$~D',$name)||isset($rows[$name]))
        throw new InvalidArgumentException('Asset member.');
    $file=$target.'/'.$name;$dir=dirname($file);
    if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('Asset directory.');
    if(file_put_contents($file,$bytes)!==strlen($bytes))throw new RuntimeException('Asset write.');
    $rows[$name]=['path'=>$name,'bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)];
};
foreach(cms_visualizer_vendor_pins() as $id=>$pin){
    $receipt=$root.'/vendor/'.$id.'/receipt.json';
    if(realpath($receipt)!==$receipt||!hash_equals($pin['receipt'],hash_file('sha256',$receipt)))throw new RuntimeException('Vendor receipt.');
    $r=json_decode(file_get_contents($receipt),true,32,JSON_THROW_ON_ERROR);
    foreach($r['files'] as $entry){
        if(!str_starts_with($entry['path'],'library/'))continue;
        $member=substr($entry['path'],8);
        // Keep original redistribution notices next to staged program bytes.
        if(preg_match('~^(?:LICENSE(?:\.md|\.txt)?|NOTICE(?:\.md|\.txt)?|ThirdParty\.json|(?:licenses|LICENSES)/[A-Za-z0-9._/-]+)$~D',$member)){
            $path=$root.'/vendor/'.$id.'/'.$entry['path'];
            if(realpath($path)!==$path||!is_file($path)||filesize($path)!==$entry['bytes']||
                $entry['bytes']>1048576||!hash_equals($entry['sha256'],hash_file('sha256',$path)))
                throw new RuntimeException('Vendor license member.');
            $raw=file_get_contents($path);
            if(!is_string($raw))throw new RuntimeException('Vendor license read.');
            $write($id.'/'.$member,$raw);continue;
        }
        $allowed=match($id){
            'cesiumjs'=>str_starts_with($member,'Build/Cesium/')&&$member!=='Build/Cesium/Cesium.js'&&in_array(pathinfo($member,PATHINFO_EXTENSION),['js','css','json','wasm','png','jpg','gif','svg'],true),
            'threejs'=>in_array($member,['build/three.module.js','build/three.core.js','examples/jsm/controls/OrbitControls.js'],true),
            'echarts'=>$member==='dist/echarts.min.js',
        };
        if(!$allowed)continue;
        $asset=cms_visualizer_vendor_asset($root,$id,$member);$bytes=$asset['bytes'];
        if($id==='threejs'&&$member==='examples/jsm/controls/OrbitControls.js'){
            // No import-map or special route in the common administration page.
            $bytes=preg_replace("~\\bfrom\\s+(['\"])three\\1~","from '../../../build/three.module.js'",$bytes,-1,$count);
            if(!is_string($bytes)||$count!==1)throw new RuntimeException('OrbitControls import changed.');
        }
        $write($id.'/'.$member,$bytes);
    }
}
foreach(['Cesium.csp.js','SkyBridgeWorkers.js'] as $name){
    $member='Build/Cesium/'.$name;$asset=cms_visualizer_vendor_browser_asset($root,'cesiumjs',$member);
    $write('cesiumjs/'.$member,$asset['bytes']);
}
ksort($rows,SORT_STRING);
$receipt=json_encode(['format'=>1,'build'=>$build,'pins'=>cms_visualizer_vendor_pins(),'files'=>array_values($rows)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
if(file_put_contents($target.'/receipt.json',$receipt)!==strlen($receipt))throw new RuntimeException('Asset receipt.');
$access=cms_vendor_browser_access_policy();
if(file_put_contents($target.'/.htaccess',$access)!==strlen($access))throw new RuntimeException('Asset access policy.');
if(!chmod($target,0755)||file_exists($final)||is_link($final)||!rename($target,$final))
    throw new RuntimeException('Asset publication failed.');
echo 'BROWSER_SET_STAGE=spatial-renderers files='.count($rows).PHP_EOL;
} finally {
    if(is_dir($target)&&!is_link($target)){
        $entries=new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($target,FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST);
        foreach($entries as $entry){
            if($entry->isDir()&&!$entry->isLink())rmdir($entry->getPathname());
            else unlink($entry->getPathname());
        }
        rmdir($target);
    }
}
