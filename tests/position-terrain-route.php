<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
function route_check(bool $ok,string $label): void {if(!$ok) throw new LogicException($label);}
function route_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException $e){return;}throw new LogicException('Invalid route/tiles accepted');}
$p=static fn(string $op,array $in):array=>cms_core_api_call('block.position.'.$op,$in,null,1);
$terrain=['model_id'=>'fixture','revision'=>'r1','source_sha256'=>str_repeat('a',64),'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
    'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>['latitude_south'=>'0','longitude_west'=>'179',
    'latitude_step'=>'1','longitude_step'=>'1','periodic_longitude'=>false,
    'values_m'=>[['10','20','30'],['40','50','60'],['70','80','90']]]];
$a=['latitude'=>'0','longitude'=>'179'];$b=['latitude'=>'0','longitude'=>'-180'];$c=['latitude'=>'1','longitude'=>'-180'];
$in=['terrain'=>$terrain,'waypoints'=>[$a,$b,$c],'max_step_m'=>'60000'];
$r=$p('terrain_route_section',$in);
route_check($r['state']==='complete'&&$r['waypoint_indices']===[0,2,4]&&count($r['samples'])===5&&
    abs((float)$r['length_m']-221893.87935)<0.02&&
    $r['samples'][2]['height_m']==='20'&&$r['samples'][4]['height_m']==='50'&&
    $r['samples'][4]['distance_m']===$r['length_m'],'Chainage and waypoint identity across the seam');
$direct=$p('terrain_section',['terrain'=>$terrain,'start'=>$a,'end'=>$b,'segments'=>2]);
route_check($direct['samples']===array_slice($r['samples'],0,3),'One shared geodesic sampler');
$missing=$in;$missing['terrain']['grid']['values_m'][0][1]=null;
$m=$p('terrain_route_section',$missing);
route_check($m['state']==='partial'&&$m['samples'][2]['height_m']===null,'No-data preserved');
foreach([['waypoints'=>[$a,$a]],['max_step_m'=>'1'],['max_step_m'=>'0']] as $patch)
    route_reject(fn()=>$p('terrain_route_section',array_replace($in,$patch)));
$flat=$terrain;$flat['grid']['values_m']=[['0','10','20'],['0','10','20'],['0','10','20']];
$contour=$p('terrain_contours',['terrain'=>$flat,'levels_m'=>['5','10','15']]);
route_check($contour['state']==='complete'&&count($contour['levels'][0]['segments'])===4&&
    count($contour['levels'][1]['segments'])===2,'Exact grid-edge contours deduplicated');
foreach($contour['levels'][2]['segments'] as $s)
    foreach($s as $pt) route_check(abs((float)$pt['longitude']-180.5)<1e-12,'Unwrapped contour crossing');
$flat['grid']['values_m'][0][0]=null;
$contour=$p('terrain_contours',['terrain'=>$flat,'levels_m'=>['5']]);
route_check($contour['missing_cells']===1&&count($contour['levels'][0]['segments'])===2,'No contour through incomplete cells');
$flat['grid']['values_m']=array_fill(0,3,array_fill(0,3,'5'));
$contour=$p('terrain_contours',['terrain'=>$flat,'levels_m'=>['5']]);
route_check($contour['levels'][0]['plateau_faces']===8&&$contour['levels'][0]['segments']===[],'Plateau not a fictitious line');
route_reject(fn()=>$p('terrain_contours',['terrain'=>$flat,'levels_m'=>['5','5']]));
$bounds=['south'=>'-10','north'=>'10','west'=>'170','east'=>'-170','zoom'=>2];
$tiles=$p('web_map_tiles',$bounds);
route_check($tiles['crosses_antimeridian']&&$tiles['tiles']===[
    ['x'=>3,'y'=>1,'column'=>0,'row'=>0],['x'=>0,'y'=>1,'column'=>1,'row'=>0],
    ['x'=>3,'y'=>2,'column'=>0,'row'=>1],['x'=>0,'y'=>2,'column'=>1,'row'=>1]],'Wrapped XYZ tile placements');
$tiles=$p('web_map_tiles',['south'=>'0','north'=>'10','west'=>'0','east'=>'90','zoom'=>2]);
route_check($tiles['tiles']===[['x'=>2,'y'=>1,'column'=>0,'row'=>0]],'Half-open exact edge');
foreach([['zoom'=>22],['north'=>'90'],['east'=>'170'],['zoom'=>-1]] as $patch)
    route_reject(fn()=>$p('web_map_tiles',array_replace($bounds,$patch)));
require_once dirname(__DIR__).'/system/core/visualizer/plan.php';
$config=['format'=>1,'access'=>'viewer','source'=>['operation'=>'block.position.terrain_route_section',
    'version'=>1,'input'=>$in,'field'=>'samples'],'projection'=>[
    ['id'=>'distance','label'=>'Distance (m)','kind'=>'number','field'=>'distance_m'],
    ['id'=>'height','label'=>'Height (m)','kind'=>'number','field'=>'height_m']],
    'kind'=>'chart-linked','options'=>['kind'=>'line','x_column'=>'distance',
        'series'=>[['column'=>'height','color'=>'#116644']],'width'=>640,'height'=>360,
        'title'=>'Route section','description'=>'Sampled terrain','axis_color'=>'#334155',
        'x_bounds'=>['min'=>'0','max'=>'230000'],'y_bounds'=>['min'=>'0','max'=>'100'],'ticks'=>4],'view'=>null];
$jobs=cms_core_api_read_jobs(['route'=>cms_visualizer_read_plan($config)]);
route_check(empty($jobs['failed'])&&count($jobs['results']['route']['display']['links'])===5&&
    str_contains($jobs['results']['route']['render']['svg'],'Route section'),'Live route profile with selectable points');
$frame=['extent'=>$bounds,'tile_pixels'=>256,'points'=>[
    ['latitude'=>'0','longitude'=>'179'],['latitude'=>'0','longitude'=>'-179'],
    ['latitude'=>'0','longitude'=>'181'],['latitude'=>'90','longitude'=>'0'],
    ['latitude'=>'0','longitude'=>'0']]];
$xy=$p('web_map_project_points',$frame);
route_check($xy['width']===512&&$xy['height']===512&&$xy['world_pixels']===1024&&
    abs((float)$xy['points'][0]['x']-253.15555555556)<1e-8&&
    abs((float)$xy['points'][1]['x']-258.84444444444)<1e-8&&
    $xy['points'][1]===$xy['points'][2]&&$xy['points'][0]['y']==='256','Same XYZ frame across the seam');
route_check($xy['points'][3]['state']==='projection-domain'&&$xy['points'][4]['state']==='outside','Explicit omitted points');
$changed=$frame;$changed['tile_pixels']=512;$other=$p('web_map_project_points',$changed);
route_check($xy['frame_sha256']!==$other['frame_sha256']&&$other['width']===1024,'Frame identity binds scale');
$world=$p('web_map_project_points',['extent'=>['south'=>'-10','north'=>'10','west'=>'-180','east'=>'180','zoom'=>0],
    'tile_pixels'=>256,'points'=>[['latitude'=>'0','longitude'=>'180'],['latitude'=>'0','longitude'=>'-180']]]);
route_check($world['points'][0]===$world['points'][1]&&$world['points'][0]['x']==='0','Full-world seam tie chooses lower x');
echo "POSITION_TERRAIN_ROUTE_CONTOURS_TILES=PASS\n";
