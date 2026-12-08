<?php
// SPDX-License-Identifier: MIT
// Fixed, byte-checked candidate asset reader. No HTTP authorization, route,
// activation or vendor execution is granted by reading these bytes.
function cms_visualizer_vendor_pins(): array {
    return [
        'cesiumjs'=>['version'=>'1.148.1','receipt'=>'a3f9292729fded77e2962e727c782d80b0f354208c485910d4569da3d79da069'],
        'threejs'=>['version'=>'0.187.0','receipt'=>'394aad328d23c2836bae25b863be9f8ed72f5c35892e6801e74c73a98d45638b'],
        'echarts'=>['version'=>'6.1.0','receipt'=>'3cdd71c4981bb1be97d90293b36b7f1be2c5251e68d9005bc562851a524bca1d'],
    ];
}
function cms_visualizer_vendor_asset(string $root,string $vendor,string $member): array {
    $pin=cms_visualizer_vendor_pins()[$vendor]??throw new InvalidArgumentException('visualizer_vendor_id');
    if(realpath($root)!==$root||!is_dir($root)||strlen($member)>240||
        !preg_match('~^[A-Za-z0-9_-][A-Za-z0-9_.-]*(?:/[A-Za-z0-9_-][A-Za-z0-9_.-]*)*$~D',$member))
        throw new InvalidArgumentException('visualizer_vendor_path');
    $allowed=match($vendor) {
        'cesiumjs'=>str_starts_with($member,'Build/Cesium/'),
        'threejs'=>in_array($member,['build/three.module.js','build/three.core.js','examples/jsm/controls/OrbitControls.js'],true),
        'echarts'=>$member==='dist/echarts.min.js',
    };
    $mime=match(pathinfo($member,PATHINFO_EXTENSION)) {
        'js'=>'text/javascript; charset=utf-8','css'=>'text/css; charset=utf-8',
        'json'=>'application/json','wasm'=>'application/wasm','png'=>'image/png',
        'jpg'=>'image/jpeg','gif'=>'image/gif','svg'=>'image/svg+xml',default=>null,
    };
    if(!$allowed||$mime===null) throw new InvalidArgumentException('visualizer_vendor_member');
    $base=$root.'/vendor/'.$vendor;$receipt=$base.'/receipt.json';
    if(realpath($receipt)!==$receipt||!is_file($receipt)||filesize($receipt)>131072)
        throw new RuntimeException('visualizer_vendor_unavailable');
    $raw=file_get_contents($receipt);
    if(!is_string($raw)||!hash_equals($pin['receipt'],hash('sha256',$raw)))
        throw new RuntimeException('visualizer_vendor_receipt');
    $r=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if($r['id']!==$vendor||$r['version']!==$pin['version']||$r['state']!=='STAGED_NOT_QUALIFIED'||$r['runtime_enabled']!==false)
        throw new RuntimeException('visualizer_vendor_receipt');
    foreach($r['files'] as $entry) if($entry['path']==='library/'.$member) {
        $path=$base.'/'.$entry['path'];
        if(realpath($path)!==$path||!is_file($path)||filesize($path)!==$entry['bytes']||$entry['bytes']>8388608)
            throw new RuntimeException('visualizer_vendor_unavailable');
        $bytes=file_get_contents($path);
        if(!is_string($bytes)||strlen($bytes)!==$entry['bytes']||!hash_equals($entry['sha256'],hash('sha256',$bytes)))
            throw new RuntimeException('visualizer_vendor_integrity');
        return ['version'=>$pin['version'],'mime'=>$mime,'sha256'=>$entry['sha256'],'bytes'=>$bytes];
    }
    throw new InvalidArgumentException('visualizer_vendor_member');
}

// Two deterministic derived candidates. The original bundle and its
// receipt stay unchanged. Do not grant execution by deriving the assets.
function cms_visualizer_vendor_cesium_source(string $root): array {
    $source=cms_visualizer_vendor_asset($root,'cesiumjs','Build/Cesium/Cesium.js');
    if($source['version']!=='1.148.1'||$source['sha256']!=='6593bc54266c8335d3409010a2274abd39906e5c61d335c4d2dad8515ae87778')
        throw new RuntimeException('visualizer_cesium_csp_source');
    return $source;
}
function cms_visualizer_vendor_cesium_csp_asset(string $root): array {
    $source=cms_visualizer_vendor_cesium_source($root);
    $needle='this||(0,eval)("this")';$worker='j8(CESIUM_WORKERS)';
    if(substr_count($source['bytes'],$needle)!==1||substr_count($source['bytes'],$worker)!==1)
        throw new RuntimeException('visualizer_cesium_csp_patch');
    // Keep the worker's own generated wrapper, but its importScripts target
    // must be a byte-pinned same-origin script, not a second blob script.
    $raw="/* Modified by SkyBridge Veda: replace the Knockout global-object bootstrap eval with globalThis; import pinned workers from the same origin. */\n".
        str_replace([$needle,$worker],['this||globalThis','en("SkyBridgeWorkers.js")'],$source['bytes']);
    $hash=hash('sha256',$raw);
    if(strlen($raw)!==6109343||!hash_equals('32d4d5a1e4841308eae0847bdb7ce5367da474fc945c8b96bd9eb477aaa9c9dd',$hash))
        throw new RuntimeException('visualizer_cesium_csp_digest');
    return ['version'=>$source['version'],'mime'=>$source['mime'],'sha256'=>$hash,'source_sha256'=>$source['sha256'],
        'derivation'=>'knockout-global-and-local-worker-v2','bytes'=>$raw];
}
function cms_visualizer_vendor_cesium_worker_asset(string $root): array {
    $source=cms_visualizer_vendor_cesium_source($root);$raw=$source['bytes'];
    $start='globalThis.CESIUM_WORKERS=atob("';
    if(substr_count($raw,$start)!==1)throw new RuntimeException('visualizer_cesium_worker_source');
    $offset=strpos($raw,$start)+strlen($start);$end=strpos($raw,'")',$offset);
    if($end===false||$end-$offset!==1237260)throw new RuntimeException('visualizer_cesium_worker_length');
    $encoded=substr($raw,$offset,$end-$offset);$worker=base64_decode($encoded,true);
    if(!is_string($worker)||base64_encode($worker)!==$encoded||strlen($worker)!==927945||
        !hash_equals('b10e9add125eb483d7937cc0ea3565a677b77a3ced81dbdce803295ac9a2ac9a',hash('sha256',$worker)))
        throw new RuntimeException('visualizer_cesium_worker_digest');
    return ['version'=>$source['version'],'mime'=>$source['mime'],
        'sha256'=>'b10e9add125eb483d7937cc0ea3565a677b77a3ced81dbdce803295ac9a2ac9a',
        'source_sha256'=>$source['sha256'],'derivation'=>'embedded-cesium-workers-v1','bytes'=>$worker];
}
// The derived members are fixed identifiers, never arbitrary patch inputs.
function cms_visualizer_vendor_browser_asset(string $root,string $vendor,string $member): array {
    if($vendor==='cesiumjs') {
        if($member==='Build/Cesium/Cesium.csp.js')return cms_visualizer_vendor_cesium_csp_asset($root);
        if($member==='Build/Cesium/SkyBridgeWorkers.js')return cms_visualizer_vendor_cesium_worker_asset($root);
    }
    return cms_visualizer_vendor_asset($root,$vendor,$member);
}
