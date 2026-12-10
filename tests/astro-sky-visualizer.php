<?php
// SPDX-License-Identifier: MIT
// Included from the observer-track regression; no external provider needed.
require_once dirname(__DIR__).'/system/core/visualizer/sky-preview.php';
$obs=['latitude'=>'0','longitude'=>'0','height_m'=>'20'];
$identity=['provider'=>'fixture','version'=>'1','commit'=>'fixture','data_sha256'=>str_repeat('a',64),'frame'=>'fixture'];
$row=static fn(int $utc,string $alt,?string $az):array=>['utc'=>$utc,'state'=>$az===null?'vertical':'ok',
    'altitude_degrees'=>$alt,'azimuth_degrees'=>$az,'distance_km'=>'10000','enu_unit'=>['1','0','0']];
$track=['engine'=>$identity,'algorithm'=>'sampled-observer-enu-track-v1','coverage'=>'sampled-directions-only',
    'coordinate_frame'=>'WGS84-geodetic-ENU','mode'=>'topocentric-geometric','observer'=>$obs,
    'start_utc'=>100,'end_utc_exclusive'=>106,'step_seconds'=>1,'epochs'=>6,'tracks'=>[
        ['id'=>'sun','samples'=>[$row(100,'90',null),$row(101,'0','0'),$row(102,'-50','90'),
            $row(103,'0','90'),$row(104,'0','180'),$row(105,'0','270')]]]];
$opts=['title'=>'Sky & horizon','description'=>'Sampled directions','size'=>400,'minimum_altitude_degrees'=>'-30',
    'maximum_horizon_gap_degrees'=>'10','cardinal_labels'=>['N','E','S','W'],
    'series'=>[['id'=>'sun','label'=>'Sun','color'=>'#bb7722']]];
$sky=cms_visualizer_sky_preview($track,null,$opts);
track_check(count($sky['links'])===5&&$sky['body_points_omitted']===1,'Omit below-window body, keep zenith');
$objects=array_column($sky['scene']['layers'][1]['objects'],null,'id');
track_check($objects['sky-point-0-0']['cx']==='200'&&$objects['sky-point-0-0']['cy']==='200'&&
    $objects['sky-point-0-1']['cy']==='72.5'&&$objects['sky-point-0-3']['cx']==='327.5'&&
    $objects['sky-point-0-4']['cy']==='327.5'&&$objects['sky-point-0-5']['cx']==='72.5'&&
    !isset($objects['sky-point-0-2']),'Cardinal orientation and equal zenith-distance scale');
track_check(count(array_filter($objects,static fn($o)=>$o['type']==='polyline'))===2,'Track gap is not bridged');
$ref=['model_id'=>'fixture','revision'=>'r1','source_sha256'=>str_repeat('a',64),'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
    'grid_registration'=>'point','vertical_accuracy_m'=>null];
$ray=static fn($az,$alt,$state='sampled-complete')=>['azimuth_degrees'=>$az,'state'=>$state,
    'available_samples'=>$alt===null?0:1,'maximum_sampled_altitude_degrees'=>$alt,'peak_index'=>$alt===null?null:0,'samples'=>[]];
$profile=['algorithm'=>'sampled-geodesic-ecef-enu-horizon-v1','coverage'=>'sampled-terrain-points-only',
    'azimuth_reference'=>'geodetic-north-clockwise','reference'=>$ref,'observer'=>$obs,'observer_surface_state'=>'ok',
    'observer_surface_height_m'=>'10','observer_height_above_surface_m'=>'10','maximum_distance_m'=>'500',
    'requested_samples'=>5,'available_samples'=>4,'state'=>'sampled-partial',
    'rays'=>[$ray('0','10'),$ray('5','15'),$ray('10',null,'unavailable'),$ray('90','5'),$ray('95','10')]];
$sky=cms_visualizer_sky_preview($track,$profile,$opts);
track_check($sky['horizon_points_drawn']===4&&count($sky['scene']['layers'][1]['objects'])===2&&
    $sky['terrain_reference']===$ref,'Terrain gap and provenance preserved');
$bad=$profile;$bad['observer']['height_m']='21';
track_reject(fn()=>cms_visualizer_sky_preview($track,$bad,$opts));
$bad=$track;$bad['mode']='geocentric';track_reject(fn()=>cms_visualizer_sky_preview($bad,$profile,$opts));
$svg=cms_visualizer_svg($sky['scene']);
track_check($svg['scene_sha256']===$sky['scene_sha256']&&str_contains($svg['svg'],'Sky &amp; horizon'),'Common safe SVG');
echo "ASTRO_SKY_VISUALIZER=PASS\n";

require_once dirname(__DIR__).'/system/core/visualizer/sky-timeline.php';
$timeline=cms_visualizer_sky_timeline($track,$profile,$opts,
    ['altitude_title'=>'Altitude (degrees)','elapsed_seconds'=>'Elapsed seconds','description'=>'Same sampled source']);
track_check(count($timeline['timeline']['frames'])===6&&count($timeline['timeline']['frames'][2]['objects'])===1&&
    count($timeline['pair']['binding']['links'])===5,'Below-window point remains in altitude view only');
track_check($timeline['timeline']['frames'][0]['objects'][0]['object_id']==='sky-point-0-0'&&
    $timeline['engine']===$track['engine'],'Exact epoch cursor and source identity');
$labelledTrack=$track;$labelledTrack['tracks'][]=['id'=>'moon','samples'=>$track['tracks'][0]['samples']];
$labelledOpts=$opts;$labelledOpts['series']=[['id'=>'moon','label'=>'Moon','color'=>'#3344aa'],$opts['series'][0]];
$labelledTimeline=cms_visualizer_sky_timeline($labelledTrack,$profile,$labelledOpts,
    ['altitude_title'=>'Altitude','elapsed_seconds'=>'Seconds','description'=>'Sampled']);
foreach(['source'=>['sky-track-0','sky-track-1'],'target'=>['series-0','series-1']] as $side=>$ids) {
    $panel=$labelledTimeline['pair'][$side];$byId=array_column($panel['layers'],null,'id');
    track_check($byId[$ids[0]]['label']==='Sun'&&$byId[$ids[1]]['label']==='Moon',
        'Track labels follow actual body order, not style array order');
}
track_check($timeline['pair']['source']['scene_sha256']===$timeline['sky']['scene_sha256']&&
    $timeline['pair']['target']['scene_sha256']===$timeline['altitude']['scene_sha256'],'Labels preserve both source bindings');
$bad=$track;$bad['tracks'][]=['id'=>'moon','samples'=>$bad['tracks'][0]['samples']];
$bad['tracks'][1]['samples'][0]['utc']=99;
$badOpts=$opts;$badOpts['series'][]=['id'=>'moon','label'=>'Moon','color'=>'#3344aa'];
track_reject(fn()=>cms_visualizer_sky_timeline($bad,null,$badOpts,
    ['altitude_title'=>'Altitude','elapsed_seconds'=>'Seconds','description'=>'Sampled']));
echo "ASTRO_SKY_TIMELINE=PASS\n";
