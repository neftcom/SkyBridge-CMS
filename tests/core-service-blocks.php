<?php
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/service-blocks.php';
function core_block_check(bool $ok,string $label): void {if(!$ok) throw new LogicException($label);}
core_block_check(isset(cms_core_service_blocks()['geometry']),'Known contract');
core_block_check(!function_exists('cms_geometry_angle'),'Lazy loading');
if(($argv[1]??'')==='disabled') {
    core_block_check(cms_core_service_block_code_state('geometry')==='ready','Code remains installed');
    core_block_check(cms_core_service_block_state('geometry')==='disabled','Block not selected');
    core_block_check(!cms_core_service_blocks_ready(['geometry'])&&cms_core_service_blocks_ready(['files']),'Only consumers blocked');
    try {cms_core_service_block_load('geometry');throw new LogicException('Disabled block loaded');}
    catch(RuntimeException $e) {core_block_check($e->getMessage()==='Core service block unavailable: geometry','Explicit unavailable');}
    core_block_check(!function_exists('cms_geometry_angle'),'Disabled code not loaded');
    require_once dirname(__DIR__).'/system/core/module-lifecycle.php';
    $registry=cms_module_raw_registry();
    core_block_check(!cms_module_runtime_enabled('geometry-consumer-fixture',$registry,['geometry-consumer-fixture'=>true],null),'Runtime denies disabled core service');
    core_block_check(!cms_module_runtime_enabled_many(['geometry-consumer-fixture'],$registry,['geometry-consumer-fixture'=>true],null)['geometry-consumer-fixture'],'Batch denies disabled core service');
    echo "CORE_SERVICE_BLOCK_DISABLED=PASS\n";exit;
}
if(($argv[1]??'')==='absent') {
    core_block_check(cms_core_service_block_state('geometry')==='missing','Absent optional block');
    try {cms_core_service_block_load('geometry');throw new LogicException('Absent block loaded');}
    catch(RuntimeException $e) {core_block_check($e->getMessage()==='Core service block unavailable: geometry','Explicit unavailable');}
    core_block_check(!function_exists('cms_geometry_angle'),'No fallback or phantom data');
    echo "CORE_SERVICE_BLOCK_ABSENT=PASS\n";exit;
}
require_once dirname(__DIR__).'/system/core/services.php';
core_block_check(isset(cms_core_services()['geometry']),'Existing service catalogue');
core_block_check(cms_core_service_block_state('geometry')==='ready','Installed block');
core_block_check(cms_core_service_block_members(['files','geometry'])===['system/core/service-blocks/geometry/service.php','system/core/service-blocks/geometry/api.php','system/core/service-blocks/geometry/block.json','system/core/service-blocks/geometry/intersections.php','system/core/service-blocks/geometry/polygon.php','system/core/service-blocks/geometry/spherical-polygon.php','system/core/service-blocks/geometry/ellipsoid-cones.php','system/core/service-blocks/geometry/sampled-contours.php','system/core/service-blocks/geometry/disc-overlap.php','system/core/service-blocks/geometry/mesh-camera.php'],'Module health members');
foreach([['../outside.php'],['api.php'],['service.php'],['polygon.php','polygon.php'],[]] as $sources) {
    $bad=cms_core_service_block_catalogue();$bad['blocks']['geometry']['sources']=$sources;
    try {cms_core_service_block_validate($bad);throw new LogicException('Invalid source manifest accepted');}
    catch(InvalidArgumentException $e) {}
}
foreach(['unknown','../geometry','geometry/../geometry'] as $id) {
    try {cms_core_service_block_load($id);throw new LogicException('Unknown block loaded');}
    catch(InvalidArgumentException $e) {}
}
cms_core_service_block_load('geometry');cms_core_service_block_load('geometry');
core_block_check(cms_geometry_angle(-30.0)===330.0&&cms_geometry_angle(720.0)===0.0,'Angle normalization');
core_block_check(cms_geometry_signed_angle(180.0)===-180.0&&cms_geometry_signed_angle(359.0)===-1.0,'Signed convention');
core_block_check(cms_geometry_circle_point(180.0,171.0,210.0,210.0)===[39.0,210.0],'Wheel orientation');
core_block_check(cms_geometry_circle_point(90.0,3.0,5.0,7.0)===[5.0,4.0],'General screen orientation');
foreach([[0,0,180,0,180],[359,0,1,0,2],[0,90,120,90,0],[0,0,0,90,90],[12,45,12,45,0]] as [$a,$b,$c,$d,$expect]) {
    $x=cms_geometry_spherical_separation($a,$b,$c,$d);$y=cms_geometry_spherical_separation($c,$d,$a,$b);
    core_block_check(abs($x-$expect)<1e-10&&abs($x-$y)<1e-10,'Spherical separation');
}
try {cms_geometry_spherical_separation(0,91,0,0);throw new LogicException('Bad latitude accepted');}
catch(InvalidArgumentException $e) {}
try {cms_geometry_angle(INF);throw new LogicException('Nonfinite angle accepted');}
catch(InvalidArgumentException $e) {}
require_once dirname(__DIR__).'/system/core/module-catalog.php';
$p=cms_module_package('geometry-consumer-fixture');$d=cms_module_extension_definition($p);
core_block_check(in_array('geometry',$p['uses'],true)&&in_array('system/core/service-blocks/geometry/service.php',$d['health_files'],true)&&$p['requires']===[],'Consumer declares shared core block');
echo "CORE_SERVICE_BLOCK_GEOMETRY=PASS\n";
