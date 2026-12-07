<?php
// SPDX-License-Identifier: MIT
// Included by the existing reviewed tile fixture before corrupt-cache checks.
if(!isset($review,$directory)||!function_exists('tile_check')) throw new LogicException('Tile fixture required.');
require_once dirname(__DIR__).'/system/core/visualizer/terrain-map-preview.php';
$terrain=['model_id'=>'map-fixture','revision'=>'r1','source_sha256'=>str_repeat('a',64),'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
    'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>['latitude_south'=>'1','longitude_west'=>'179.99',
        'latitude_step'=>'0.01','longitude_step'=>'0.01','periodic_longitude'=>false,
        'values_m'=>[['10','20','30'],['10','20','30'],['10','20','30']]]];
$request=['terrain'=>$terrain,'waypoints'=>[['latitude'=>'1.005','longitude'=>'179.991'],
        ['latitude'=>'1.005','longitude'=>'-179.991']],'max_step_m'=>'600','levels_m'=>['15','25'],
    'bands'=>[['upper'=>'15','color'=>'#44aa44'],['upper'=>'25','color'=>'#aaaa44'],['upper'=>'40','color'=>'#996644']],
    'surface_opacity'=>'0.4','profile_title'=>'Route elevation','distance_label'=>'Distance (m)','height_label'=>'Elevation (m)',
    'profile_y_bounds'=>['min'=>'0','max'=>'40']];
$m=cms_geodata_terrain_preview($review,$directory,$request);
tile_check(array_column($m['map']['scene']['layers'],'id')===['tiles','height-bands','contours','route','stations','attribution']&&
    $m['coverage']['drawn_surface_faces']===8&&$m['coverage']['omitted_surface_faces']===0&&
    $m['coverage']['omitted_contour_segments']===0&&$m['coverage']['omitted_route_segments']===0&&
    $m['coverage']['linked_points']===5,'Raster, contours, relief, route and profile share one map frame.');
tile_check(substr_count($m['map']['svg'],'data:image/png;base64,')===2&&
    str_contains($m['map']['svg'],'Synthetic &amp; reviewed')&&
    str_contains($m['map']['svg'],'opacity="0.4"')&&
    str_contains($m['profile']['svg'],'Route elevation'),'Shared SVG output and attribution.');
$source=cms_visualizer_default_view($m['profile']['scene']);$target=cms_visualizer_default_view($m['map']['scene']);
$source['selected']=$m['binding']['links'][2]['source_id'];$source['selection_scene_sha256']=$m['profile']['scene_sha256'];
$linked=cms_visualizer_link_views(['source_scene'=>$m['profile']['scene'],'target_scene'=>$m['map']['scene'],
    'source_view'=>$source,'target_view'=>$target,'binding'=>$m['binding']]);
tile_check($linked['state']==='linked'&&$linked['target_view']['selected']==='station-2','Actual projected route links to its chart.');
require_once dirname(__DIR__).'/system/core/visualizer/browser-linked.php';
$pair=cms_visualizer_browser_link_models($m['profile']['scene'],array_column($m['profile']['scene']['layers'],'id'),
    $m['map']['scene'],array_column($m['map']['scene']['layers'],'id'),$m['binding']);
tile_check($pair['source']['scene_sha256']===$m['profile']['scene_sha256']&&
    $pair['target']['scene_sha256']===$m['map']['scene_sha256']&&count($pair['binding']['links'])===5,
    'Reviewed terrain composite uses the generic linked browser model.');
$missing=$request;$missing['terrain']['grid']['values_m'][1][1]=null;
$m=cms_geodata_terrain_preview($review,$directory,$missing);
tile_check($m['coverage']['missing_terrain_cells']===4&&$m['coverage']['drawn_surface_faces']===0&&
    $m['coverage']['missing_profile_points']===5&&$m['binding']['links']===[],
    'Missing heights neither create relief nor chart links.');
$bad=$request;$bad['surface_opacity']='1.1';tile_reject(fn()=>cms_geodata_terrain_preview($review,$directory,$bad));
$gap=['world_pixels'=>256,'points'=>[['state'=>'ok','x'=>'5','y'=>'12'],
    ['state'=>'ok','x'=>'250','y'=>'12'],['state'=>'outside','x'=>null,'y'=>null],
    ['state'=>'ok','x'=>'18','y'=>'12'],['state'=>'ok','x'=>'19','y'=>'12']]];
$gapSamples=array_fill(0,5,['height_m'=>'20']);
$paths=cms_geodata_overlay_route($gapSamples,$gap);
tile_check($paths['omitted']===3&&$paths['outside_points']===1&&count($paths['layers'][0]['features'])===1&&
    array_keys($paths['marker_ids'])===[0,1,3,4],'No fabricated connection across seam or unavailable map point.');
echo "GEODATA_TERRAIN_MAP=PASS\n";
