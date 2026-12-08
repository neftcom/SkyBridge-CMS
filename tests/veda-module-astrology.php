<?php
// SPDX-License-Identifier: MIT
// CLI qualification for the module-owned numerical contract.
if(PHP_SAPI!=='cli') exit(2);
$root=dirname(__DIR__);
require_once $root.'/system/core/module-catalog.php';
require_once $root.'/system/core/api.php';
require_once $root.'/modules/astro-calculations/astrology/dispatch.php';
function veda_module_check($condition,string $message):void {
    if(!$condition) throw new LogicException($message);
}
function veda_module_reject(callable $fn):void {
    try {$fn();} catch(InvalidArgumentException|DomainException|RuntimeException $e) {return;}
    throw new LogicException('Expected rejection.');
}
$package=cms_module_package('astro-calculations');
veda_module_check(!isset(cms_core_service_blocks()['astrology']),'Astrology absent from common core.');
veda_module_check(!isset($package['core_blocks']['astrology']),'No core astrology pin.');
foreach($package['api_operations'] as $name=>$version)
    veda_module_check(!str_starts_with($name,'block.astrology.'),'No legacy core astrology operation.');
$contract=mod_astro_calculations__astrology_contract();
veda_module_check(count($contract['operations'])===35,'Preserved 35 operation contracts.');
foreach($contract['dependencies'] as $id=>$pin)
    foreach($pin['operations'] as $op=>$version)
        veda_module_check(($package['api_operations']['block.'.$id.'.'.$op]??null)===$version,'Pinned shared dependency.');
veda_module_check(!function_exists('cms_astrology_varga_sign'),'Lazy numerical library.');
$call='mod_astro_calculations__astrology_dispatch';
$one=$call('varga_sign',['longitude'=>'14.9999999999','division'=>2]);
$two=$call('varga_table',['longitudes'=>['14.9999999999','15.0000000000']]);
veda_module_check($one['sign']===5&&$two['rows'][0]['signs'][1]['sign']===5&&
    $two['rows'][1]['signs'][1]['sign']===4&&count($two['divisions'])===16,'Exact divisional boundary.');
veda_module_reject(fn()=>$call('varga_sign',['longitude'=>'360.0000000000','division'=>2]));
veda_module_reject(fn()=>$call('varga_sign',['longitude'=>'0.0000000000','division'=>5]));
veda_module_reject(fn()=>$call('varga_sign',['longitude'=>'0.0000000000','division'=>'2']));
veda_module_reject(fn()=>$call('varga_table',['longitudes'=>array_fill(0,129,'0.0000000000')]));
veda_module_reject(fn()=>$call('divisions',['unexpected'=>true]));
veda_module_reject(fn()=>$call('divisions',[],2));
veda_module_reject(fn()=>$call('unknown',[]));
veda_module_check($call('bala_nathonatha',['body'=>'sun','jd_ut1'=>'2451545','geographic_longitude'=>'0'])!==[],
    'Existing position API usable through module dependency.');
veda_module_check($call('sphuta_drishti',['body'=>'mars','difference'=>'45'])!==[],
    'Existing geometry API usable through module dependency.');
echo "VEDA_MODULE_ASTROLOGY=PASS\n";
