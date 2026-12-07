<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('visual_check')) exit(2);
$cameraSurface=['title'=>'Lit surface','description'=>'Explicit source-projected coordinates',
    'width'=>300,'height'=>150,'projection'=>'fixture','vertices'=>[
        ['x'=>'0','y'=>'0','depth'=>'0','value'=>'10'],['x'=>'1','y'=>'0','depth'=>'0','value'=>'10'],
        ['x'=>'0','y'=>'1','depth'=>'0','value'=>'10']],
    'faces'=>[['a'=>0,'b'=>1,'c'=>2]],'bands'=>[['upper'=>'20','color'=>'#a0c080']],
    'stroke'=>'none','illumination'=>['0.5']];
$r=cms_core_api_call('visualizer.camera_surface_scene',$cameraSurface,null,1);
$object=$r['scene']['layers'][0]['objects'][0];$p=$object['points'];
visual_check($r['drawn']===1&&$object['style']['fill']==='#506040'&&
    abs(((float)$p[1]['x']-(float)$p[0]['x'])-((float)$p[0]['y']-(float)$p[2]['y']))<0.00001,
    'Source lighting and isotropic viewport scale');
$empty=array_replace($cameraSurface,['vertices'=>[],'faces'=>[],'illumination'=>[]]);
visual_check(cms_core_api_call('visualizer.camera_surface_scene',$empty,null,1)['drawn']===0,'Empty surface stays empty');
foreach([['illumination'=>[]],['illumination'=>['1.1']],['illumination'=>['-0.1']]] as $bad)
    visual_reject(fn()=>cms_core_api_call('visualizer.camera_surface_scene',array_replace($cameraSurface,$bad),null,1));
$r=cms_core_api_call('visualizer.camera_surface_scene',array_replace($cameraSurface,['illumination'=>[null]]),null,1);
visual_check($r['drawn']===0&&$r['degenerate']===1,'Unknown normal is not a fabricated light value');
echo "CORE_VISUALIZER_CAMERA=PASS\n";
