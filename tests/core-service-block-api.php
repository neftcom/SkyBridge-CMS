<?php
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
function block_api_check(bool $ok,string $label): void {if(!$ok) throw new LogicException($label);}
function block_api_reject(callable $fn): void {
    try {$fn();}catch(InvalidArgumentException|DomainException $e){return;}
    throw new LogicException('Expected API rejection.');
}
$op='block.geometry.normalize';$def=cms_core_api_catalog()[$op]??[];
block_api_check($def['service']==='geometry'&&$def['version']===1&&$def['effect']==='read'&&
    !isset($def['handler'],$def['block_operation'],$def['ai_public'],$def['ai_account']),'Typed internal operation');
block_api_check(!function_exists('cms_geometry_angle'),'Catalogue does not execute code');
block_api_check(cms_core_api_requirements(['geometry'],[$op=>1])===[$op=>1],'Declared service and version');
block_api_reject(fn()=>cms_core_api_requirements([],[$op=>1]));
block_api_reject(fn()=>cms_core_api_requirements(['geometry'],[$op=>2]));
$root=dirname(__DIR__);$caller=$root.'/modules/geometry-consumer-fixture/model.php';
block_api_reject(fn()=>cms_core_block_api_assert_caller($op,$caller)); // existing low-level consumer has not declared this operation
block_api_reject(fn()=>cms_core_block_api_assert_caller($op,$root.'/modules/text-library/model.php'));
if(($argv[1]??'')==='disabled'||($argv[1]??'')==='missing') {
    block_api_check($def['available']===false,'Known unavailable operation');
    block_api_reject(fn()=>cms_core_api_call($op,['degrees'=>'30']));
    block_api_check(!function_exists('cms_geometry_angle'),'Unavailable code not executed');
    echo "CORE_BLOCK_API_UNAVAILABLE=PASS\n";exit;
}
block_api_check($def['available']===true,'Ready operation');
$r=cms_core_api_call($op,['degrees'=>'-30'],null,1);
block_api_check($r===['unsigned'=>'330.0000000000','signed'=>'-30.0000000000'],'Scalar API result');
$batch=cms_core_api_read_many($op,[['degrees'=>'180'],['degrees'=>'359.99999999999']]);
block_api_check($batch===[['unsigned'=>'180.0000000000','signed'=>'-180.0000000000'],['unsigned'=>'0.0000000000','signed'=>'0.0000000000']],'Batch and rounded boundary');
$sep=cms_core_api_call('block.geometry.separation',['longitude_a'=>'359','latitude_a'=>'0','longitude_b'=>'1','latitude_b'=>'0']);
block_api_check($sep===['degrees'=>'2.0000000000'],'Spherical geometry API');
$points=cms_core_api_call('block.geometry.circle_points',['angles'=>['0','90','180','270'],'radius'=>'3','center_x'=>'5','center_y'=>'7']);
block_api_check($points['points']===[['x'=>'8.0000000000','y'=>'7.0000000000'],['x'=>'5.0000000000','y'=>'4.0000000000'],['x'=>'2.0000000000','y'=>'7.0000000000'],['x'=>'5.0000000000','y'=>'10.0000000000']],'Circle projection API');
foreach([['degrees'=>30],['degrees'=>'NaN'],['degrees'=>'1e99'],['degrees'=>'30','handler'=>'phpinfo']] as $in)
    block_api_reject(fn()=>cms_core_api_call($op,$in));
block_api_reject(fn()=>cms_core_api_call($op,['degrees'=>'30'],null,2));
block_api_reject(fn()=>cms_core_api_call('block.geometry.separation',['longitude_a'=>'0','latitude_a'=>'91','longitude_b'=>'0','latitude_b'=>'0']));
$jobs=cms_core_api_read_jobs([['first'=>['operation'=>$op,'input'=>['degrees'=>'-30']],
    'second'=>['operation'=>$op,'input'=>[],'bindings'=>['degrees'=>['request'=>'first','field'=>'unsigned']]]]]);
// The existing compiler, not a second block executor, validates the graph.
block_api_check(!$jobs['failed']&&$jobs['results'][0]['second']===$r,'Existing read graph composition');
echo "CORE_BLOCK_API=PASS\n";
