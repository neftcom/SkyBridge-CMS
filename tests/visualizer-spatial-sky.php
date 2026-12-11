<?php
// SPDX-License-Identifier: MIT
// Synthetic observation tracks; dated reference rings use the verified real
// provider in a separately prepared qualification tree, never live site code.
if(PHP_SAPI!=='cli'||!in_array(array_slice($argv,1),[[],['--browser-model'],['--browser-camera-map'],['--browser-viewport']],true))exit(2);
$qualificationRoot=getenv('CMS_TEST_SPATIAL_SKY_ROOT');
if($qualificationRoot!==false&&$qualificationRoot!=='') {
    $fixture=$qualificationRoot.'/tests/visualizer-spatial-sky.php';
    if(realpath($qualificationRoot)!==$qualificationRoot||$qualificationRoot===dirname(__DIR__)
        ||realpath($fixture)!==$fixture||!is_file($fixture)
        ||hash_file('sha256',$fixture)!==hash_file('sha256',__FILE__)
        ||file_get_contents($qualificationRoot.'/VERSION')!==file_get_contents(dirname(__DIR__).'/VERSION')
        ||!is_dir($qualificationRoot.'/vendor/astronomy-php/library'))
        throw new RuntimeException('Invalid isolated sky qualification tree');
    putenv('CMS_TEST_SPATIAL_SKY_ROOT');
    // Start a separate CLI process: the same fixture defines global functions.
    $child=proc_open([PHP_BINARY,'-d','error_reporting=-1',$fixture,...array_slice($argv,1)],
        [0=>STDIN,1=>STDOUT,2=>STDERR],$pipes,$qualificationRoot);
    if(!is_resource($child))throw new RuntimeException('Cannot start isolated sky fixture');
    exit(proc_close($child));
}
require_once dirname(__DIR__).'/system/core/visualizer/sky-spatial.php';
$obs=['latitude'=>'51.4779','longitude'=>'0','height_m'=>'20'];$start=946728000;
$names=['sun'=>'Sun','moon'=>'Moon','mercury'=>'Mercury','venus'=>'Venus','mars'=>'Mars','jupiter'=>'Jupiter','saturn'=>'Saturn'];
$colors=['#f5b429','#d2d8e6','#9f90d8','#e887bc','#f36b57','#d0a268','#6bb8ad'];
$series=[];foreach($names as $id=>$label)$series[]=['id'=>$id,'label'=>$label,'color'=>array_shift($colors)];
    $series=array_slice($series,0,2);
    $row=static fn(int $i,string $alt,?string $az,array $unit):array=>['utc'=>$start+$i*3600,'state'=>$az===null?'vertical':'ok',
        'altitude_degrees'=>$alt,'azimuth_degrees'=>$az,'distance_km'=>'10000','enu_unit'=>$unit];
    $a=[$row(0,'0','90',['1','0','0']),$row(1,'90',null,['0','0','1']),$row(2,'0','270',['-1','0','0']),$row(3,'-90',null,['0','0','-1'])];
    $b=[$row(0,'0','0',['0','1','0']),$row(1,'0','180',['0','-1','0']),$row(2,'90',null,['0','0','1']),$row(3,'0','90',['1','0','0'])];
    $track=['engine'=>['provider'=>'fixture','version'=>'1','commit'=>'fixture','data_sha256'=>str_repeat('a',64),'frame'=>'fixture'],
        'algorithm'=>'sampled-observer-enu-track-v1','coverage'=>'sampled-directions-only','coordinate_frame'=>'WGS84-geodetic-ENU',
        'mode'=>'topocentric-geometric','observer'=>$obs,'start_utc'=>$start,'end_utc_exclusive'=>$start+14400,'step_seconds'=>3600,
        'epochs'=>4,'tracks'=>[['id'=>'sun','samples'=>$a],['id'=>'moon','samples'=>$b]]];
$options=['title'=>'Local celestial sphere','description'=>'Physical observer directions','size'=>400,'minimum_altitude_degrees'=>'-60',
    'maximum_horizon_gap_degrees'=>'10','cardinal_labels'=>['N','E','S','W'],'series'=>$series];
$labels=['altitude_title'=>'Altitude over time','elapsed_seconds'=>'Elapsed seconds','description'=>'Same sampled source'];
$model=cms_visualizer_spatial_sky($track,null,$options,$labels,'1000000');
$n=0;function sky_spatial_check(bool $v,string $why):void {global $n;if(!$v)throw new LogicException($why);++$n;}
$epochs=$track['epochs'];$bodies=count($series);$sampleCount=$epochs*$bodies;
sky_spatial_check(count($model['samples'])===$sampleCount&&count($model['timeline']['frames'])===$epochs,'Exact sampled coverage');
sky_spatial_check($model['observation']['engine']===$track['engine']&&$model['observation']['track_sha256']===
    hash('sha256',cms_visualizer_dataset_bytes($track)),'Actual source receipt retained');
$local=$model['local'];$global=$model['earth'];$points=array_column($local['points'],null,'id');
$extraPoints=0;$extraAux=0;$extraObjects=0;$extraPaths=0;
sky_spatial_check($local['paths']===$global['paths']&&count($local['paths'])===3+$bodies+$extraPaths,'Same three complete circles and all body tracks');
sky_spatial_check(count($points)===113+$sampleCount+$extraPoints&&count(array_filter($local['appearance']['points'],static fn($p)=>!$p['marker']))===108+$extraAux,
    'Auxiliary ring coordinates are not rendered as sample markers');
$panels=cms_visualizer_spatial_panels([$global,$local,$model['chart']]);
sky_spatial_check(count($panels[1]['objects'])===5+$sampleCount+3+$bodies+$extraObjects&&
    !in_array('grid-horizon-0',array_column($panels[1]['objects'],'id'),true),'Auxiliary vertices are not selectable');
foreach($track['tracks'] as $j=>$s)foreach($s['samples'] as $i=>$row) {
    $id='sky-point-'.$j.'-'.$i;
    $want=array_map(static fn($v)=>sprintf('%.17H',(float)$v*1000000),$row['enu_unit']);
    sky_spatial_check($points[$id]['position']===$want,'Display radius preserves exact source direction');
}
foreach($model['timeline']['frames'] as $frame)
    sky_spatial_check(count($frame['objects'])===$bodies*3,'Same real sample epoch across all panes');
sky_spatial_check(count($model['binding']['groups'])===$sampleCount+$extraObjects,'Source-linked selection for every sample');
    // Compose a physical surface from the existing Position contracts; it
    // must share identity across frames and never enter the sky timeline.
    $tile=['model_id'=>'sky-mesh-fixture','revision'=>'1','source_sha256'=>str_repeat('c',64),'source_kind'=>'dtm',
        'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
        'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>['latitude_south'=>'51.4679','longitude_west'=>'-0.01',
        'latitude_step'=>'0.01','longitude_step'=>'0.01','periodic_longitude'=>false,'values_m'=>[['10','11','12'],['11','12','13'],['12','13','14']]]];
    $profile=cms_core_api_call('block.position.terrain_horizon',['terrain'=>$tile,'observer'=>$obs,
        'azimuths_degrees'=>['0','90','180','270'],'distances_m'=>['25','100']],null,1);
    $mesh=cms_core_api_call('block.position.terrain_region_mesh',[
        'region'=>['latitude_south'=>'51.4679','longitude_west'=>'-0.01','latitude_step'=>'0.01','longitude_step'=>'0.01','rows'=>3,'columns'=>3],
        'anchor_longitude'=>'-0.01','window_rows'=>3,'window_columns'=>3,'tiles'=>[['index'=>0,'terrain'=>$tile]],
        'origin'=>$obs,'stride'=>0,'face_limit'=>1000],null,1);
    $fallback=null;$digest=str_repeat('d',64);
    $combined=cms_visualizer_spatial_sky($track,$profile,$options,$labels,'1000000',null,$fallback,true,
        ['dataset_sha256'=>$digest,'mesh'=>$mesh]);
    sky_spatial_check($combined['observation']['terrain_surface']['dataset_sha256']===$digest&&
        $combined['observation']['terrain_surface']['faces']===8,'Combined observation retains mesh receipt');
    sky_spatial_check($combined['earth']['surface']['faces']===$combined['local']['surface']['faces']&&
        $combined['earth']['surface']['source_sha256']===$combined['local']['surface']['source_sha256'],'Same terrain identity in both frames');
    // The browser tests toggle the actual dated physical reference circles,
    // not synthetic IDs from a model in which these layers were omitted.
    foreach(['earth','local'] as $panel) {
        $pathIds=array_column($combined[$panel]['paths'],'id');
        $appearance=array_column($combined[$panel]['appearance']['points'],null,'id');
        sky_spatial_check(in_array('reference-equator',$pathIds,true)&&in_array('reference-ecliptic',$pathIds,true),
            'Both physical reference rings are present: '.$panel);
        sky_spatial_check(($appearance['reference-ecliptic-0']['marker']??null)===true,
            'Ecliptic reference tick is a selectable marker: '.$panel);
    }
    $face=array_column($combined['binding']['groups'],null,'key')['face-0'];
    sky_spatial_check($face['members']===[['panel'=>0,'object_id'=>'face-0'],['panel'=>1,'object_id'=>'face-0']],
        'Terrain links only between spatial panes');
    foreach($combined['timeline']['frames'] as $frame)
        sky_spatial_check(count($frame['objects'])===$bodies*3,'Terrain is not a time sample');
    $bad=$track;$bad['tracks'][0]['samples'][0]['enu_unit']=['2','0','0'];
    try {cms_visualizer_spatial_sky($bad,null,$options,$labels,'1000000');throw new LogicException('Invalid direction accepted');}
    catch(InvalidArgumentException $e){++$n;}
    // A real selected section belongs to the same observation digest and
    // both coordinate frames. Missing samples split paths instead of bridging gaps.
    $section=[
        ['distance_m'=>'-25','latitude'=>'51.4779','longitude'=>'-0.001','height_m'=>'11','state'=>'ok'],
        ['distance_m'=>'0','latitude'=>'51.4779','longitude'=>'0','height_m'=>'12','state'=>'ok'],
        ['distance_m'=>'25','latitude'=>'51.4779','longitude'=>'0.001','height_m'=>'13','state'=>'ok']];
    $selected=cms_visualizer_spatial_sky($track,$profile,$options,$labels,'1000000',null,$fallback,false,
        ['dataset_sha256'=>$digest,'mesh'=>$mesh],$section);
    sky_spatial_check(isset($selected['observation']['section_sha256'])&&
        in_array('terrain-section-0',array_column($selected['local']['paths'],'id'),true)&&
        in_array('terrain-section-0',array_column($selected['earth']['paths'],'id'),true),'Section bound to both spatial frames');
    sky_spatial_check($selected['local']['camera']===$combined['local']['camera']&&
        $selected['earth']['camera']===$combined['earth']['camera'],
        'A terrain section must not change the numeric sphere scale or camera');
    // The full validated regional profile is accepted by the very same
    // 2D and 3D adapters; changing the mesh cannot mutate its track.
    require_once dirname(__DIR__).'/system/core/visualizer/sky-section-solar.php';
    $regional=cms_visualizer_sky_tile_region($tile);
    $rh=cms_core_api_call('block.position.terrain_region_horizon',$regional+[
        'observer'=>$obs,'azimuths_degrees'=>['0','90','180','270'],'distances_m'=>['25','100']],null,1);
    $vm=cms_core_api_call('block.position.terrain_region_view_mesh',$regional+[
        'origin'=>$obs,'stride'=>0,'face_limit'=>1000,
        'viewport'=>['column_start'=>0,'column_end'=>1,'row_start'=>0,'row_end'=>1]],null,1);
    $viewModel=cms_visualizer_spatial_sky($track,$rh,$options,$labels,'1000000',null,$fallback,false,
        ['dataset_sha256'=>$digest,'mesh'=>$vm],$section);
    sky_spatial_check($viewModel['observation']['track_sha256']===$selected['observation']['track_sha256']&&
        $viewModel['local']['camera']===$selected['local']['camera']&&
        $viewModel['observation']['terrain_surface']['state']==='complete'&&
        $viewModel['observation']['terrain_surface']['represented_cells']===1&&
        $viewModel['observation']['terrain_surface']['faces']===2,'Regional profile and viewport preserve track and display receipt');
    // Check the actual owner template, including first admission and an
    // explicit opt-out independent of the validity of the saved camera.
    if(!defined('DR'))define('DR',dirname(__DIR__).'/');
    require_once DR.'templates/veda/site/workspaces.php';
    $renderControls=static function(array $post)use($vm,$viewModel,$regional,$obs):string {
        $previous=$_POST;$_POST=$post;
        $actor=['owner'=>true];$reviewed=['terrain_navigation'=>['plan_sha256'=>str_repeat('a',64),
            'spec'=>$regional,'viewport'=>$vm['viewport']],'terrain'=>['mesh'=>$vm],'input'=>['observer'=>$obs],'solar'=>null,'section_solar'=>null];
        $result=['model'=>$viewModel];$h=static fn($s)=>htmlspecialchars($s,ENT_QUOTES,'UTF-8');$tr=$h;
        ob_start();try {require DR.'templates/veda/site/workspace-region.php';return ob_get_contents();}
        finally {ob_end_clean();$_POST=$previous;}
    };
    foreach([[] ,['region_camera_mode_present'=>'1','region_camera_auto'=>'1'],
        ['region_camera_mode_present'=>'1','region_camera_auto'=>'1','region_camera_state'=>'invalid'],
        ['region_camera_mode_present'=>'1']] as $i=>$post){
        $html=$renderControls($post);
        sky_spatial_check(preg_match('/<input[^>]*data-region-camera-auto[^>]*>/',$html,$match)===1&&
            str_contains($match[0],'checked')===($i!==3)&&str_contains($html,'name="region_camera_mode_present"'),
            'Automatic mode default and independent opt-out');
    }
    $reviewed=['terrain_navigation'=>['plan_sha256'=>str_repeat('a',64),'viewport'=>$vm['viewport']],
        'terrain'=>['mesh'=>$vm],'input'=>['observer'=>$obs],'solar'=>null,'section_solar'=>null];
    $payload=veda_workspace_viewport_payload($reviewed,['model'=>$viewModel]);
    sky_spatial_check($payload!==null&&count($payload['faces'])===2&&$payload['source']===$viewModel['local']['surface']['source_sha256'],
        'Viewport JSON binds the exact native face mapping to both rendered surfaces');
    $full=cms_core_api_call('block.position.terrain_region_view_mesh',$regional+[
        'origin'=>$obs,'stride'=>0,'face_limit'=>1000,
        'viewport'=>['column_start'=>0,'column_end'=>2,'row_start'=>0,'row_end'=>2]],null,1);
    $fullModel=cms_visualizer_spatial_sky($track,$rh,$options,$labels,'1000000',null,$fallback,false,
        ['dataset_sha256'=>$digest,'mesh'=>$full],$section);
    $fullReview=$reviewed;$fullReview['terrain']['mesh']=$full;$fullReview['terrain_navigation']['viewport']=$full['viewport'];
    $other=veda_workspace_viewport_payload($fullReview,['model'=>$fullModel]);
    sky_spatial_check($other!==null&&$other['physical']===$payload['physical']&&$other['source']!==$payload['source'],
        'Changing the viewport leaves the physical observation digest invariant');
    $fullReview['terrain_navigation']['plan_sha256']=str_repeat('b',64);
    sky_spatial_check(veda_workspace_viewport_payload($fullReview,['model'=>$fullModel])['physical']!==$payload['physical'],
        'A changed plan cannot reuse a previous physical identity');
    sky_spatial_check(veda_workspace_viewport_payload($reviewed,['model'=>$fullModel])===null,'Reject mixed mesh/model identity');
    if(($argv[1]??'')==='--browser-viewport'){echo json_encode($payload,JSON_THROW_ON_ERROR);exit;}
    // Browser qualification uses the same checked model, including real Position mesh.
    if(($argv[1]??'')==='--browser-camera-map')echo json_encode(array_map(static fn($f)=>
        [$mesh['node_indices'][$f['a']],$mesh['node_indices'][$f['b']],$mesh['node_indices'][$f['c']]],$mesh['faces']),JSON_THROW_ON_ERROR);
    elseif($argc===2) {
        $combined=cms_visualizer_spatial_sky($track,$profile,$options,$labels,'1000000',null,$fallback,true,
            ['dataset_sha256'=>$digest,'mesh'=>$mesh],$section);
        require_once dirname(__DIR__).'/modules/veda/astrology-layer.php';
        require_once __DIR__.'/zodiac-axis-fixture.php';
        $frames=[];
        foreach($combined['timeline']['frames'] as $i=>$frame) {
            $samples=array_values(array_filter($combined['samples'],static fn($s)=>$s['epoch']===$frame['epoch']));
            $angular=['ayanamsa'=>'24','positions'=>[
                ['body'=>'sun','longitude'=>'0'],['body'=>'moon','longitude'=>['120','142','90','180'][$i]]]];
            $layer=veda_astrology_frame($frame['epoch'],$samples,$angular);
            $layer['ring']=veda_fixture_axes($frame['epoch'],$obs,$angular['ayanamsa'],null,'veda_fixture_zodiac_transform');
            $layer['houses']=veda_house_layer($layer,veda_fixture_houses('24',fmod(350+15*$i,360)),null);
            $layer['whole_sign_houses']=veda_house_layer($layer,veda_fixture_houses('24',fmod(350+15*$i,360)),null,'whole-sign');
            $frames[]=$layer;
        }
        $combined['astrology']=['format'=>1,'scene_sha256'=>$combined['earth']['model_sha256'],'track_sha256'=>$combined['observation']['track_sha256'],
            'profile'=>'major','coordinate_frame'=>'geocentric-ecliptic-longitude','frames'=>$frames];
        echo json_encode($combined,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
    }
    else echo "VISUALIZER_SPATIAL_SKY=PASS checks=$n\n";
