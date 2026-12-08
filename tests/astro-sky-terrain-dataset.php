<?php
// SPDX-License-Identifier: MIT
// Independent native technical-block regression.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/block-datasets.php';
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
echo "ASTRO_SKY_TERRAIN_DATASET=PASS\n";
