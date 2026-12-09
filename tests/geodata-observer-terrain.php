<?php
// SPDX-License-Identifier: MIT
// Native Position and reviewed-catalogue fixture, no real device location,
// external network, provider ephemeris or deployed site data.
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/calculation-fixture.php';
$source=calculation_fixture_source();
require_once $source.'/system/core/geodata-observer-terrain.php';
function observer_plan_check(bool $ok,string $label): void {
    if(!$ok)throw new LogicException($label);
}
function observer_plan_reject(callable $fn): void {
    try {$fn();}catch(InvalidArgumentException|DomainException $e){return;}
    throw new LogicException('Invalid observation plan accepted.');
}
$db=cms_db_connect(':memory:');
cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$request=['latitude'=>'0','longitude'=>'0','radius_m'=>'1000'];
$empty=hash('sha256','');$now=1000;
$p=cms_geodata_observer_terrain_plan($db,$request,$now);
observer_plan_check($p['catalogue_sha256']===$empty&&$p['source']===null&&!isset($p['tile'])&&
    $p['coverage']['state']==='unavailable'&&!$p['coverage']['origin_known']&&
    $p['coverage']['requested_samples']===576&&$p['coverage']['requested_rays']===72&&
    count($p['missing'])===577&&$p['missing'][0]['distance_m']==='0'&&
    $p['missing'][0]['azimuth_degrees']===null,'Empty catalogue has an exact missing centre and radial plan');
$last=$p['missing'][count($p['missing'])-1];
observer_plan_check($last['azimuth_degrees']==='355'&&$last['distance_m']==='1000',
    'Ordered complete radial plan');
observer_plan_reject(fn()=>cms_geodata_observer_terrain_plan($db,array_replace($request,['latitude'=>'91']),$now));
observer_plan_reject(fn()=>cms_geodata_observer_terrain_plan($db,array_replace($request,['latitude'=>'90']),$now));
observer_plan_reject(fn()=>cms_geodata_observer_terrain_plan($db,array_replace($request,['radius_m'=>'999']),$now));
observer_plan_reject(fn()=>cms_geodata_observer_terrain_plan($db,$request+['url'=>'https://example.test/'], $now));

function observer_plan_fixture(PDO $db,string $id,array $grid,string $kind='dtm',
    bool $display=true,int $expiry=2000): array {
    $sourceHash=hash('sha256',$id);
    $tile=['model_id'=>'fixture-observer','revision'=>$id,'source_sha256'=>$sourceHash,'source_kind'=>$kind,
        'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
        'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>$grid+['periodic_longitude'=>false]];
    $record=['format'=>1,'operation'=>'block.position.terrain_heights','version'=>1,
        'provenance'=>['source'=>'synthetic observer plan fixture','sha256'=>$sourceHash],
        'data'=>['terrain'=>$tile],'probe'=>['points'=>[['latitude'=>$grid['latitude_south'],'longitude'=>$grid['longitude_west']]]]];
    $bytes=json_encode($record,JSON_THROW_ON_ERROR);
    $digest=hash('sha256',$bytes);cms_block_dataset_install($db,$bytes,$digest);
    return ['id'=>$id,'kind'=>'terrain-heights','valid_until'=>$expiry,'allow_display'=>$display,
        'dataset_sha256'=>$digest,'license'=>'fixture','attribution'=>'Synthetic reviewed grid'];
}
function observer_plan_catalogue(PDO $db,array $sources,string $before): string {
    $bytes=json_encode(['format'=>1,'sources'=>$sources],JSON_THROW_ON_ERROR);$digest=hash('sha256',$bytes);
    cms_geodata_catalog_replace($db,$bytes,$digest,$before);return $digest;
}
$small=['latitude_south'=>'-0.002','longitude_west'=>'-0.002','latitude_step'=>'0.002','longitude_step'=>'0.002',
    'values_m'=>[['10',null,'10'],['10','10','10'],['10','10','10']]];
$partial=observer_plan_fixture($db,'a-partial',$small);
$revision=observer_plan_catalogue($db,[$partial],$empty);
$p=cms_geodata_observer_terrain_plan($db,$request,$now);
observer_plan_check($p['source']['id']==='a-partial'&&$p['coverage']['origin_known']&&
    $p['coverage']['state']==='sampled-partial'&&$p['coverage']['available_samples']>0&&
    $p['coverage']['available_samples']<576&&$p['coverage']['missing_counts']['outside']>0&&
    $p['coverage']['missing_counts']['nodata']>0&&
    count($p['missing'])===576-$p['coverage']['available_samples'],'Missing DEM nodes retained with their actual reason');
$coarse=['latitude_south'=>'-0.02','longitude_west'=>'-0.02','latitude_step'=>'0.02','longitude_step'=>'0.02',
    'values_m'=>array_fill(0,3,array_fill(0,3,'20'))];
$fine=['latitude_south'=>'-0.01','longitude_west'=>'-0.01','latitude_step'=>'0.01','longitude_step'=>'0.01',
    'values_m'=>array_fill(0,3,array_fill(0,3,'30'))];
$disabled=['latitude_south'=>'-0.01','longitude_west'=>'-0.01','latitude_step'=>'0.005','longitude_step'=>'0.005',
    'values_m'=>array_fill(0,5,array_fill(0,5,'40'))];
$broad=observer_plan_fixture($db,'b-broad',$coarse);
$precise=observer_plan_fixture($db,'z-fine',$fine);
$hidden=observer_plan_fixture($db,'a-hidden',$disabled,'dtm',false);
$expired=observer_plan_fixture($db,'a-expired',$disabled,'dtm',true,$now);
$dsm=observer_plan_fixture($db,'a-dsm',$disabled,'dsm');
$alias=$precise;$alias['id']='zz-alias';
$all=[$partial,$broad,$precise,$hidden,$expired,$dsm,$alias];
$revision=observer_plan_catalogue($db,$all,$revision);
$p=cms_geodata_observer_terrain_plan($db,$request,$now);
observer_plan_check($p['source']['id']==='z-fine'&&$p['source']['surface_height_m']==='30'&&
    $p['source']['dataset_sha256']===$precise['dataset_sha256']&&$p['source']['latitude_step']==='0.01'&&
    $p['coverage']['state']==='sampled-complete'&&$p['coverage']['available_samples']===576&&
    $p['coverage']['complete_rays']===72&&!$p['missing']&&!isset($p['tile']),
    'Actual radial coverage beats first catalogue ID; fine compatible complete source wins');
observer_plan_check(cms_geodata_observer_terrain_plan($db,$request,$now)===$p,
    'Read-only plan reproducible under the same catalogue');
$copy=$p;unset($copy['plan_sha256']);
observer_plan_check($p['plan_sha256']===cms_calculation_digest($copy),'Receipt binds source and missing samples');
$q=cms_geodata_observer_terrain_plan($db,$request,2000);
observer_plan_check($q['source']===null&&$q['coverage']['available_samples']===0&&count($q['missing'])===577,
    'Expired sources cannot provide heights');
$seam=$coarse;$seam['longitude_west']='179.98';
$seamSource=observer_plan_fixture($db,'seam',$seam);
$revision=observer_plan_catalogue($db,[$seamSource],$revision);
$p=cms_geodata_observer_terrain_plan($db,array_replace($request,['longitude'=>'179.999']),$now);
observer_plan_check($p['source']['id']==='seam'&&$p['coverage']['state']==='sampled-complete'&&
    !$p['missing'],'Geodesic sampling crosses the antimeridian in the same WGS84 grid');
observer_plan_check(cms_transaction($db,'cms_geodata_catalog_snapshot')['sha256']===$revision,
    'Planning never replaces or installs geographic records');
echo "GEODATA_OBSERVER_TERRAIN=PASS\n";
