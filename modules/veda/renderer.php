<?php
// SPDX-License-Identifier: MIT
// Deployment-owned browser program bytes; never a source of observation data.
require_once __DIR__.'/vendor-assets.php';
function veda_renderer_admitted($build,$admitted): bool {
    return (is_string($build)||is_int($build))&&is_string($admitted)&&
        preg_match('/^[0-9]{11}$/D',(string)$build)===1&&hash_equals((string)$build,$admitted);
}
function veda_renderer_status(string $root): string {
    if(!defined('BUILD_ID')) return 'build-unknown';
    if(!veda_renderer_admitted(BUILD_ID,getenv('CMS_VISUALIZER_CANDIDATE'))) return 'admission-mismatch';
    try {
        $base=$root.'/modules/veda/assets';$file=$base.'/receipt.json';
        if(realpath($base)!==$base||realpath($file)!==$file||!is_file($file)||filesize($file)>262144) return 'receipt-missing';
        $r=json_decode(file_get_contents($file),true,32,JSON_THROW_ON_ERROR);
        if(($r['format']??null)!==1||!is_array($r['files']??null)) return 'receipt-invalid';
        if(($r['build']??null)!==(string)BUILD_ID) return 'receipt-build-mismatch';
        if(($r['pins']??null)!==cms_visualizer_vendor_pins()) return 'receipt-pins-mismatch';
        $required=['cesiumjs/Build/Cesium/Cesium.csp.js','cesiumjs/Build/Cesium/SkyBridgeWorkers.js',
            'cesiumjs/Build/Cesium/Widgets/widgets.css','threejs/build/three.module.js',
            'threejs/build/three.core.js','threejs/examples/jsm/controls/OrbitControls.js','echarts/dist/echarts.min.js'];
        $seen=[];
        foreach($r['files'] as $member) {
            $name=$member['path']??null;$hash=$member['sha256']??null;$bytes=$member['bytes']??null;
            if(!is_string($name)||!preg_match('~^(cesiumjs|threejs|echarts)/[A-Za-z0-9_-][A-Za-z0-9_.-]*(?:/[A-Za-z0-9_-][A-Za-z0-9_.-]*)*$~D',$name)||
                !is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||!is_int($bytes)||$bytes<0||isset($seen[$name])) return 'receipt-invalid';
            $path=$base.'/'.$name;
            if(realpath($path)!==$path||!is_file($path)||filesize($path)!==$bytes||!hash_equals($hash,hash_file('sha256',$path))) return 'asset-integrity';
            $seen[$name]=true;
        }
        // Deployment staging must provide only the fixed verified browser subset.
        return array_diff($required,array_keys($seen))?'asset-incomplete':'ready';
    } catch(Throwable $e) {return 'receipt-invalid';}
}
function veda_renderer_ready(string $root): bool {return veda_renderer_status($root)==='ready';}

