<?php
// SPDX-License-Identifier: MIT
// Native Veda-only fixture: exact installed DEM envelope -> typed Position
// -> shared Geometry/visualizer -> owner browser model. No real site data.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/visualizer/terrain-preview.php';
$db=cms_db_connect(':memory:');
cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$n=0;
function terrain_check(bool $ok,string $why): void {
    global $n;if(!$ok) throw new LogicException($why);++$n;
}
function terrain_reject(callable $run,string $why): void {
    try {$run();} catch(DomainException|InvalidArgumentException $e) {terrain_check(true,$why);return;}
    throw new LogicException('Expected refusal: '.$why);
}
function terrain_install(PDO $db,string $operation,array $terrain,array $probe): string {
    $record=['format'=>1,'operation'=>$operation,'version'=>1,
        'provenance'=>['source'=>'synthetic reviewed terrain fixture','sha256'=>$terrain['source_sha256']],
        'data'=>['terrain'=>$terrain],'probe'=>$probe];
    $bytes=json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
    $digest=hash('sha256',$bytes);
    $result=cms_block_dataset_install($db,$bytes,$digest);
    terrain_check($result['state']==='installed','Installed typed operation-specific DEM');
    return $digest;
}
$terrain=['model_id'=>'fixture','revision'=>'r1','source_sha256'=>str_repeat('a',64),'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
    'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>['latitude_south'=>'-0.01','longitude_west'=>'0',
    'latitude_step'=>'0.01','longitude_step'=>'0.01','periodic_longitude'=>false,
    'values_m'=>[['10','10','10'],['20','20','20'],['30','30','30']]]];
$waypoints=[['latitude'=>'0','longitude'=>'0'],['latitude'=>'0','longitude'=>'0.02']];
$labels=['title'=>'Terrain <preview>','description'=>'Synthetic DEM','distance'=>'Offset (m)',
    'height'=>'Height (m)','latitude'=>'Latitude','longitude'=>'Longitude','state'=>'Coverage'];
$routeProbe=['waypoints'=>$waypoints,'max_step_m'=>'600'];
$routeOp='block.position.terrain_route_section';
$routeDigest=terrain_install($db,$routeOp,$terrain,$routeProbe);
$post=['terrain_mode'=>'route','terrain_sha256'=>$routeDigest,'terrain_waypoints'=>"0,0\n0,0.02",
    'terrain_step'=>'600'];
$request=cms_visualizer_terrain_request($post);
terrain_check($request['operation']===$routeOp&&$request['input']===$routeProbe,'Closed browser route adapter');
$model=cms_visualizer_terrain_owner_model($db,$request,$labels);
terrain_check($model['state']==='complete'&&$model['reference']['vertical_datum']==='WGS84-ellipsoid'&&
    $model['profile']['available']===$model['profile']['total']&&$model['profile']['total']===5,'Actual sampled profile');
terrain_check($model['dataset']['sha256']===$routeDigest&&strlen($model['result_sha256'])===64&&
    str_contains($model['browser']['svg'],'&lt;preview&gt;')&&str_contains($model['profile']['table'],'<table>'),
    'Bound neutral chart and table, escaped title');
$partial=$terrain;$partial['grid']['values_m'][1][1]=null;$partial['revision']='r2';
$partialDigest=terrain_install($db,$routeOp,$partial,$routeProbe);
$partialRequest=cms_visualizer_terrain_request(array_replace($post,['terrain_sha256'=>$partialDigest]));
$model=cms_visualizer_terrain_owner_model($db,$partialRequest,$labels);
terrain_check($model['state']==='partial'&&$model['profile']['available']===2&&$model['profile']['total']===5&&
    $model['profile']['dataset']['rows'][2][1]===null&&$model['profile']['chart']['missing']===3,
    'No bridge across missing positive-weight elevations');
$outside=array_replace($post,['terrain_waypoints'=>"1,0\n1,0.02"]);
$model=cms_visualizer_terrain_owner_model($db,cms_visualizer_terrain_request($outside),$labels);
terrain_check($model['state']==='unavailable'&&$model['profile']['available']===0&&
    $model['browser']===null&&str_contains($model['profile']['table'],'data-missing="true"'),
    'Unavailable result has no fabricated chart');
$crossOp='block.position.terrain_cross_sections';
$crossProbe=['waypoints'=>$waypoints,'station_step_m'=>'1000','half_width_m'=>'300','samples_per_side'=>2];
$crossDigest=terrain_install($db,$crossOp,$terrain,$crossProbe);
$cross=array_replace($post,['terrain_mode'=>'cross','terrain_sha256'=>$crossDigest,'terrain_step'=>'1000',
    'terrain_half_width'=>'300','terrain_side'=>'2','terrain_section'=>'2']);
$model=cms_visualizer_terrain_owner_model($db,cms_visualizer_terrain_request($cross),$labels);
$rows=$model['profile']['dataset']['rows'];
terrain_check($model['state']==='complete'&&$model['station_m']==='1000'&&$model['section_count']===4&&
    $rows[0][0]==='-300'&&$rows[2][0]==='0'&&$rows[4][0]==='300'&&
    (float)$rows[0][1]>20&&(float)$rows[4][1]<20,'Signed cross section and exact station');
terrain_reject(fn()=>cms_visualizer_terrain_owner_model($db,cms_visualizer_terrain_request(
    array_replace($cross,['terrain_section'=>'32'])),$labels),'Missing cross-section index');
$meshOp='block.position.terrain_local_mesh';
$meshProbe=['origin'=>['latitude'=>'0','longitude'=>'0.01','height_m'=>'20']];
$meshDigest=terrain_install($db,$meshOp,$terrain,$meshProbe);
$mesh=['terrain_mode'=>'mesh','terrain_sha256'=>$meshDigest,'terrain_latitude'=>'0','terrain_longitude'=>'0.01',
    'terrain_height_m'=>'20','terrain_azimuth'=>'45','terrain_elevation'=>'40','terrain_scale'=>'1'];
$a=cms_visualizer_terrain_owner_model($db,cms_visualizer_terrain_request($mesh),$labels);
$b=cms_visualizer_terrain_owner_model($db,cms_visualizer_terrain_request(
    array_replace($mesh,['terrain_azimuth'=>'135','terrain_scale'=>'2'])),$labels);
terrain_check($a['state']==='complete'&&$a['surface']['drawn']===8&&$a['missing_cells']===0&&
    $a['result_sha256']===$b['result_sha256']&&$a['surface']['scene_sha256']!==$b['surface']['scene_sha256'],
    'Camera rotation/scale changes view, not physical result');
foreach([['terrain_sha256'=>str_repeat('0',64)],['terrain_sha256'=>$meshDigest]] as $patch)
    terrain_reject(fn()=>cms_visualizer_terrain_owner_model($db,cms_visualizer_terrain_request(
        array_replace($post,$patch)),$labels),'Missing or operation-mismatched envelope');
foreach([['terrain_waypoints'=>"0,0\n91,0"],['terrain_step'=>'0'],['terrain_mode'=>'arbitrary'],
    ['terrain_sha256'=>'../private']] as $patch)
    terrain_reject(fn()=>cms_visualizer_terrain_request(array_replace($post,$patch)),'Invalid browser selector');
$address=cms_block_dataset_address($routeOp,$routeDigest);
$bytes=cms_store_read($address,$db);
cms_transaction($db,static fn(PDO $db)=>cms_store_write_inside($db,$address,$bytes.' '));
terrain_reject(fn()=>cms_visualizer_terrain_owner_model($db,$request,$labels),'Corrupt installed bytes refused');
echo "POSITION_TERRAIN_DATASET_PREVIEW=PASS checks=$n\n";
