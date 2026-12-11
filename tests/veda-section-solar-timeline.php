<?php
// SPDX-License-Identifier: MIT
// Real reviewed catalogue and exact section adapter; synthetic ephemeris
// for deterministic rejection tests, pinned provider for integration.
if(PHP_SAPI!=='cli')exit(2);
$root=dirname(__DIR__);$isolated=getenv('CMS_TEST_SPATIAL_SKY_ROOT');
if(is_string($isolated)&&$isolated!==''){
    $fixture=$isolated.'/tests/veda-section-solar-timeline.php';
    if(realpath($isolated)!==$isolated||$isolated===$root||realpath($fixture)!==$fixture||
        hash_file('sha256',$fixture)!==hash_file('sha256',__FILE__)||
        file_get_contents($isolated.'/VERSION')!==file_get_contents($root.'/VERSION')||
        !is_dir($isolated.'/vendor/astronomy-php/library'))
        throw new RuntimeException('Invalid isolated solar section fixture');
    putenv('CMS_TEST_SPATIAL_SKY_ROOT');
    $child=proc_open([PHP_BINARY,'-d','error_reporting=-1',$fixture],[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes,$isolated);
    if(!is_resource($child))throw new RuntimeException('Cannot start isolated solar section fixture');
    exit(proc_close($child));
}
require_once __DIR__.'/calculation-fixture.php';
calculation_fixture_source();
require_once $root.'/system/core/block-datasets.php';
require_once $root.'/system/core/geodata-catalog.php';
require_once $root.'/system/core/visualizer/sky-spatial.php';
require_once $root.'/system/core/visualizer/sky-request.php';
require_once $root.'/modules/veda/section-solar-timeline.php';
function section_check(bool $ok,string $label): void {if(!$ok)throw new LogicException($label);}
function section_reject(callable $fn): void {try{$fn();}catch(LogicException $e){return;}throw new RuntimeException('Expected section refusal');}
$db=cms_db_connect(':memory:');cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$tile=['model_id'=>'section-fixture','revision'=>'1','source_sha256'=>str_repeat('b',64),'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
    'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>['latitude_south'=>'-0.03','longitude_west'=>'-0.03',
    'latitude_step'=>'0.03','longitude_step'=>'0.03','periodic_longitude'=>false,'values_m'=>array_fill(0,3,array_fill(0,3,'10'))]];
$envelope=['format'=>1,'operation'=>'block.position.terrain_heights','version'=>1,
    'provenance'=>['source'=>'synthetic section fixture','sha256'=>str_repeat('b',64)],'data'=>['terrain'=>$tile],
    'probe'=>['points'=>[['latitude'=>'0','longitude'=>'0']]]];
$raw=json_encode($envelope,JSON_THROW_ON_ERROR);$dataset=hash('sha256',$raw);cms_block_dataset_install($db,$raw,$dataset);
$catalogue=['format'=>1,'sources'=>[['id'=>'section-dem','kind'=>'terrain-heights','valid_until'=>2000,'allow_display'=>true,
    'dataset_sha256'=>$dataset,'license'=>'fixture','attribution'=>'Synthetic reviewed section']]];
$raw=json_encode($catalogue,JSON_THROW_ON_ERROR);cms_geodata_catalog_replace($db,$raw,hash('sha256',$raw),hash('sha256',''));
$start=(new DateTimeImmutable('2026-03-20T05:00:00Z'))->getTimestamp();
$input=['mode'=>'topocentric-geometric','observer'=>['latitude'=>'0','longitude'=>'0','height_m'=>'20'],
    'start_utc'=>$start,'end_utc'=>$start+7200,'step_seconds'=>1800,'bodies'=>['sun']];
$epoch=$start+3600;$ctx=CmsCoreApiContext::session($db);
$review=cms_visualizer_sky_catalogue_observation($db,$input,'1000','2',1000,['azimuth'=>90,'utc'=>$epoch]);
section_check(is_array($review)&&count($review['section'])===17,'Reviewed section stations');
$engine=['provider'=>'fixture','version'=>'1','commit'=>'fixture','data_sha256'=>str_repeat('c',64),'frame'=>'fixture'];
$epochs=[$start,$start+1800,$epoch,$start+5400,$start+7199];
$model=['observation'=>['mode'=>$input['mode'],'observer'=>$review['input']['observer'],
    'terrain_sha256'=>hash('sha256',cms_visualizer_dataset_bytes($review['profile'])),
    'section_sha256'=>hash('sha256',cms_visualizer_dataset_bytes($review['section'])),
    'track_sha256'=>str_repeat('d',64),'engine'=>$engine],
    'binding'=>['observation_sha256'=>str_repeat('e',64)],'timeline'=>['frames'=>array_map(static fn($t)=>['epoch'=>$t],$epochs)]];
$base=veda_section_solar_context($review,$model,90);
$distances=cms_visualizer_sky_terrain_grid('1000')['distances_m'];
section_check($base!==null&&veda_section_solar_budget($base,$distances),'Exact section context and budget');
$bad=$model;array_splice($bad['timeline']['frames'],1,1);
section_check(veda_section_solar_context($review,$bad,90)===null,'Refuse missing time');
section_check(veda_section_solar_context($review,$model,95)===null,'Refuse different bearing');
$bad=$review;$bad['section'][0]['height_m']='11';
section_check(veda_section_solar_context($bad,$model,90)===null,'Refuse different profile station');
$larger=$base;$larger['epochs']=range(1,60);section_check(veda_section_solar_budget($larger,$distances),'Expanded exact section time budget');
$bad=$base;$bad['epochs']=range(1,145);
section_check(!veda_section_solar_budget($bad,$distances),'Refuse oversized exact grid');
$eq=['utc'=>$epoch,'engine'=>$engine,'gast_degrees'=>'0','positions'=>[
    ['body'=>'sun','right_ascension_degrees'=>'45','declination_degrees'=>'0','distance_km'=>'149597870.7']]];
$reply=cms_visualizer_sky_section_solar_projection($review['section'],$tile,$distances,$eq,$ctx);
$frame=veda_section_solar_frame($base,$reply,$reply['references'],$distances,$epoch);
section_check(count($frame['rows'])===17&&array_column($frame['rows'],'solar_state')===array_fill(0,17,'sampled-clear'),'Actual native clear ray states');
$eq['positions'][0]['right_ascension_degrees']='135';
$night=cms_visualizer_sky_section_solar_projection($review['section'],$tile,$distances,$eq,$ctx);
$frame=veda_section_solar_frame($base,$night,$reply['references'],$distances,$epoch);
section_check(array_column($frame['rows'],'solar_state')===array_fill(0,17,'sampled-obstructed'),'Actual native obstructed ray states');
foreach(['utc','engine','row','coverage','boundary','hash'] as $mutation){
    $bad=$reply;
    if($mutation==='utc')$bad['utc']++;
    elseif($mutation==='engine')$bad['engine']['commit']='wrong';
    elseif($mutation==='row')$bad['rows'][0]['height_m']='11';
    elseif($mutation==='coverage')$bad['rows'][0]['available_samples']=0;
    elseif($mutation==='boundary')$bad['boundaries']=[['from_m'=>'0','to_m'=>'25','from_state'=>'sampled-clear','to_state'=>'sampled-obstructed']];
    if($mutation!=='hash'){unset($bad['result_sha256']);$bad['result_sha256']=hash('sha256',cms_visualizer_dataset_bytes($bad));}
    else $bad['result_sha256']=str_repeat('f',64);
    section_reject(fn()=>veda_section_solar_frame($base,$bad,$reply['references'],$distances,$epoch));
}
// A fixed-time result cannot be replayed as a different instant.
section_reject(fn()=>veda_section_solar_frame($base,$reply,$reply['references'],$distances,$epoch+1800));
echo "VEDA_SECTION_SOLAR_TIMELINE=PASS exact profile, real ray kernel, time and receipt refusal\n";
if(is_dir($root.'/vendor/astronomy-php/library')){
    section_check(is_array($review['section_solar']),'Pinned provider anchor available');
    $track=cms_core_api_call('block.astronomy.observer_track',$review['input'],$ctx,1);
    $options=cms_visualizer_sky_owner_options($review['input'],['sky_title'=>'Sky','description'=>'Section fixture',
        'altitude_title'=>'Altitude','elapsed_seconds'=>'Seconds','cardinal_labels'=>['N','E','S','W']],['sun'=>'Sun']);
    $fallback=null;
    $scene=cms_visualizer_spatial_sky($track,$review['profile'],$options['options'],$options['labels'],'1000000',
        $ctx,$fallback,false,$review['terrain'],$review['section']);
    $packet=veda_observer_section_solar($db,$review,$scene,'1000',1000,90);
    section_check($packet!==null&&$packet['state']==='ready'&&array_column($packet['frames'],'epoch')===$epochs,
        'Reviewed provider timeline complete');
    section_check($packet['frames'][2]['result_sha256']===$review['section_solar']['result_sha256'],'Exact anchor reused');
    section_check($packet['frames'][0]['rows'][8]['solar_state']==='sampled-obstructed'&&
        $packet['frames'][4]['rows'][8]['solar_state']==='sampled-clear','Sunrise changes native sampled state');
    section_check($packet['cache']===['hits'=>0,'computed'=>4,'stored'=>4],'Cold section caches only non-anchor frames');
    $warm=veda_observer_section_solar($db,$review,$scene,'1000',1001,90);
    section_check($warm['cache']===['hits'=>4,'computed'=>0,'stored'=>0]&&$warm['frames']===$packet['frames'],
        'Warm section reconstructs exact original receipts without raw coordinates');
    foreach(glob(veda_solar_cache_dir(false).'/*.json') as $path){
        $saved=veda_solar_cache_entry($path);
        section_check($saved!==null&&!str_contains(json_encode($saved['value'],JSON_THROW_ON_ERROR),'"latitude"')&&
            !str_contains(json_encode($saved['value'],JSON_THROW_ON_ERROR),'"longitude"'),'Private section cache stores no raw position rows');
    }
    echo "VEDA_SECTION_SOLAR_CACHE=PASS compact exact receipt reconstruction and warm reuse\n";
    require_once $root.'/modules/veda/terrain-evidence.php';
    $scene['section_solar_timeline']=$packet;$choices=veda_evidence_choices($review,$scene);
    section_check($choices!==null&&count($choices['choices'])===count($epochs),'Section-only evidence choices');
    $choice=$choices['choices'][2];
    $e=veda_evidence_packet($review,$scene,'section',(string)$epoch,$choice['selection_sha256'],'10,9');
    section_check($e['utc']===$epoch&&array_column($e['selected_stations'],'station_index')===[8,9]&&
        $e['selected_stations'][0]['solar_state']===$packet['frames'][2]['rows'][8]['solar_state'],'Exact section station and time');
    section_check(!str_contains(cms_calculation_json($e),'"latitude"')&&!str_contains(cms_calculation_json($e),'"longitude"')&&
        !isset($e['boundaries']),'No raw coordinates or unselected boundary');
    section_reject(fn()=>veda_evidence_packet($review,$scene,'section',(string)($epoch+1),$choice['selection_sha256'],'9'));
    echo "VEDA_SECTION_AI_EVIDENCE=PASS exact sampled stations, time and privacy\n";
    $expired=veda_observer_section_solar($db,$review,$scene,'1000',2000,90);
    section_check($expired['state']==='unavailable'&&!$expired['frames'],'Re-admission refuses expired catalogue source');
    echo "VEDA_SECTION_SOLAR_PROVIDER=PASS reviewed catalogue, exact frames, sunrise, anchor, expiry\n";
    require __DIR__.'/veda-section-solar-furka.php';
}else echo "VEDA_SECTION_SOLAR_PROVIDER=SKIP no isolated pinned provider\n";
