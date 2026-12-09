<?php
// SPDX-License-Identifier: MIT
// Independent native technical-block regression.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/block-datasets.php';
require_once dirname(__DIR__).'/system/core/visualizer/sky-projection.php';
require_once dirname(__DIR__).'/system/core/visualizer/sky-terrain.php';
function sky_dataset_check(bool $ok,string $why): void {if(!$ok) throw new LogicException($why);}
$db=cms_db_connect(':memory:');
cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$obs=['latitude'=>'0','longitude'=>'0','height_m'=>'20'];
$tile=['model_id'=>'fixture','revision'=>'r1','source_sha256'=>str_repeat('b',64),'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
    'grid_registration'=>'point','vertical_accuracy_m'=>null,
    'grid'=>['latitude_south'=>'-0.02','longitude_west'=>'-0.02','latitude_step'=>'0.02','longitude_step'=>'0.02',
        'periodic_longitude'=>false,'values_m'=>array_fill(0,3,array_fill(0,3,'10'))]];
$terrain=['format'=>1,'operation'=>'block.position.terrain_horizon','version'=>1,
    'provenance'=>['source'=>'synthetic terrain fixture','sha256'=>str_repeat('b',64)],
    'data'=>['terrain'=>$tile],'probe'=>['observer'=>$obs,'azimuths_degrees'=>['0','90'],'distances_m'=>['100','500']]];
$bytes=json_encode($terrain,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);$digest=hash('sha256',$bytes);
cms_block_dataset_install($db,$bytes,$digest);
$input=['mode'=>'topocentric-geometric','observer'=>$obs];
$selection=['sha256'=>$digest,'radius_m'=>'1000'];
$horizon=cms_visualizer_sky_installed_horizon($db,$input,$selection);
sky_dataset_check($horizon['observer']===$obs&&$horizon['state']==='sampled-complete'&&count($horizon['rays'])===72&&
    $horizon['available_samples']===$horizon['requested_samples'],'Installed terrain and exact observer');
$surface=cms_visualizer_sky_installed_surface($db,$input,$selection);
$mesh=$surface['mesh'];
sky_dataset_check($surface['dataset_sha256']===$digest&&$mesh['origin']===$obs&&$mesh['state']==='complete'&&
    count($mesh['faces'])===8&&$mesh['stride']===1,'Same installed source supplies physical surface');
$below=$input;$below['observer']['height_m']='0';
sky_dataset_check(cms_visualizer_sky_installed_horizon($db,$below,$selection)['state']==='observer-below-sampled-surface',
    'Below terrain is not a geometric fallback');
try {
    cms_visualizer_sky_installed_horizon($db,$input,['sha256'=>str_repeat('0',64),'radius_m'=>'1000']);
    throw new LogicException('Missing dataset was accepted');
} catch(DomainException $e) {}
// The site selects only a reviewed, currently display-enabled source.
// The geometry fixture is deliberately synthetic and never installed on a live site.
require_once dirname(__DIR__).'/system/core/geodata-catalog.php';
$heightEnvelope=['format'=>1,'operation'=>'block.position.terrain_heights','version'=>1,
    'provenance'=>$terrain['provenance'],'data'=>['terrain'=>$tile],
    'probe'=>['points'=>[['latitude'=>'0','longitude'=>'0']]]];
$raw=json_encode($heightEnvelope,JSON_THROW_ON_ERROR);$heightDigest=hash('sha256',$raw);
cms_block_dataset_install($db,$raw,$heightDigest);
$record=['format'=>1,'sources'=>[['id'=>'fixture-dem','kind'=>'terrain-heights','valid_until'=>2000,
    'allow_display'=>true,'dataset_sha256'=>$heightDigest,'license'=>'fixture','attribution'=>'Synthetic fixture']]];
$raw=json_encode($record,JSON_THROW_ON_ERROR);$catalogue=hash('sha256',$raw);
cms_geodata_catalog_replace($db,$raw,$catalogue,hash('sha256',''));
$full=$input+['start_utc'=>1704067200,'end_utc'=>1704074400,'step_seconds'=>900,'bodies'=>['sun']];
$review=cms_visualizer_sky_catalogue_observation($db,$full,'1000','2',1000);
sky_dataset_check($review!==null&&$review['input']['observer']['height_m']==='12'&&
    $review['source']['dataset_sha256']===$heightDigest&&$review['profile']['observer']===$review['input']['observer']&&
    $review['terrain']['mesh']['origin']===$review['input']['observer']&&
    $review['terrain_coverage']['available_samples']===$review['profile']['available_samples']&&
    $review['terrain_coverage']['complete_rays']===72&&
    preg_match('/^[a-f0-9]{64}$/D',$review['terrain_plan_sha256']),'Automatic DEM height and one source identity');
$rows=cms_visualizer_sky_section($review['profile'],90);
sky_dataset_check(count($rows)===17&&$rows[8]['distance_m']==='0'&&$rows[8]['height_m']==='10'&&
    (float)$rows[0]['distance_m']===-1000.0&&(float)$rows[count($rows)-1]['distance_m']===1000.0,
    'Opposing exact radial samples through the observer');
sky_dataset_check(cms_visualizer_sky_catalogue_observation($db,$full,'1000','2',2000)===null,
    'Expired source unavailable');
$outside=$full;$outside['observer']['latitude']='10';
sky_dataset_check(cms_visualizer_sky_catalogue_observation($db,$outside,'1000','2',1000)===null,
    'No coverage is not synthetic zero-height terrain');
$scan=['state'=>'sampled-complete','gaps'=>[],'start_utc'=>0,'end_utc_exclusive'=>100,
    'initial_above'=>false,'final_above'=>false,'events'=>[
        ['kind'=>'appearance','from_epoch'=>19,'to_epoch'=>20],['kind'=>'disappearance','from_epoch'=>79,'to_epoch'=>80]]];
sky_dataset_check(cms_visualizer_sky_daylight($scan)===60,'Duration from sampled transitions');
$scan['gaps']=[['from_epoch'=>40,'to_epoch'=>50]];
sky_dataset_check(cms_visualizer_sky_daylight($scan)===null,'Unknown daylight is not darkness');
// Section calculation keeps the native terrain ray kernel and shares one
// physical equatorial direction. This synthetic ephemeris is test-only.
$ctx=CmsCoreApiContext::session($db);
$epoch=cms_visualizer_sky_section_epoch($full,'');
sky_dataset_check($epoch===$full['start_utc']+3600&&
    cms_visualizer_sky_section_epoch($full,gmdate('Y-m-d\\TH:i:s',$full['end_utc']-1))===$full['end_utc']-1,
    'Section UTC is a real observer track frame, including last second');
foreach([gmdate('Y-m-d\\TH:i:s',$epoch+1),'2024-02-30T00:00:00',gmdate('Y-m-d\\TH:i:s',$full['end_utc'])] as $wrong) {
    try {cms_visualizer_sky_section_epoch($full,$wrong);throw new LogicException('Invalid section epoch accepted.');}
    catch(InvalidArgumentException $e) {}
}
$eq=['utc'=>$epoch,'engine'=>['provider'=>'fixture'],'gast_degrees'=>'0','positions'=>[
    ['body'=>'sun','right_ascension_degrees'=>'45','declination_degrees'=>'0','distance_km'=>'149597870.7']]];
$checked=cms_visualizer_sky_section_solar_projection($rows,$tile,['25','50','100'],$eq,$ctx);
sky_dataset_check($checked['utc']===$epoch&&$checked['section_sha256']===hash('sha256',cms_visualizer_dataset_bytes($rows))&&
    count($checked['rows'])===count($rows)&&$checked['boundaries']===[],'Section receipt and exact station count');
foreach($checked['rows'] as $i=>$r) {
    sky_dataset_check($r['distance_m']===$rows[$i]['distance_m']&&$r['height_m']===$rows[$i]['height_m']&&
        $r['solar_state']==='sampled-clear'&&$r['available_samples']===3&&
        (float)$r['sampled_clearance_degrees']>0,'Known daylight at native sampled station');
}
$eq['positions'][0]['right_ascension_degrees']='135';
$night=cms_visualizer_sky_section_solar_projection($rows,$tile,['25','50','100'],$eq,$ctx);
sky_dataset_check(count(array_filter($night['rows'],static fn($r)=>$r['solar_state']==='sampled-obstructed'))===count($rows),
    'Known obstruction is not an unknown point');
$eq['positions'][0]['right_ascension_degrees']='45';
$gap=cms_visualizer_sky_section_solar_projection($rows,$tile,['5000'],$eq,$ctx);
sky_dataset_check(count(array_filter($gap['rows'],static fn($r)=>$r['solar_state']==='unknown'))===count($rows)&&
    !$gap['boundaries'],'No coverage never becomes dark or clear');
$regional=cms_visualizer_sky_tile_region($tile);
$regionalCheck=cms_visualizer_sky_section_solar_projection($rows,null,['25','50','100'],$eq,$ctx,$regional);
sky_dataset_check($regionalCheck['rows']===$checked['rows']&&$regionalCheck['references']===$checked['references'],
    'The section consumes the same native regional ray API with an explicit regional input');
$sample=$checked['rows'];
$sample[0]['solar_state']='sampled-obstructed';$sample[2]['solar_state']='unknown';
$sample[3]['solar_state']='sampled-obstructed';
$brackets=cms_visualizer_sky_section_boundaries(array_slice($sample,0,5));
sky_dataset_check(count($brackets)===2&&$brackets[0]['from_m']===$rows[0]['distance_m']&&
    $brackets[1]['from_m']===$rows[3]['distance_m'],'Do not bridge unknown interval');
$labels=['title'=>'Solar section','description'=>'Sampled station overlay','distance'=>'Distance (m)','height'=>'Height (m)',
    'sampled-clear'=>'Clear','sampled-obstructed'=>'Obstructed','sampled-contact'=>'Contact','unknown'=>'Unknown'];
$chart=cms_visualizer_sky_section_solar_chart($checked,$labels);
sky_dataset_check($chart!==null&&count($chart['links'])===2*count($rows)&&
    count(array_filter($chart['links'],static fn($r)=>$r['column']==='sampled-clear'))===count($rows),
    'The height profile and colored markers use identical station rows');
echo "ASTRO_SKY_TERRAIN_DATASET=PASS\n";
