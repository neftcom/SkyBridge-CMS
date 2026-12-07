<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('block_api_check')) exit(2);

// Terrain shares the existing geographic scalar interpolation kernel.
// Orthometric heights remain in their stated datum; no implicit shift.
$terrain=['model_id'=>'synthetic-terrain','revision'=>'v1','source_sha256'=>str_repeat('a',64),'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'orthometric','vertical_datum'=>'fixture-msl',
    'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>[
        'latitude_south'=>'10','longitude_west'=>'170','latitude_step'=>'10','longitude_step'=>'10',
        'periodic_longitude'=>false,'values_m'=>[['1000','2000','3000'],['3000','4000',null],['5000','6000','7000']]]];
$terrainPoints=[$pt(175,15),$pt(180,20),$pt(-175,15),$pt(175,5),$pt(-170,30)];
$r=$p('terrain_heights',['terrain'=>$terrain,'points'=>$terrainPoints]);
block_api_check($r['reference']['vertical_datum']==='fixture-msl'&&
    array_column($r['samples'],'state')===['ok','ok','nodata','outside','ok']&&
    array_column($r['samples'],'height_m')===['2500','4000',null,null,'7000'],'Terrain interpolation and datum provenance');
foreach([['grid_registration'=>'area'],['horizontal_frame'=>'EPSG:3857'],['source_kind'=>'unknown'],
    ['source_sha256'=>'unverified'],['vertical_accuracy_m'=>'-1'],['vertical_datum'=>'WGS84-ellipsoid']] as $bad)
    block_api_reject(fn()=>$p('terrain_heights',['terrain'=>array_replace($terrain,$bad),'points'=>$terrainPoints]));
$localTerrain=array_replace($terrain,['vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid','grid'=>[
    'latitude_south'=>'-0.1','longitude_west'=>'-0.1','latitude_step'=>'0.1','longitude_step'=>'0.1',
    'periodic_longitude'=>false,'values_m'=>array_fill(0,3,['0','0','0'])]]);
$observer=['latitude'=>'0','longitude'=>'0','height_m'=>'10'];
$input=['terrain'=>$localTerrain,'observer'=>$observer,'azimuths_degrees'=>['0','90','180','270'],'distances_m'=>['100','1000','10000']];
$r=$p('terrain_horizon',$input);
block_api_check($r['state']==='sampled-complete'&&$r['coverage']==='sampled-terrain-points-only'&&
    $r['observer_height_above_surface_m']==='10'&&$r['requested_samples']===12&&$r['available_samples']===12,'Flat sampled terrain coverage');
foreach($r['rays'] as $ray) {
    block_api_check($ray['state']==='sampled-complete'&&count($ray['samples'])===3&&
        (float)$ray['maximum_sampled_altitude_degrees']<0.0,'Curvature and observer height');
    $peak=$ray['samples'][$ray['peak_index']];
    block_api_check($peak['elevation_degrees']===$ray['maximum_sampled_altitude_degrees'],'Sampled peak evidence');
}
foreach($r['rays'][1]['samples'] as $sample) {
    $theta=(float)$sample['distance_m']/6378137.0;
    $expected=rad2deg(atan2(6378137.0*cos($theta)-6378147.0,6378137.0*sin($theta)));
    block_api_check($near($sample['elevation_degrees'],$expected,1e-8)&&$near($sample['bearing_degrees'],90,1e-8),'Independent equatorial curvature');
}
$ridge=$localTerrain;$ridge['grid']['values_m']=[['0','0','1000'],['0','0','1000'],['0','0','1000']];
$r=$p('terrain_horizon',array_replace($input,['terrain'=>$ridge]));
block_api_check((float)$r['rays'][1]['maximum_sampled_altitude_degrees']>0.0&&
    (float)$r['rays'][3]['maximum_sampled_altitude_degrees']<0.0,'East ridge versus west flat horizon');
$missing=$localTerrain;$missing['grid']['values_m'][1][2]=null;
$r=$p('terrain_horizon',array_replace($input,['terrain'=>$missing]));
block_api_check($r['state']==='sampled-partial'&&$r['rays'][1]['state']==='unavailable'&&
    $r['rays'][1]['maximum_sampled_altitude_degrees']===null,'No zero substitution for missing terrain');
$r=$p('terrain_horizon',array_replace($input,['observer'=>array_replace($observer,['height_m'=>'-1'])]));
block_api_check($r['state']==='observer-below-sampled-surface'&&$r['rays']===[],'Observer not silently moved');
$seam=$localTerrain;$seam['grid']['longitude_west']='179.8';$seam['grid']['longitude_step']='0.2';
$r=$p('terrain_horizon',array_replace($input,['terrain'=>$seam,
    'observer'=>['latitude'=>'0','longitude'=>'179.99','height_m'=>'10'],'azimuths_degrees'=>['90']]));
block_api_check($r['state']==='sampled-complete'&&(float)$r['rays'][0]['samples'][2]['longitude']< -179.9,'Terrain sampling across antimeridian');
foreach([['terrain'=>$terrain],['observer'=>array_replace($observer,['latitude'=>'90'])],['distances_m'=>['0']],
    ['distances_m'=>['100','100']],['azimuths_degrees'=>['360']],['azimuths_degrees'=>['90','0']],
    ['azimuths_degrees'=>array_map('strval',range(0,179)),'distances_m'=>array_map('strval',range(1,12))]] as $bad)
    block_api_reject(fn()=>$p('terrain_horizon',array_replace($input,$bad)));
foreach(['terrain_heights','terrain_horizon'] as $name) {
    $def=cms_core_api_definitions()['block.position.'.$name];
    block_api_check($def['dataset_fields']===['terrain']&&!isset($def['calculation']),'Reviewed terrain dataset binding without external grant');
}
echo "POSITION_TERRAIN_HORIZON=PASS\n";

// Normalize source nodes using the existing geoid interpolation and the
// same prepared terrain tile contract accepted by terrain_horizon.
$orthometric=$localTerrain;
$orthometric['vertical_reference']='orthometric';$orthometric['vertical_datum']='fixture-msl';
$orthometric['vertical_accuracy_m']='3';$orthometric['grid']['values_m']=array_fill(0,3,['100','100','100']);
$geoid=['model_id'=>'fixture-geoid','revision'=>'v1','horizontal_frame'=>'EPSG:4979',
    'vertical_datum'=>'fixture-msl','tide_system'=>'tide_free','grid'=>[
        'latitude_south'=>'-0.1','longitude_west'=>'-0.1','latitude_step'=>'0.2','longitude_step'=>'0.2',
        'periodic_longitude'=>false,'values_m'=>[['10','20'],['30','40']]]];
$normalize=['terrain'=>$orthometric,'geoid'=>$geoid,'terrain_tide_system'=>'tide_free','geoid_source_sha256'=>str_repeat('b',64)];
$r=$p('terrain_normalize',$normalize);$converted=$r['terrain'];
block_api_check($r['state']==='complete'&&$r['total_nodes']===9&&$r['counts']['converted']===9&&
    $converted['vertical_reference']==='ellipsoidal'&&$converted['vertical_datum']==='WGS84-ellipsoid'&&
    $converted['vertical_accuracy_m']===null&&$converted['source_sha256']===$orthometric['source_sha256'],'Normalized reference and conservative accuracy');
block_api_check($r===$p('terrain_normalize',$normalize)&&$converted['revision']==='normalized-sha256:'.$r['input_sha256']&&
    $converted['grid']['values_m']===[['110','115','120'],['120','125','130'],['130','135','140']],'Shared geoid interpolation at terrain nodes');
$horizon=$p('terrain_horizon',array_replace($input,['terrain'=>$converted,'observer'=>array_replace($observer,['height_m'=>'130'])]));
block_api_check($horizon['state']==='sampled-complete'&&$horizon['observer_height_above_surface_m']==='5','Normalized tile feeds existing horizon operation');
$missing=$normalize;$missing['terrain']['grid']['values_m'][0][0]=null;$missing['geoid']['grid']['values_m'][1][1]=null;
$r=$p('terrain_normalize',$missing);
block_api_check($r['state']==='partial'&&$r['counts']['terrain_nodata']===1&&$r['counts']['geoid_nodata']===4&&
    array_sum($r['counts'])===9&&$r['terrain']['grid']['values_m'][0][0]===null&&$r['terrain']['grid']['values_m'][2][2]===null,'Missing nodes remain missing');
$outside=$normalize;$outside['geoid']['grid']['latitude_south']='20';
$r=$p('terrain_normalize',$outside);
block_api_check($r['state']==='unavailable'&&$r['counts']['geoid_outside']===9,'Missing coverage cannot become a zero geoid');
$high=$normalize;$high['terrain']['grid']['values_m'][0][0]='12000';
$r=$p('terrain_normalize',$high);
block_api_check($r['counts']['height_outside']===1&&$r['terrain']['grid']['values_m'][0][0]===null,'Height domain is explicit');
foreach([['terrain_tide_system'=>'zero_tide'],['geoid_source_sha256'=>'missing'],
    ['terrain'=>$localTerrain],['geoid'=>array_replace($geoid,['vertical_datum'=>'other'])],
    ['geoid'=>array_replace($geoid,['horizontal_frame'=>'ITRF2014'])]] as $bad)
    block_api_reject(fn()=>$p('terrain_normalize',array_replace($normalize,$bad)));
$normalizationDef=cms_core_api_definitions()['block.position.terrain_normalize'];
block_api_check(!isset($normalizationDef['calculation'],$normalizationDef['dataset_fields']),'Private vertical normalization without independent dataset query fields');
block_api_check(!isset($normalizationDef['calculation'])&&!isset($normalizationDef['dataset_fields']),'Normalization is preparation, not a single installed-dataset query');
echo "POSITION_TERRAIN_NORMALIZATION=PASS\n";

// Local mosaic: two point tiles overlap on a single meridian, null gaps
// are retained and inconsistent shared nodes must not be averaged.
$mosaicTile=$input['terrain'];$mosaicTile['grid']=['latitude_south'=>'0','longitude_west'=>'179',
    'latitude_step'=>'1','longitude_step'=>'1','periodic_longitude'=>false,'values_m'=>[['10','20'],['30','40']]];
$mosaicTile['vertical_reference']='ellipsoidal';$mosaicTile['vertical_datum']='WGS84-ellipsoid';
$mosaicNext=$mosaicTile;$mosaicNext['grid']['longitude_west']='-180';
$mosaicNext['grid']['values_m']=[['20','50'],['40','60']];
$mosaicInput=['tiles'=>[$mosaicTile,$mosaicNext],'anchor_longitude'=>'179'];
$mosaic=$p('terrain_mosaic',$mosaicInput);
block_api_check($mosaic['state']==='complete'&&$mosaic['total_nodes']===6&&
    $mosaic['terrain']['grid']['values_m']===[['10','20','50'],['30','40','60']],'Aligned terrain mosaic across antimeridian');
$sample=$p('terrain_heights',['terrain'=>$mosaic['terrain'],'points'=>[['latitude'=>'0','longitude'=>'-179']]]);
block_api_check((float)$sample['samples'][0]['height_m']===50.0,'Mosaic accepted by existing sampler');
$mosaicInput['tiles'][1]['grid']['values_m'][0][0]='21';
block_api_reject(fn()=>$p('terrain_mosaic',$mosaicInput));

