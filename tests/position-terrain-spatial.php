<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
function spatial_check(bool $ok,string $label): void {if(!$ok) throw new LogicException($label);}
function spatial_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException $e){return;}throw new LogicException('Invalid spatial operation accepted');}
$p=static fn($op,$in)=>cms_core_api_call('block.position.'.$op,$in,null,1);
$g=static fn($op,$in)=>cms_core_api_call('block.geometry.'.$op,$in,null,1);
$terrain=['model_id'=>'fixture','revision'=>'r1','source_sha256'=>str_repeat('a',64),'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
    'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>['latitude_south'=>'-0.01','longitude_west'=>'0',
    'latitude_step'=>'0.01','longitude_step'=>'0.01','periodic_longitude'=>false,
    'values_m'=>[['10','10','10'],['20','20','20'],['30','30','30']]]];
$start=['latitude'=>'0','longitude'=>'0'];$end=['latitude'=>'0','longitude'=>'0.02'];
$cross=['terrain'=>$terrain,'waypoints'=>[$start,$end],'station_step_m'=>'1000','half_width_m'=>'500','samples_per_side'=>2];
$r=$p('terrain_cross_sections',$cross);
spatial_check($r['state']==='complete'&&count($r['sections'])===4&&
    $r['sections'][0]['samples'][0]['distance_m']==='-500'&&$r['sections'][0]['samples'][2]['distance_m']==='0'&&
    $r['sections'][0]['samples'][4]['distance_m']==='500','Regular chainage and signed offsets');
foreach($r['sections'] as $s)
    spatial_check(abs((float)$s['azimuth_degrees']-90)<1e-8&&
        (float)$s['samples'][0]['latitude']>0&&(float)$s['samples'][4]['latitude']<0&&
        (float)$s['samples'][0]['height_m']>20&&(float)$s['samples'][4]['height_m']<20,'Left and right geodesic normals');
$missing=$cross;$missing['terrain']['grid']['values_m'][0][0]=null;
spatial_check($p('terrain_cross_sections',$missing)['state']==='partial','Missing cell remains missing');
foreach([['station_step_m'=>'1'],['samples_per_side'=>129],['half_width_m'=>'0'],['waypoints'=>[$start,$start]]] as $patch)
    spatial_reject(fn()=>$p('terrain_cross_sections',array_replace($cross,$patch)));
$meshInput=['terrain'=>$terrain,'origin'=>['latitude'=>'0','longitude'=>'0.01','height_m'=>'20']];
$mesh=$p('terrain_local_mesh',$meshInput);
spatial_check(count($mesh['vertices'])===9&&count($mesh['faces'])===8&&$mesh['source_indices']===range(0,8)&&
    max(array_map('abs',array_map('floatval',$mesh['vertices'][4])))<1e-8&&$mesh['values'][4]==='20',
    'Local ENU origin and preserved elevation');
spatial_check((float)$mesh['vertices'][5][0]>1000&&(float)$mesh['vertices'][7][1]>1000,'ENU east and north');
$camera=['vertices'=>[['0','0','0'],['1','0','0'],['0','1','0']],
    'values'=>['0','0','0'],'faces'=>[['a'=>0,'b'=>1,'c'=>2]],'azimuth_degrees'=>'0','elevation_degrees'=>'90',
    'vertical_scale'=>'1','light_direction'=>['0','0','1'],'ambient'=>'0.2'];
$c=$g('mesh_camera',$camera);
spatial_check(abs((float)$c['vertices'][1]['y']+1)<1e-12&&abs((float)$c['vertices'][2]['x']-1)<1e-12&&
    $c['illumination']===['1'],'Independent top camera and upward flat-face illumination');
$c=$g('mesh_camera',array_replace($camera,['light_direction'=>['1','0','0']]));
spatial_check(abs((float)$c['illumination'][0]-0.2)<1e-12,'Horizontal light on horizontal face');
$c=$g('mesh_camera',array_replace($camera,['vertices'=>[['0','0','0'],['1','0','1'],['0','1','0']],
    'vertical_scale'=>'10']));
$d=$g('mesh_camera',array_replace($camera,['vertices'=>[['0','0','0'],['1','0','1'],['0','1','0']]]));
spatial_check($c['illumination']===$d['illumination']&&$c['vertices']!==$d['vertices'],
    'Vertical display exaggeration never changes light on original surface');
spatial_reject(fn()=>$g('mesh_camera',array_replace($camera,['light_direction'=>['0','0','0']])));
$bad=$camera;$bad['faces'][]=['a'=>2,'b'=>1,'c'=>0];
spatial_reject(fn()=>$g('mesh_camera',$bad));
$cameraOptions=['azimuth_degrees'=>'45','elevation_degrees'=>'40','vertical_scale'=>'3',
    'light_direction'=>['1','1','2'],'ambient'=>'0.25'];
$meshOptions=['title'=>'Regional relief','description'=>'Synthetic ellipsoidal terrain','width'=>640,'height'=>360,
    'projection'=>'local-enu-camera','bands'=>[['upper'=>'15','color'=>'#226644'],['upper'=>'35','color'=>'#cca876']],
    'stroke'=>'none'];
$job=['mesh'=>['operation'=>'block.position.terrain_local_mesh','input'=>$meshInput],
    'camera'=>['operation'=>'block.geometry.mesh_camera','input'=>$cameraOptions,'bindings'=>[
        'vertices'=>['request'=>'mesh','field'=>'vertices'],'values'=>['request'=>'mesh','field'=>'values'],
        'faces'=>['request'=>'mesh','field'=>'faces']]],
    'surface'=>['operation'=>'visualizer.camera_surface_scene','input'=>$meshOptions,'bindings'=>[
        'vertices'=>['request'=>'camera','field'=>'vertices'],'faces'=>['request'=>'camera','field'=>'faces'],
        'illumination'=>['request'=>'camera','field'=>'illumination']]],
    'render'=>['operation'=>'visualizer.svg','input'=>[],'bindings'=>['scene'=>['request'=>'surface','field'=>'scene']]]];
$run=cms_core_api_read_jobs(['relief'=>$job]);
if($run['failed']) throw reset($run['failed']);
spatial_check($run['results']['relief']['surface']['drawn']===8&&
    substr_count($run['results']['relief']['render']['svg'],'<polygon ')===8,'One typed Position–Geometry–visualizer graph');
$job['camera']['input']['azimuth_degrees']='135';
$rotated=cms_core_api_read_jobs(['relief'=>$job]);
if($rotated['failed']) throw reset($rotated['failed']);
spatial_check($rotated['results']['relief']['render']['sha256']!==$run['results']['relief']['render']['sha256']&&
    $rotated['results']['relief']['camera']['illumination']===$run['results']['relief']['camera']['illumination'],
    'Rotating camera changes display, not source illumination');
echo "POSITION_TERRAIN_SPATIAL=PASS\n";
