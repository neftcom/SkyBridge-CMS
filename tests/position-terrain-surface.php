<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
function terrain_surface_check(bool $ok,string $label): void {
    if(!$ok) throw new LogicException($label);
}
function terrain_surface_reject(callable $fn): void {
    try {$fn();} catch(InvalidArgumentException $e) {return;}
    throw new LogicException('Invalid terrain surface accepted');
}
$terrain=['model_id'=>'fixture','revision'=>'r1','source_sha256'=>str_repeat('a',64),
    'source_kind'=>'dtm','horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal',
    'vertical_datum'=>'WGS84-ellipsoid','grid_registration'=>'point','vertical_accuracy_m'=>null,
    'grid'=>['latitude_south'=>'0','longitude_west'=>'179','latitude_step'=>'1','longitude_step'=>'1',
        'periodic_longitude'=>false,'values_m'=>[['10','20','30'],['40','50','60'],['70','80','90']]]];
$section=['terrain'=>$terrain,'start'=>['latitude'=>'0','longitude'=>'179'],
    'end'=>['latitude'=>'0','longitude'=>'-179'],'segments'=>4];
$r=cms_core_api_call('block.position.terrain_section',$section,null,1);
terrain_surface_check($r['state']==='complete'&&count($r['samples'])===5&&
    abs((float)$r['length_m']-222638.9815865)<0.02&&
    abs((float)$r['samples'][2]['height_m']-20)<1e-8&&
    $r['samples'][0]['distance_m']==='0'&&$r['samples'][4]['distance_m']===$r['length_m'],
    'WGS84 section across the antimeridian');
$mesh=cms_core_api_call('block.position.terrain_mesh',['terrain'=>$terrain],null,1);
terrain_surface_check($mesh['state']==='complete'&&count($mesh['vertices'])===9&&
    count($mesh['faces'])===8&&$mesh['faces'][0]===['a'=>0,'b'=>1,'c'=>4]&&
    (float)$mesh['vertices'][2]['longitude']===181.0,'Regional mesh orientation and unwrapping');
$terrain['grid']['values_m'][0][1]=null;$section['terrain']=$terrain;
$r=cms_core_api_call('block.position.terrain_section',$section,null,1);
terrain_surface_check($r['state']==='partial'&&$r['samples'][2]['height_m']===null,'No-data is not zero');
$mesh=cms_core_api_call('block.position.terrain_mesh',['terrain'=>$terrain],null,1);
terrain_surface_check($mesh['state']==='partial'&&$mesh['missing_cells']===2&&count($mesh['faces'])===4,
    'No faces bridge missing corners');
foreach([['segments'=>512],['end'=>$section['start']]] as $bad)
    terrain_surface_reject(fn()=>cms_core_api_call('block.position.terrain_section',array_replace($section,$bad),null,1));
require_once dirname(__DIR__).'/system/core/visualizer/plan.php';
$config=['format'=>1,'access'=>'viewer',
    'source'=>['operation'=>'block.position.terrain_section','version'=>1,'input'=>$section,'field'=>'samples'],
    'projection'=>[['id'=>'distance','label'=>'Distance (m)','kind'=>'number','field'=>'distance_m'],
        ['id'=>'height','label'=>'Height (m)','kind'=>'number','field'=>'height_m']],
    'kind'=>'chart','options'=>['kind'=>'line','x_column'=>'distance',
        'series'=>[['column'=>'height','color'=>'#226644']],'width'=>640,'height'=>360,
        'title'=>'Terrain profile','description'=>'Sampled elevation','axis_color'=>'#334155',
        'x_bounds'=>['min'=>'0','max'=>'230000'],'y_bounds'=>['min'=>'0','max'=>'100'],'ticks'=>4],
    'view'=>null];
$jobs=cms_core_api_read_jobs(['section'=>cms_visualizer_read_plan($config)]);
terrain_surface_check(empty($jobs['failed'])&&$jobs['results']['section']['display']['missing']>0&&
    str_contains($jobs['results']['section']['render']['svg'],'Terrain profile'),
    'Live Position section to common chart and SVG; no separate renderer');
echo "POSITION_TERRAIN_SURFACE=PASS\n";
