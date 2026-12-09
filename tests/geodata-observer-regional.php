<?php
// SPDX-License-Identifier: MIT
// Native multi-window coverage and view detail, synthetic inputs only.
// The shared fixtures include the independent single-source checks.
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/geodata-observer-terrain.php';
require_once dirname(__DIR__).'/system/core/visualizer/sky-projection.php';
require_once dirname(__DIR__).'/system/core/visualizer/sky-terrain.php';
$quadrants=[];
foreach(['-0.01','0'] as $y=>$south)foreach(['-0.01','0'] as $x=>$west) {
    $id='region-'.$y.$x;
    $quadrants[]=observer_plan_fixture($db,$id,[
        'latitude_south'=>$south,'longitude_west'=>$west,
        'latitude_step'=>'0.0001','longitude_step'=>'0.0001',
        'values_m'=>array_fill(0,101,array_fill(0,101,'50'))]);
}
$revision=observer_plan_catalogue($db,[$quadrants[0]],$revision);
$single=cms_geodata_observer_terrain_plan($db,$request,$now);
observer_plan_check($single['coverage']['state']==='sampled-partial'&&!isset($single['source']['region_sha256']),
    'One quadrant cannot cover the full observation.');
$revision=observer_plan_catalogue($db,$quadrants,$revision);
$p=cms_geodata_observer_terrain_plan($db,$request,$now);
observer_plan_check($p['coverage']['state']==='sampled-complete'&&$p['coverage']['complete_rays']===72&&
    $p['coverage']['available_samples']===576&&!$p['missing']&&count($p['source']['region_sources'])===4&&
    count($p['source']['region_windows'])===4&&$p['source']['surface_height_m']==='50'&&
    !array_key_exists('tile',$p)&&!array_key_exists('regional',$p),
    'Four aligned reviewed quadrants provide a complete multi-window radial plan.');
$cacheDir=cms_geodata_region_cache_dir(false);
observer_plan_check(is_string($cacheDir)&&count(glob($cacheDir.'/[0-9a-f].json'))>0,
    'Reviewed observer uses the existing persistent window cache.');
observer_plan_check(cms_geodata_observer_terrain_plan($db,$request,$now)===$p,
    'Warm observer cache retains the exact plan identity.');
observer_plan_check(cms_geodata_observer_terrain_plan($db,$request,2000)['source']===null,
    'Warm windows cannot bypass live source expiry.');
$ctx=CmsCoreApiContext::session($db);
$input=['mode'=>'topocentric-geometric','observer'=>['latitude'=>'0','longitude'=>'0','height_m'=>'0'],
    'start_utc'=>1704067200,'end_utc'=>1704074400,'step_seconds'=>900,'bodies'=>['sun']];
$sectionRequest=['azimuth'=>90,'utc'=>1704070800];
$review=cms_visualizer_sky_catalogue_observation($db,$input,'1000','2',$now,$sectionRequest);
observer_plan_check($review!==null&&$review['profile']['algorithm']==='sampled-aligned-regional-geodesic-ecef-enu-horizon-v1'&&
    $review['input']['observer']['height_m']==='52'&&$review['profile']['observer_surface_height_m']==='50'&&
    $review['profile']['state']==='sampled-complete'&&$review['terrain']['dataset_sha256']===$p['source']['region_sha256']&&
    $review['terrain']['mesh']['selected_windows']===4&&count($review['section'])===17,
    'The regional horizon, resolved observer, physical surface and section share the source.');
$nav=$review['terrain_navigation'];$spec=$nav['spec'];
$cx=intdiv($spec['region']['columns']-1,2);$cy=intdiv($spec['region']['rows']-1,2);
$view=['column_start'=>$cx-8,'column_end'=>$cx+8,'row_start'=>$cy-8,'row_end'=>$cy+8];
$post=['sky_region_plan'=>$nav['plan_sha256'],'region_viewport'=>json_encode($view,JSON_THROW_ON_ERROR)];
$zoom=cms_visualizer_sky_catalogue_observation($db,$input,'1000','2',$now,$sectionRequest,$post);
observer_plan_check($zoom['terrain_navigation']['viewport']===$view&&
    $zoom['terrain']['mesh']['stride']<$review['terrain']['mesh']['stride']&&
    $zoom['terrain']['mesh']['viewport_state']==='complete'&&
    $zoom['terrain']['mesh']['represented_viewport_cells']===256&&
    $zoom['terrain']['mesh']['visible_windows']<=$review['terrain']['mesh']['visible_windows'],
    'The native mesh increases detail in the smaller selected viewport.');
observer_plan_check($zoom['profile']===$review['profile']&&$zoom['section']===$review['section']&&
    $zoom['solar']===$review['solar']&&$zoom['section_solar']===$review['section_solar']&&
    $zoom['terrain']['display_radius_m']===$review['terrain']['display_radius_m']&&
    $zoom['terrain_plan_sha256']===$review['terrain_plan_sha256'],
    'Viewport is display-only, with invariant scientific inputs and results.');
$stale=cms_visualizer_sky_region_navigation($spec,$nav['plan_sha256'],array_replace($post,['sky_region_plan'=>str_repeat('f',64)]));
observer_plan_check($stale['viewport']===$nav['viewport'],'Stale region identity resets the viewport.');
observer_plan_reject(fn()=>cms_visualizer_sky_region_navigation($spec,$nav['plan_sha256'],
    array_replace($post,['region_viewport'=>'{"column_start":-1,"column_end":1,"row_start":0,"row_end":1}'])));
$pan=cms_visualizer_sky_region_navigation($spec,$nav['plan_sha256'],$post+['region_navigation'=>'right']);
observer_plan_check($pan['viewport']['column_start']>$view['column_start'],'Shared native-lattice navigation moves the viewport.');
// A conflicting overlapping tile must never be merged or averaged.
$conflict=observer_plan_fixture($db,'z-conflict',[
    'latitude_south'=>'-0.01','longitude_west'=>'-0.01','latitude_step'=>'0.0001',
    'longitude_step'=>'0.0001','values_m'=>array_fill(0,101,array_fill(0,101,'51'))]);
$revision=observer_plan_catalogue($db,[...$quadrants,$conflict],$revision);
$rejected=cms_geodata_observer_terrain_plan($db,$request,$now);
observer_plan_check(!isset($rejected['source']['region_sha256'])&&$rejected['coverage']['state']==='sampled-partial',
    'Conflicting overlap leaves the reviewed single source; no blended elevation.');
$revision=observer_plan_catalogue($db,array_slice($quadrants,0,3),$revision);
$missing=cms_geodata_observer_terrain_plan($db,$request,$now);
observer_plan_check($missing['coverage']['state']==='sampled-partial'&&$missing['missing']&&
    $missing['coverage']['available_samples']<576,'An absent window never becomes clear terrain.');
observer_plan_check(cms_transaction($db,'cms_geodata_catalog_snapshot')['sha256']===$revision,
    'Observation and LOD do not change installed geodata.');
echo "GEODATA_OBSERVER_REGIONAL=PASS\n";
