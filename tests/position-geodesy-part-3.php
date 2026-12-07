<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('block_api_check')) exit(2);

// A polar cap spans every longitude; the selected hemisphere fixes the
// smaller region without a planar longitude seam or a fictitious pole edge.
$cap=[$pt(0,80),$pt(120,80),$pt(-120,80)];
$polar=['center'=>$pt(0,90),'rings'=>[$cap],'points'=>[$pt(42,90),$pt(0,80),$pt(60,70),$pt(0,-90)],'boundary_degrees'=>'0'];
$r=$p('great_circle_polygon_topology',$polar);
block_api_check($r['classifications']===['inside','boundary','outside','outside'],'Spherical north polar cap');
$south=['center'=>$pt(0,-90),'rings'=>[[$pt(0,-80),$pt(-120,-80),$pt(120,-80)]],
    'points'=>[$pt(42,-90),$pt(0,-80),$pt(60,-70),$pt(0,90)],'boundary_degrees'=>'0'];
block_api_check($p('great_circle_polygon_topology',$south)['classifications']===$r['classifications'],'South polar cap symmetry');
$across=['center'=>$pt(180,10),'rings'=>[$outer,$inner],
    'points'=>[$pt(172,10),$pt(-178,10),$pt(0,10),$outer[0]],'boundary_degrees'=>'0'];
block_api_check($p('great_circle_polygon_topology',$across)['classifications']===['inside','outside','outside','boundary'],'Spherical seam and hole');
$withPole=['center'=>$pt(0,90),'rings'=>[[$pt(0,80),$pt(90,80),$pt(123,90)]],
    'points'=>[$pt(42,90),$pt(45,88),$pt(-45,88)],'boundary_degrees'=>'0'];
block_api_check($p('great_circle_polygon_topology',$withPole)['classifications']===['boundary','inside','outside'],'Pole vertex independent of longitude');
block_api_reject(fn()=>$p('great_circle_polygon_topology',array_replace($polar,['center'=>$pt(0,-90)])));
$preview=$p('geodesic_polygon_preview',$polar+['ellipsoid'=>'WGS84','max_segment_m'=>'100000']);
block_api_check($preview['approximation']==='sampled-ellipsoid-geodesic-v1'&&$preview['sample_count']>3&&
    (float)$preview['max_step_m']<=100000&&$preview['classifications']===['inside','uncertain','outside','outside'],'Ellipsoid sampled polar contour');
$preview=$p('geodesic_polygon_preview',$across+['ellipsoid'=>'WGS84','max_segment_m'=>'250000']);
block_api_check($preview['classifications']===['inside','outside','outside','uncertain'],'Sampled ellipsoid seam and hole');
block_api_reject(fn()=>$p('geodesic_polygon_preview',$polar+['ellipsoid'=>'WGS84','max_segment_m'=>'100']));
echo "POSITION_SPHERICAL_GEODESIC_PREVIEW=PASS\n";


// The core binds the already-reviewed tile; Position still validates and
// samples it through the ordinary typed operation, without storage access.
require_once dirname(__DIR__).'/system/core/block-datasets.php';
$datasetDb=cms_db_connect(':memory:');
cms_transaction($datasetDb,static fn(PDO $db)=>cms_core_install_inside($db));
$dataset=['format'=>1,'operation'=>'block.position.geoid_heights','version'=>1,
    'provenance'=>['source'=>'synthetic geoid fixture','sha256'=>str_repeat('b',64)],
    'data'=>$geoid,'probe'=>['direction'=>'sample','points'=>[$hpt(15,175)]]];
$datasetBytes=json_encode($dataset,JSON_THROW_ON_ERROR);$datasetSha=hash('sha256',$datasetBytes);
$install=cms_block_dataset_install($datasetDb,$datasetBytes,$datasetSha);
block_api_check($install['state']==='installed'&&$install['probe_result']['samples'][0]['undulation_m']==='25','Geoid installed through common dataset storage');
$result=cms_block_dataset_run($datasetDb,'block.position.geoid_heights',$datasetSha,
    ['direction'=>'to_orthometric','points'=>[$hpt(15,175,125),$hpt(20,-170,125)]]);
block_api_check($result['dataset']['sha256']===$datasetSha&&$result['result']['samples'][0]['orthometric_m']==='100'&&
    $result['result']['samples'][1]['state']==='nodata','Installed grid and no-data match direct typed result');
block_api_reject(fn()=>cms_block_dataset_run($datasetDb,'block.position.geoid_heights',$datasetSha,
    ['direction'=>'sample','points'=>[$hpt(15,175)],'model_id'=>'forged-model']));
echo "POSITION_INSTALLED_GEOID=PASS\n";

// Local free-vector rotation is independent of origin translation.
$lv=['latitude_origin'=>'0','longitude_origin'=>'0','direction'=>'ecef_to_enu','vectors'=>[['1','0','0'],['0','1','0'],['0','0','1'],['0','0','0']]];
$got=$p('local_vectors',$lv)['vectors'];
block_api_check($got===[['0','0','1'],['1','0','0'],['0','1','0'],['0','0','0']],'ENU free-vector axes');
foreach([['51.4779','-0.1234'],['90','123'],['-90','-90']] as [$lat,$lon]) {
    $in=array_replace($lv,['latitude_origin'=>$lat,'longitude_origin'=>$lon,'vectors'=>[['1','2','3'],['-4','5','6']]]);
    $r=$p('local_vectors',$in)['vectors'];
    $b=$p('local_vectors',array_replace($in,['vectors'=>$r,'direction'=>'enu_to_ecef']))['vectors'];
    block_api_check($vecNear($b[0],['1','2','3'],1e-10)&&$vecNear($b[1],['-4','5','6'],1e-10),'Local free-vector roundtrip at '.$lat);
}
block_api_reject(fn()=>$p('local_vectors',array_replace($lv,['vectors'=>[]])));
block_api_reject(fn()=>$p('local_vectors',array_replace($lv,['vectors'=>array_fill(0,513,['0','0','1'])])));
echo "POSITION_LOCAL_VECTORS=PASS\n";


// Time scales: exact integer split representation, no provider time series.
// 2017-01-01 ordinary UTC midnight with a deliberately supplied DUT1 value.
$time=['utc'=>1483228800,'nanoseconds'=>123456789,'offsets'=>[
    'utc'=>1483228800,'nanoseconds'=>123456789,'tai_minus_utc_seconds'=>37,
    'ut1_minus_utc_nanoseconds'=>-125000000,'source'=>'fixture-offsets','revision'=>'v1']];
$r=$p('time_scales',$time);
block_api_check($r['utc']===['mjd_day'=>57754,'nanoseconds_of_day'=>123456789],'UTC split MJD');
block_api_check($r['tai']===['mjd_day'=>57754,'nanoseconds_of_day'=>37123456789],'TAI offset');
block_api_check($r['tt']===['mjd_day'=>57754,'nanoseconds_of_day'=>69307456789],'Exact 32.184 s TT offset');
block_api_check($r['ut1']===['mjd_day'=>57753,'nanoseconds_of_day'=>86399998456789],'UT1 previous day carry');
block_api_check($r['delta_t_nanoseconds']===69309000000&&$r['offsets']===$time['offsets'],'Delta T and provenance');
$end=['utc'=>1483228799,'nanoseconds'=>999999999,'offsets'=>[
    'utc'=>1483228799,'nanoseconds'=>999999999,'tai_minus_utc_seconds'=>36,'ut1_minus_utc_nanoseconds'=>1,
    'source'=>'fixture-offsets','revision'=>'v1']];
$r=$p('time_scales',$end);
block_api_check($r['utc']===['mjd_day'=>57753,'nanoseconds_of_day'=>86399999999999]&&
    $r['tai']===['mjd_day'=>57754,'nanoseconds_of_day'=>35999999999]&&
    $r['tt']===['mjd_day'=>57754,'nanoseconds_of_day'=>68183999999]&&
    $r['ut1']===['mjd_day'=>57754,'nanoseconds_of_day'=>0],'Forward carry without representing a leap-second label');
foreach([['utc'=>63071999],['utc'=>PHP_INT_MAX],['nanoseconds'=>1000000000],['nanoseconds'=>-1],
    ['offsets'=>array_replace($time['offsets'],['utc'=>1483228799])],
    ['offsets'=>array_replace($time['offsets'],['nanoseconds'=>0])],
    ['offsets'=>array_replace($time['offsets'],['ut1_minus_utc_nanoseconds'=>10000000001])],
    ['offsets'=>array_replace($time['offsets'],['tai_minus_utc_seconds'=>1001])],
    ['offsets'=>array_replace($time['offsets'],['source'=>'../unreviewed'])]] as $bad)
    block_api_reject(fn()=>$p('time_scales',array_replace($time,$bad)));
echo "POSITION_TIME_SCALES=PASS\n";

foreach(['WGS84','GRS80'] as $id) {
    $spec=$p('ellipsoid',['ellipsoid'=>$id]);
    $base=['ellipsoid'=>$id,'point_m'=>['384400000','0','0'],'direction'=>['-2','0','0']];
    $hit=$p('ellipsoid_line',$base);
    block_api_check($hit['state']==='two-points'&&count($hit['points'])===2,'Earth line intersects');
    block_api_check($near($hit['points'][0]['distance_m'],384400000-(float)$spec['semi_major_m'],1e-5)&&
        $near($hit['points'][0]['longitude'],0)&&$near($hit['points'][1]['longitude'],-180)&&
        $near($hit['points'][0]['height_m'],0,0.001),'Equatorial surface and ordered distance');
    $pole=$p('ellipsoid_line',array_replace($base,['point_m'=>['0','0','384400000'],'direction'=>['0','0','-1']]));
    block_api_check($pole['state']==='two-points'&&$pole['points'][0]['longitude']===null&&
        $near($pole['points'][0]['latitude'],90)&&$near($pole['points'][1]['latitude'],-90),'Polar surface');
    $miss=$p('ellipsoid_line',array_replace($base,['point_m'=>['384400000','7000000','0']]));
    block_api_check($miss['state']==='disjoint'&&$miss['points']===[],'Earth line misses');
    $tangent=$p('ellipsoid_line',array_replace($base,['point_m'=>['384400000',$spec['semi_major_m'],'0']]));
    block_api_check($tangent['state']==='near-tangent'&&$tangent['points']===[],'Uncertified tangent withheld');
}
echo "POSITION_ELLIPSOID_LINE=PASS\n";

// Geographic projection of the SAME cone generator points. Verify ECEF
// surface height and round-trip for two terrestrial ellipsoid models.
foreach(['WGS84','GRS80'] as $id) {
    $in=['ellipsoid'=>$id,'source_center_m'=>['149597870000','0','0'],'occluder_center_m'=>['370000000','0','0'],
        'source_radius_m'=>'695700000','occluder_radius_m'=>'1737400','samples_per_cone'=>24];
    $r=$p('tangent_cone_contours',$in);
    block_api_check($r['ellipsoid']===$id&&$r['coverage']==='sampled-generators-only','Geographic contour coverage');
    foreach($r['contours'] as $cone) foreach($cone['rays'] as $ray) {
        block_api_check($ray['state']==='hit'&&count($ray['points'])===1,'Aligned terrestrial generator');
        $geo=$ray['points'][0];
        block_api_check((float)$geo['vector_m'][0]>0&&$near($geo['height_m'],0,0.001),'First surface and residual');
        $xyz=$p('geodetic_to_ecef',['ellipsoid'=>$id,'latitude'=>$geo['latitude'],'longitude'=>$geo['longitude'],'height_m'=>'0']);
        block_api_check($vecNear($xyz['vector_m'],$geo['vector_m'],0.001),'Geographic contour round trip');
    }
}
echo "POSITION_TANGENT_CONTOURS=PASS\n";

// Separate cartographic paths; a longitude seam vertex is display-only,
// and missing rays / branch changes / poles never connect two paths.
$ray=static fn(string $branch,string $lat,?string $lon):array=>['state'=>'hit','branch'=>$branch,
    'points'=>[['latitude'=>$lat,'longitude'=>$lon]]];
$gap=['state'=>'disjoint','branch'=>null,'points'=>[]];
$paths=cms_position_geodesy_contour_paths([
    $ray('outer','10','179'),$ray('outer','12','-179'),$gap,
    $ray('inner-before-apex','15','20'),$ray('inner-after-apex','16','21'),
    $ray('outer','90',null),$gap]);
block_api_check(count($paths)===4&&array_column($paths,'branch')===
    ['outer','outer','inner-before-apex','inner-after-apex'],'Separate display runs');
block_api_check($paths[0]['points'][1]===['longitude'=>'180','latitude'=>'11']&&
    $paths[1]['points'][0]===['longitude'=>'-180','latitude'=>'11'],'Display-only seam interpolation');
$wrap=cms_position_geodesy_contour_paths([
    $ray('outer','10','30'),$gap,$ray('outer','12','20')]);
block_api_check(count($wrap)===1&&array_column($wrap[0]['points'],'longitude')===['20','30'],'Valid cyclic edge retained');
$ambiguous=cms_position_geodesy_contour_paths([$ray('outer','10','0'),$ray('outer','10','-180')]);
block_api_check(count($ambiguous)===2&&count($ambiguous[0]['points'])===1,'Ambiguous half-turn withheld');
$in=['ellipsoid'=>'WGS84','source_center_m'=>['149597870000','0','0'],'occluder_center_m'=>['370000000','0','0'],
    'source_radius_m'=>'695700000','occluder_radius_m'=>'1737400','samples_per_cone'=>24];
$preview=$p('tangent_cone_contours_refined',$in+['refinement_depth'=>3]);
$raw=$p('tangent_cone_contours',$in);
block_api_check($preview['path_model']==='sampled-linear-lonlat-preview','Display path model');
foreach($preview['contours'] as $i=>$cone) {
    block_api_check($cone['rays']===$raw['contours'][$i]['rays']&&count($cone['paths'])===1&&
        count($cone['paths'][0]['points'])===25,'Uniform sampled contour and cyclic preview');
}
echo "POSITION_REFINED_CONTOUR_PATHS=PASS\n";
