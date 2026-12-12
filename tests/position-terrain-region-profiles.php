<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
$n=0;
function regional_profile_check(bool $ok,string $why): void {
    global $n;if(!$ok) throw new LogicException($why);++$n;
}
function regional_profile_reject(callable $run,string $why): void {
    try {$run();} catch(InvalidArgumentException $e) {regional_profile_check(true,$why);return;}
    throw new LogicException('Expected refusal: '.$why);
}
function regional_profile_tile(int $x,string $west): array {
    $values=[];for($y=0;$y<5;++$y) {
        $row=[];for($i=0;$i<5;++$i) $row[]=(string)(10+2*$y+$x+$i);
        $values[]=$row;
    }
    return ['model_id'=>'profile-fixture','revision'=>'tile-'.$x,'source_sha256'=>hash('sha256',(string)$x),
        'source_kind'=>'dtm','horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal',
        'vertical_datum'=>'WGS84-ellipsoid','grid_registration'=>'point','vertical_accuracy_m'=>null,
        'grid'=>['latitude_south'=>'0','longitude_west'=>$west,'latitude_step'=>'0.01','longitude_step'=>'0.01',
            'periodic_longitude'=>false,'values_m'=>$values]];
}
$base=['region'=>['latitude_south'=>'0','longitude_west'=>'179.96','latitude_step'=>'0.01',
    'longitude_step'=>'0.01','rows'=>5,'columns'=>9],'anchor_longitude'=>'179.96','window_rows'=>5,'window_columns'=>5,
    'tiles'=>[['index'=>0,'terrain'=>regional_profile_tile(0,'179.96')],['index'=>1,'terrain'=>regional_profile_tile(4,'-180')]]];
$route=$base+['waypoints'=>[['latitude'=>'0','longitude'=>'179.96'],['latitude'=>'0','longitude'=>'-180'],
    ['latitude'=>'0','longitude'=>'-179.96']],'max_step_m'=>'1000'];
$run=static fn(array $in):array=>cms_core_api_call('block.position.terrain_region_route_section',$in,null,1);
$r=$run($route);$s=$r['samples'];$seam=$s[$r['waypoint_indices'][1]];
regional_profile_check($r['state']==='complete'&&$s[0]['height_m']==='10'&&end($s)['height_m']==='18',
    'Complete equatorial route through the antimeridian');
regional_profile_check($seam['height_m']==='14'&&$seam['window_indices']===[0,1],'One chainage at the common edge, both sources');
regional_profile_check($r['metrics']['available_samples']===count($s)&&$r['metrics']['adjacent_available_pairs']===count($s)-1&&
    abs((float)$r['metrics']['sampled_ascent_m']-8)<1e-8&&$r['metrics']['sampled_descent_m']==='0'&&
    $r['metrics']['minimum_sample_index']===0&&$r['metrics']['maximum_sample_index']===count($s)-1,'Sample extrema and connected ascent');
regional_profile_check($r===$run(array_replace($route,['tiles'=>array_reverse($base['tiles'])])),'Deterministic window order');
$grade=800.0/(float)$r['length_m'];$m=$r['metrics'];
regional_profile_check(abs((float)$m['maximum_ascent_grade_percent']-$grade)<1e-8&&
    $m['maximum_descent_grade_percent']==='0'&&abs((float)$m['steepest_slope_degrees']-rad2deg(atan($grade/100)))<1e-8&&
    $m['steepest_to_sample_index']===$m['steepest_from_sample_index']+1,'Physical uphill grade and slope, exact adjacent indices');
$reverse=$run(array_replace($route,['waypoints'=>array_reverse($route['waypoints'])]));
regional_profile_check($reverse['metrics']['maximum_ascent_grade_percent']==='0'&&
    abs((float)$reverse['metrics']['maximum_descent_grade_percent']-$grade)<1e-8&&
    (float)$reverse['metrics']['steepest_slope_degrees']<0,'Direction reverses signed slope');
$four=$base;$four['region']['rows']=9;
foreach([0,4] as $x) {
    $tile=regional_profile_tile($x,$x===0?'179.96':'-180');
    $tile['grid']['latitude_south']='0.04';$tile['revision']='north-'.$x;$tile['source_sha256']=hash('sha256','north-'.$x);
    foreach($tile['grid']['values_m'] as &$row) foreach($row as &$h) $h=(string)((int)$h+8);
    unset($row,$h);$four['tiles'][]=['index'=>count($four['tiles']),'terrain'=>$tile];
}
$diagonal=$four+['waypoints'=>[['latitude'=>'0.02','longitude'=>'179.98'],['latitude'=>'0.04','longitude'=>'-180'],
    ['latitude'=>'0.06','longitude'=>'-179.98']],'max_step_m'=>'1000'];
$corner=$run($diagonal);$point=$corner['samples'][$corner['waypoint_indices'][1]];
regional_profile_check($corner['state']==='complete'&&$point['window_indices']===[0,1,2,3]&&
    $point['height_m']==='22','Four-window corner reports all owners in row-major order');
$only=$diagonal;$only['tiles']=[$four['tiles'][3]];
$one=$run($only);$point=$one['samples'][$one['waypoint_indices'][1]];
regional_profile_check($one['state']==='partial'&&$point['window_indices']===[3]&&$point['height_m']==='22',
    'Missing neighbors cannot hide a valid shared corner');
$layout=['step_x'=>4,'step_y'=>4,'columns'=>2,'rows'=>2];
regional_profile_check(cms_position_terrain_region_window_indices($layout,0.0,0.0)===[0]&&
    cms_position_terrain_region_window_indices($layout,8.0,8.0)===[3]&&
    cms_position_terrain_region_window_indices($layout,4.0,4.0)===[0,1,2,3]&&
    cms_position_terrain_region_window_indices($layout,3.999999,4.000001)===[2],
    'Constant-size lattice routing at outer and interior boundaries');
$partial=$run(array_replace($route,['tiles'=>[$base['tiles'][0]]]));
regional_profile_check($partial['state']==='partial'&&end($partial['samples'])['state']==='unavailable-window'&&
    end($partial['samples'])['height_m']===null&&end($partial['samples'])['window_indices']===[],'Unselected window is not a zero elevation');
$outside=$route;$outside['waypoints'][]=['latitude'=>'0','longitude'=>'-179.95'];
$outside=$run($outside);
regional_profile_check(end($outside['samples'])['state']==='outside','Outside region distinct from unavailable window');
$gap=$route;$gap['tiles'][0]['terrain']['grid']['values_m'][0][2]=null;
$g=$run($gap);
regional_profile_check($g['state']==='partial'&&$g['metrics']['adjacent_available_pairs']<count($g['samples'])-1&&
    (float)$g['metrics']['sampled_ascent_m']<8.0,'No statistics bridging a hole');
$bad=$route;$bad['tiles'][1]['terrain']['grid']['values_m'][4][0]='99';
regional_profile_reject(fn()=>$run($bad),'Conflicting seam outside sampled route');
$bad=$route;$bad['tiles'][1]['terrain']['grid']['values_m'][4][0]=null;
regional_profile_reject(fn()=>$run($bad),'Missing versus known seam outside sampled route');
$bad=$route;$bad['tiles'][1]['terrain']['model_id']='other';
regional_profile_reject(fn()=>$run($bad),'Mixed models');
$bad=$route;$bad['tiles'][1]['index']=0;
regional_profile_reject(fn()=>$run($bad),'Duplicate index');
$bad=$route;$bad['tiles'][1]['terrain']['grid']['longitude_west']='-179.99';
regional_profile_reject(fn()=>$run($bad),'Wrong window');
$cross=$base+['waypoints'=>[['latitude'=>'0.01','longitude'=>'-180'],['latitude'=>'0.03','longitude'=>'-180']],
    'station_step_m'=>'1000','half_width_m'=>'2000','samples_per_side'=>2];
$c=cms_core_api_call('block.position.terrain_region_cross_sections',$cross,null,1);
regional_profile_check($c['state']==='complete'&&count($c['sections'])>=2,'Cross sections across both windows');
foreach($c['sections'] as $section) {
    $v=$section['samples'];
    regional_profile_check($v[0]['window_indices']===[0]&&$v[2]['window_indices']===[0,1]&&$v[4]['window_indices']===[1]&&
        $section['metrics']['available_samples']===5,'Signed offsets and seam source identities');
}
$empty=$base;
foreach($empty['tiles'] as &$tile) $tile['terrain']['grid']['values_m']=array_fill(0,5,array_fill(0,5,null));
unset($tile);
$e=$run(array_replace($route,['tiles'=>$empty['tiles']]));
regional_profile_check($e['state']==='unavailable'&&$e['metrics']['available_samples']===0&&
    $e['metrics']['minimum_sample_index']===null&&$e['metrics']['maximum_height_m']===null&&
    $e['metrics']['maximum_ascent_grade_percent']===null&&$e['metrics']['steepest_slope_degrees']===null,
    'Empty region is explicit; no invented slope');
$gapMetrics=cms_position_terrain_profile_metrics([
    ['state'=>'ok','height_m'=>'10','distance_m'=>'0'],['state'=>'nodata','height_m'=>null,'distance_m'=>'1'],
    ['state'=>'ok','height_m'=>'1000','distance_m'=>'2'],['state'=>'ok','height_m'=>'1001','distance_m'=>'12']]);
regional_profile_check($gapMetrics['adjacent_available_pairs']===1&&$gapMetrics['maximum_ascent_grade_percent']==='10'&&
    $gapMetrics['steepest_from_sample_index']===2&&$gapMetrics['steepest_to_sample_index']===3,
    'A missing sample cannot create an extreme slope across a gap');
$flat=cms_position_terrain_profile_metrics([['state'=>'ok','height_m'=>'7','distance_m'=>'0'],
    ['state'=>'ok','height_m'=>'7','distance_m'=>'1']]);
regional_profile_check($flat['maximum_ascent_grade_percent']==='0'&&$flat['maximum_descent_grade_percent']==='0'&&
    $flat['steepest_slope_degrees']==='0','Known flat interval differs from no available pairs');
// Regional horizon uses the same physical angles as a single equivalent
// mosaic; the selected window ownership remains independent of the mesh.
$horizon=$base+['observer'=>['latitude'=>'0','longitude'=>'179.98','height_m'=>'30'],
    'azimuths_degrees'=>['90'],'distances_m'=>['100','3000','5000']];
$hRun=static fn(array $in):array=>cms_core_api_call('block.position.terrain_region_horizon',$in,null,1);
$h=$hRun($horizon);$ray=$h['rays'][0];$samples=$ray['samples'];
regional_profile_check($h['state']==='sampled-complete'&&$h['observer_window_indices']===[0]&&
    $samples[0]['window_indices']===[0]&&$samples[1]['window_indices']===[1]&&
    $samples[2]['window_indices']===[1]&&count($h['references'])===2,'Horizon traverses antimeridian and windows');
regional_profile_check($h===$hRun(array_replace($horizon,['tiles'=>array_reverse($base['tiles'])])),
    'Regional horizon is deterministic under input ordering');
$mosaic=cms_core_api_call('block.position.terrain_mosaic',['tiles'=>array_column($base['tiles'],'terrain'),
    'anchor_longitude'=>$base['anchor_longitude']],null,1);
$single=cms_core_api_call('block.position.terrain_horizon',['terrain'=>$mosaic['terrain'],
    'observer'=>$horizon['observer'],'azimuths_degrees'=>$horizon['azimuths_degrees'],
    'distances_m'=>$horizon['distances_m']],null,1);
foreach($samples as $i=>$s) regional_profile_check(
    abs((float)$s['elevation_degrees']-(float)$single['rays'][0]['samples'][$i]['elevation_degrees'])<1e-8,
    'Physical horizon equals equivalent single-grid result');
$gapH=$hRun(array_replace($horizon,['tiles'=>[$base['tiles'][0]]]));
regional_profile_check($gapH['state']==='sampled-partial'&&
    $gapH['rays'][0]['samples'][1]['state']==='unavailable-window'&&
    $gapH['rays'][0]['samples'][1]['sampled_line_state']==='unknown','Missing window cannot certify clearance');
$below=$horizon;$below['observer']['height_m']='0';$below=$hRun($below);
regional_profile_check($below['state']==='observer-below-sampled-surface'&&$below['rays']===[],
    'Below-surface observer receives no horizon');
$ridge=$horizon;$ridge['observer']['height_m']='11';$ridge['distances_m']=['1100','3300','5000'];
foreach($ridge['tiles'] as &$t) {
    $t['terrain']['grid']['values_m']=array_fill(0,5,array_fill(0,5,'10'));
    if($t['index']===0) foreach($t['terrain']['grid']['values_m'] as &$line) $line[3]='300';
    unset($line);
}
unset($t);
$ridgeResult=$hRun($ridge);$rs=$ridgeResult['rays'][0]['samples'];
regional_profile_check($rs[0]['sampled_line_state']==='above-earlier-sampled-angles'&&
    $rs[1]['sampled_line_state']==='below-earlier-sampled-angle'&&
    $rs[2]['sampled_line_state']==='below-earlier-sampled-angle','Earlier sampled ridge blocks later angle comparison');
$bad=$horizon;$bad['tiles'][1]['terrain']['grid']['values_m'][4][0]='99';
regional_profile_reject(fn()=>$hRun($bad),'Horizon validates seams outside all requested rays');
// Compare several directions against a single prepared regional lattice.
$radialInput=array_intersect_key($ridge,array_flip(['region','anchor_longitude','window_rows','window_columns','tiles','distances_m']));
$q=['id'=>0,'observer'=>$ridge['observer'],'azimuth_degrees'=>'90','altitude_degrees'=>'5'];
$radialInput['queries']=[$q,array_replace($q,['id'=>1,'altitude_degrees'=>'45'])];
$rayRun=static fn(array $in):array=>cms_core_api_call('block.position.terrain_region_ray_checks',$in,null,1);
$radial=$rayRun($radialInput);
regional_profile_check(array_column($radial['queries'],'state')===['sampled-obstructed','sampled-clear']&&
    $radial['requested_samples']===6&&$radial['queries'][0]['peak_window_indices']===[0],
    'Known ridge and sampled clearance preserve peak provenance');
// Repeated exact rays with independent altitude comparisons retain their
// input order, including an intervening different azimuth/observer. Compare
// complete output rows with independently executed single-query requests.
$distinct=array_replace($q,['id'=>7,'azimuth_degrees'=>'270']);
$reused=array_replace($q,['id'=>8,'altitude_degrees'=>'45']);
$lower=array_replace($q,['id'=>9,'observer'=>array_replace($q['observer'],['height_m'=>'0'])]);
$queries=[$q,$distinct,$reused,$lower];
foreach([$ridge['tiles'],[$ridge['tiles'][0]]] as $tiles) {
    $input=array_replace($radialInput,['queries'=>$queries,'tiles'=>$tiles]);
    $combined=$rayRun($input);
    regional_profile_check($combined['requested_samples']===count($queries)*count($input['distances_m']),
        'Logical budget is not reduced by repeated ray optimization');
    foreach($queries as $i=>$query)
        regional_profile_check($combined['queries'][$i]===$rayRun(array_replace($input,['queries'=>[$query]]))['queries'][0],
            'Exact repeated and independent ray output parity');
}
$partialRays=$rayRun(array_replace($radialInput,['tiles'=>[$ridge['tiles'][0]]]));
regional_profile_check(array_column($partialRays['queries'],'state')===['sampled-obstructed','unknown'],
    'Missing window cannot certify clearance but known obstruction remains');
$contact=$radial['queries'][0]['maximum_sampled_altitude_degrees'];
$equalRay=$rayRun(array_replace($radialInput,['queries'=>[array_replace($q,['altitude_degrees'=>$contact])]]));
regional_profile_check($equalRay['queries'][0]['state']==='sampled-contact','Sampled tangent is not certified clearance');
$belowQ=$q;$belowQ['observer']['height_m']='0';
regional_profile_check($rayRun(array_replace($radialInput,['queries'=>[$belowQ]]))['queries'][0]['state']==='unknown',
    'Below-surface observer cannot certify shadows');
regional_profile_check($rayRun(array_replace($radialInput,['queries'=>[]]))['requested_samples']===0,'Empty batch validates input');
regional_profile_reject(fn()=>$rayRun(array_replace($radialInput,['queries'=>[$q,$q]])),'Duplicate directional id');
regional_profile_reject(fn()=>$rayRun(array_replace($radialInput,['distances_m'=>['100','99']])),'Unordered distances');
regional_profile_reject(fn()=>$rayRun(array_replace($radialInput,['queries'=>[],'distances_m'=>[]])),'Empty batch still validates distances');
// The prepared horizon ray must use the exact same destinations as the
// independent scalar geodesic API, including unavailable DEM stations.
$coordinateChecks=0;
foreach([['0','179.98'],['-0','180'],['51.4779','-0.123'],
    ['-51.4779','179.99999'],['89.9999','-179.99999'],['-89.9999','179.99999']] as [$lat,$lon]) {
    $fixture=array_replace($horizon,['observer'=>['latitude'=>$lat,'longitude'=>$lon,'height_m'=>'30'],
        'azimuths_degrees'=>['-0','45','90','135','180','225','270','359.9999'],
        'distances_m'=>['1','1234.5','20000','500000']]);
    $result=$hRun($fixture);
    regional_profile_check($result['requested_samples']===32&&count($result['rays'])===8,'Prepared ray retains the logical sample budget');
    foreach($result['rays'] as $ray)foreach($ray['samples'] as $sample){
        $expected=cms_core_api_call('block.position.geodesic_direct',[
            'ellipsoid'=>'WGS84','latitude'=>$lat==='-0'?'0':$lat,'longitude'=>$lon,
            'azimuth'=>$ray['azimuth_degrees'],'distance_m'=>$sample['distance_m']],null,1);
        regional_profile_check($sample['latitude']===$expected['latitude']&&$sample['longitude']===$expected['longitude'],
            'Prepared radial point equals scalar WGS84 geodesic destination');
        ++$coordinateChecks;
    }
}
regional_profile_check($coordinateChecks===192,'All radial point cases exercised');
echo "POSITION_TERRAIN_REGION_PROFILES=PASS checks=$n radial_points=$coordinateChecks\n";
