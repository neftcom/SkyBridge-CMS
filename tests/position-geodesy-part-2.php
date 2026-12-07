<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('block_api_check')) exit(2);


// Position 0.1.5: explicit reference parameters and caller-supplied model tiles.
$parameter=['translation_m'=>['0.1','-0.2','0.3'],'rotation_arcsec'=>['0.01','-0.02','0.03'],'scale_ppm'=>'0.05'];
$rates=['translation_m_per_year'=>['0.002','0.003','-0.004'],'rotation_arcsec_per_year'=>['0.001','-0.002','0.003'],'scale_ppm_per_year'=>'0.004'];
$frame=['source_frame'=>'fixture-source','target_frame'=>'fixture-target','definition_id'=>'fixture:2026.1','reference_epoch'=>'2010',
    'convention'=>'position_vector','parameters'=>$parameter,'rates'=>$rates];
$original=['3657660.66','255768.55','5201382.11'];
// Independent PROJ 9.5.1 / pyproj 3.7.2 Helmert, small-angle convention.
foreach([['2010',[3657660.4013427366,255768.64260349932,5201383.037125919]],
    ['2020',[3657660.0261088237,255768.9626493356,5201383.572238046]],
    ['2000',[3657660.7765766066,255768.32255768546,5201382.502013821]]] as [$epoch,$want]) {
    $r=$p('helmert',$frame+['coordinate_epoch'=>$epoch,'direction'=>'forward','points_m'=>[$original,['0','0','0']]]);
    block_api_check($vecNear($r['points_m'][0],$want,1e-7)&&$r['target_frame']==='fixture-target'&&$r['source_frame']==='fixture-source','Independent time-dependent Helmert');
    $b=$p('helmert',$frame+['coordinate_epoch'=>$epoch,'direction'=>'inverse','points_m'=>$r['points_m']]);
    block_api_check($vecNear($b['points_m'][0],$original,1e-7)&&$vecNear($b['points_m'][1],[0,0,0],1e-9)&&$b['target_frame']==='fixture-source','Exact inverse of linearized matrix');
}
$cf=$frame;$cf['convention']='coordinate_frame';
$cf['parameters']['rotation_arcsec']=array_map(static fn($x)=>(string)(-(float)$x),$parameter['rotation_arcsec']);
$cf['rates']['rotation_arcsec_per_year']=array_map(static fn($x)=>(string)(-(float)$x),$rates['rotation_arcsec_per_year']);
$args=['coordinate_epoch'=>'2020','direction'=>'forward','points_m'=>[$original]];
block_api_check($p('helmert',$cf+$args)===$p('helmert',$frame+$args),'Rotation convention sign equivalence');
foreach([['source_frame'=>'fixture-target'],['convention'=>'unknown'],['coordinate_epoch'=>'2400'],
    ['points_m'=>[]],['parameters'=>array_replace($parameter,['rotation_arcsec'=>['61','0','0']])]] as $bad)
    block_api_reject(fn()=>$p('helmert',array_replace($frame+$args,$bad)));
$r=$p('propagate_ecef',['frame'=>'fixture-frame','motion_id'=>'measured-linear-v1','epoch_from'=>'2010','epoch_to'=>'2022.5',
    'points'=>[['position_m'=>['100','200','300'],'velocity_m_per_year'=>['0.01','-0.02','0.03']],
        ['position_m'=>['1','2','3'],'velocity_m_per_year'=>['0','0','0']]]]);
block_api_check($vecNear($r['points_m'][0],[100.125,199.75,300.375])&&$vecNear($r['points_m'][1],[1,2,3]),'Same-frame measured motion');
block_api_reject(fn()=>$p('propagate_ecef',['frame'=>'fixture-frame','motion_id'=>'linear','epoch_from'=>'1600','epoch_to'=>'2000','points'=>[['position_m'=>['1','2','3'],'velocity_m_per_year'=>['0','0','0']]]]));
$geoid=['model_id'=>'synthetic-grid','revision'=>'v1','horizontal_frame'=>'fixture-frame','vertical_datum'=>'fixture-height','tide_system'=>'zero_tide',
    'grid'=>['latitude_south'=>'10','longitude_west'=>'170','latitude_step'=>'10','longitude_step'=>'10','periodic_longitude'=>false,
        'values_m'=>[['10','20','30'],['30','40',null],['50','60','70']]]];
$hpt=static fn($lat,$lon,$h=null):array=>['latitude'=>(string)$lat,'longitude'=>(string)$lon,'height_m'=>$h===null?null:(string)$h];
$r=$p('geoid_heights',$geoid+['direction'=>'sample','points'=>[$hpt(15,175),$hpt(20,180),$hpt(15,-175),$hpt(5,175),$hpt(30,-170),$hpt(20,-170)]]);
block_api_check(array_column($r['samples'],'state')===['ok','ok','nodata','outside','ok','nodata']&&
    array_column($r['samples'],'undulation_m')===['25','40',null,null,'70',null],'Geoid interpolation, seam, exact nodes and nodata');
$r=$p('geoid_heights',$geoid+['direction'=>'to_orthometric','points'=>[$hpt(15,175,125),$hpt(20,-170,125)]]);
block_api_check($r['samples'][0]['orthometric_m']==='100'&&$r['samples'][1]['orthometric_m']===null,'No invented vertical datum value');
$r=$p('geoid_heights',$geoid+['direction'=>'to_ellipsoidal','points'=>[$hpt(15,175,100)]]);
block_api_check($r['samples'][0]['ellipsoidal_m']==='125','Height conversion inverse');
$periodic=$geoid;$periodic['grid']=['latitude_south'=>'80','longitude_west'=>'-180','latitude_step'=>'10','longitude_step'=>'90','periodic_longitude'=>true,
    'values_m'=>[['10','20','30','40'],['5','5','5','5']]];
$r=$p('geoid_heights',$periodic+['direction'=>'sample','points'=>[$hpt(80,135),$hpt(80,-135),$hpt(90,123),$hpt(85,135)]]);
block_api_check(array_column($r['samples'],'undulation_m')===['25','15','5','15'],'Periodic geoid seam and polar row');
$bad=$periodic;$bad['grid']['values_m'][1][3]='6';
block_api_reject(fn()=>$p('geoid_heights',$bad+['direction'=>'sample','points'=>[$hpt(90,0)]]));
block_api_reject(fn()=>$p('geoid_heights',$geoid+['direction'=>'to_orthometric','points'=>[$hpt(15,175)]]));
block_api_reject(fn()=>$p('geoid_heights',array_replace($geoid,['tide_system'=>'unknown'])+['direction'=>'sample','points'=>[$hpt(15,175)]]));
$r=$p('geographic_bounds',['points'=>[$pt(170,10),$pt(-170,20),$pt(175,-3),$pt(10,90)]]);
block_api_check($r===['south'=>'-3','north'=>'90','longitude_state'=>'ok','west'=>'170','east'=>'-170','span_degrees'=>'20','crosses_antimeridian'=>true],'Minimal geographic bounds at seam');
$r=$p('geographic_bounds',['points'=>[$pt(0,1),$pt(180,2)]]);
block_api_check($r['longitude_state']==='ambiguous'&&$r['span_degrees']==='180'&&$r['west']===null,'Tied longitude intervals');
$r=$p('geographic_bounds',['points'=>[$pt(123,90),$pt(-15,-90)]]);
block_api_check($r['longitude_state']==='undefined'&&$r['span_degrees']===null,'Poles have no longitude interval');
// Independent GeographicLib 2.1 unrolled longitude roots.
foreach([[170,10,-160,50,180,28.139680221759374],[-170,60,160,65,-180,62.60577117227457],
    [179,0,-179,0,180,0]] as [$a,$y,$b,$z,$seam,$latitude]) {
    $r=$p('split_geodesic_antimeridian',$ell+['points'=>[$pt($a,$y),$pt($b,$z)]])['parts'];
    block_api_check(count($r)===2&&$r[0][1]['longitude']===(string)$seam&&$r[1][0]['longitude']===(string)(-$seam)&&
        $near($r[0][1]['latitude'],$latitude,1e-7)&&$r[0][1]['latitude']===$r[1][0]['latitude'],'Actual geodesic seam root');
}
block_api_reject(fn()=>$p('split_geodesic_antimeridian',$ell+['points'=>[$pt(0,0),$pt(179.5,0)]]));
// Independent GeographicLib 2.1 geodesic signed area/perimeter references.
// Include antimeridian, polar winding, small and mid-latitude rings.
$areaReference=[
    [[ $pt(0,0),$pt(1,0),$pt(1,1),$pt(0,1)],443770.91724830196,12308778361.469452],
    [[ $pt(170,10),$pt(-170,10),$pt(-170,20),$pt(170,20)],6497155.785439912,2396553402237.116],
    [[ $pt(-120,80),$pt(0,80),$pt(120,80)],5795767.806765923,1634782820860.6875],
    [[ $pt(2,50),$pt(3,50),$pt(3,51),$pt(2,51)],364369.7208799893,7892061583.206543],
    [[ $pt(0,0),$pt(0.001,0),$pt(0.001,0.001),$pt(0,0.001)],443.7875332131202,12309.072079001264],
];
foreach($areaReference as [$ring,$perimeter,$area]) {
    $r=$p('polygon_metrics',$ell+['rings'=>[$ring]]);
    block_api_check($near($r['perimeter_m'],$perimeter,0.001)&&$near($r['signed_area_m2'],$area,max(0.05,abs($area)*2e-8)),'Independent geodesic polygon metrics');
    $b=$p('polygon_metrics',$ell+['rings'=>[array_reverse($ring)]]);
    block_api_check($near($b['signed_area_m2'],-$area,max(0.05,abs($area)*2e-8)),'Geodesic area orientation');
    $r=$p('polygon_metrics',$ell+['rings'=>[array_merge($ring,[$ring[0]]),array_reverse($ring)]]);
    block_api_check($near($r['signed_area_m2'],0,max(0.1,abs($area)*2e-8))&&$near($r['perimeter_m'],2*$perimeter,0.002),'Closed ring and algebraic accumulation');
}
foreach([[ $pt(0,0),$pt(0,0),$pt(1,1)],[ $pt(0,0),$pt(180,1),$pt(1,1)],[ $pt(0,90),$pt(1,1),$pt(2,2)]] as $ring)
    block_api_reject(fn()=>$p('polygon_metrics',$ell+['rings'=>[$ring]]));
foreach(['helmert','propagate_ecef','geoid_heights','geographic_bounds','split_geodesic_antimeridian','polygon_metrics'] as $name)
    block_api_check(!isset(cms_core_api_definitions()['block.position.'.$name]['calculation']),'Internal typed operation only');

$maxBatch=array_fill(0,512,$original);
$r=$p('helmert',$frame+['coordinate_epoch'=>'2020','direction'=>'forward','points_m'=>$maxBatch]);
block_api_check(count($r['points_m'])===512&&$r['points_m'][0]===$r['points_m'][511],'Bounded 512-point shared matrix');
$motion=['frame'=>'fixture-frame','motion_id'=>'linear','epoch_from'=>'2010','epoch_to'=>'2020',
    'points'=>array_fill(0,512,['position_m'=>['100','200','300'],'velocity_m_per_year'=>['0.01','-0.02','0.03']])];
$r=$p('propagate_ecef',$motion);
block_api_check(count($r['points_m'])===512&&$vecNear($r['points_m'][511],[100.1,199.8,300.3]),'Bounded 512-point grouped motion');
$r=$p('geoid_heights',$geoid+['direction'=>'sample','points'=>array_fill(0,512,$hpt(15,175))]);
block_api_check(count($r['samples'])===512&&$r['samples'][511]['undulation_m']==='25','Bounded 512-point geoid sampling');
$bad=$geoid;$bad['grid']['latitude_step']='1e-300';
block_api_reject(fn()=>$p('geoid_heights',$bad+['direction'=>'sample','points'=>[$hpt(10,170)]]));
$bad=$geoid;$bad['grid']['longitude_step']='1e-300';
block_api_reject(fn()=>$p('geoid_heights',$bad+['direction'=>'sample','points'=>[$hpt(10,170)]]));
$r=$p('polygon_metrics',$ell+['rings'=>[[$pt(-120,-80),$pt(0,-80),$pt(120,-80)]]]);
block_api_check($near($r['signed_area_m2'],-1634782820860.6875,32696)&&$near($r['perimeter_m'],5795767.806765923,0.001),'South polar area symmetry');

echo "POSITION_REFERENCE_FRAMES_GEOIDS_POLYGONS=PASS BATCH_LIMIT=512\n";

// Named catalogue has no implicit transformation or bundled model claim.
$cat=$p('reference_catalog',[]);
block_api_check(count($cat['crs'])===131&&count($cat['transforms'])===1&&count($cat['geoids'])===2,'Finite reference catalogue');
$ids=array_column($cat['crs'],null,'id');
block_api_check($ids['EPSG:4978']['frame']==='WGS84-ensemble'&&$ids['EPSG:9988']['frame_epoch']==='2015'&&
    $ids['EPSG:7912']['ellipsoid']==='GRS80'&&$ids['EPSG:32760']['axes']===['easting_m','northing_m'],'Explicit frame and axes');
$known=['operation_id'=>'EPSG:9991','source_crs'=>'EPSG:7789','target_crs'=>'EPSG:9988','coordinate_epoch'=>'2020','points_m'=>[['1000000','2000000','3000000']]];
$r=$p('registered_frame_transform',$known);
block_api_check($vecNear($r['points_m'][0],[1000000.00182,2000000.00224,2999999.99886],1e-8)&&
    $r['definition_id']==='EPSG:9991:2022-06-21','Pinned EPSG time-dependent parameters');
$b=$p('registered_frame_transform',array_replace($known,['source_crs'=>'EPSG:9988','target_crs'=>'EPSG:7789','points_m'=>$r['points_m']]));
block_api_check($vecNear($b['points_m'][0],[1000000,2000000,3000000],1e-8),'Pinned reverse frame');
block_api_reject(fn()=>$p('registered_frame_transform',array_replace($known,['source_crs'=>'EPSG:4978'])));
block_api_reject(fn()=>$p('registered_frame_transform',array_replace($known,['operation_id'=>'EPSG:0'])));
$models=array_column($cat['geoids'],null,'id');
block_api_check($models['EGM96']['vertical_crs']==='EPSG:5773'&&$models['EGM2008']['vertical_crs']==='EPSG:3855'&&
    $models['EGM2008']['data_state']==='external-unbundled','No model availability invention');
// Regional longitude chart: shell and a seam-crossing hole.
$outer=[$pt(170,0),$pt(-170,0),$pt(-170,20),$pt(170,20)];
$inner=[$pt(175,5),$pt(-175,5),$pt(-175,15),$pt(175,15)];
$r=$p('polygon_topology',['rings'=>[$outer,$inner],'points'=>[$pt(172,10),$pt(-178,10),$pt(180,5),$pt(-170,10),$pt(0,10),$pt(0,90)]]);
block_api_check($r['classifications']===['inside','outside','boundary','boundary','outside','outside'],'Geographic membership across seam with hole');
$pieces=$p('split_polygon_antimeridian',['rings'=>[$outer,$inner]])['polygons'];
block_api_check(count($pieces)===2&&count($pieces[0])===1&&count($pieces[1])===1,'Seam crossing hole opens into two notches');
foreach($pieces as $poly) foreach($poly as $ring) {
    $xs=array_map('floatval',array_column($ring,'longitude'));
    block_api_check(max($xs)-min($xs)<=20&&max($xs)<=180&&min($xs)>=-180,'No polygon span across rendered map');
}
// A hole wholly on one side of the seam remains a hole.
$smallHole=[$pt(172,5),$pt(174,5),$pt(174,15),$pt(172,15)];
$r=$p('split_polygon_antimeridian',['rings'=>[$outer,$smallHole]])['polygons'];
block_api_check(count($r)===2&&array_sum(array_map('count',$r))===3,'Interior hole retained on one side');
$regional=[$pt(10,0),$pt(20,0),$pt(20,10),$pt(10,10)];
$r=$p('split_polygon_antimeridian',['rings'=>[$regional]]);
block_api_check(count($r['polygons'])===1,'Single chart polygon');
foreach([[[$pt(0,80),$pt(120,80),$pt(-120,80)]],[[$pt(0,0),$pt(180,0),$pt(10,10)]],
    [[$pt(10,0),$pt(20,10),$pt(10,10),$pt(20,0)]],[$regional,[$pt(30,0),$pt(31,1),$pt(30,2)]]] as $bad)
    block_api_reject(fn()=>$p('polygon_topology',['rings'=>$bad,'points'=>[]]));
echo "POSITION_REFERENCE_CATALOG_TOPOLOGY=PASS\n";
