<?php
// SPDX-License-Identifier: MIT
// Spatial partition tests and real provider equivalence across a seam.
if(PHP_SAPI!=='cli')exit(2);
$root=dirname(__DIR__);$isolated=getenv('CMS_TEST_SPATIAL_SKY_ROOT');
if(is_string($isolated)&&$isolated!==''){
    $fixture=$isolated.'/tests/veda-solar-windows.php';
    if(realpath($isolated)!==$isolated||$isolated===$root||realpath($fixture)!==$fixture||
        hash_file('sha256',$fixture)!==hash_file('sha256',__FILE__)||
        file_get_contents($isolated.'/VERSION')!==file_get_contents($root.'/VERSION')||
        !is_dir($isolated.'/vendor/astronomy-php/library'))throw new RuntimeException('Invalid isolated solar window fixture.');
    putenv('CMS_TEST_SPATIAL_SKY_ROOT');
    $child=proc_open([PHP_BINARY,'-d','error_reporting=-1',$fixture],[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes,$isolated);
    if(!is_resource($child))throw new RuntimeException('Cannot start isolated solar window fixture.');
    exit(proc_close($child));
}
require_once __DIR__.'/calculation-fixture.php';
calculation_fixture_source();
require_once $root.'/system/core/block-datasets.php';
require_once $root.'/system/core/geodata-catalog.php';
require_once $root.'/system/core/visualizer/sky-spatial.php';
require_once $root.'/system/core/visualizer/sky-request.php';
require_once $root.'/modules/veda/terrain-solar.php';
function sw_check(bool $ok,string $label): void {if(!$ok)throw new LogicException($label);}
function sw_reject(callable $fn): void {try{$fn();}catch(LogicException $e){return;}throw new RuntimeException('Expected window refusal.');}
function sw_view(int $x,int $y,int $w,int $h): array {
    return ['column_start'=>$x,'column_end'=>$x+$w,'row_start'=>$y,'row_end'=>$y+$h];
}
function sw_cells(array $v): array {
    $out=[];for($r=$v['row_start'];$r<$v['row_end'];++$r)
        for($c=$v['column_start'];$c<$v['column_end'];++$c)$out[]=$r.'/'.$c;
    return $out;
}
foreach([sw_view(0,0,16,16),sw_view(1,3,7,5),sw_view(100,2,256,1),sw_view(2,100,1,256)] as $v)
    foreach(range(1,16) as $limit){
        $all=[];foreach(veda_solar_window_rectangles($v,$limit) as $w){
            $cells=sw_cells($w);sw_check(count($cells)>=1&&count($cells)<=$limit,'Per-window capacity');
            foreach($cells as $c){sw_check(!isset($all[$c]),'No overlap');$all[$c]=true;}
        }
        $wanted=sw_cells($v);$actual=array_keys($all);sort($wanted);sort($actual);
        sw_check($wanted===$actual,'Exact clipped coverage');
    }
$start=(new DateTimeImmutable('2026-03-20T18:20:00Z'))->getTimestamp();
$h=str_repeat('a',64);
$base=['format'=>2,'mode'=>'both','plan_sha256'=>$h,'dataset_sha256'=>$h,'source_sha256'=>$h,
    'observation_sha256'=>$h,'track_sha256'=>$h,'engine'=>['provider'=>'fixture'],
    'viewport'=>sw_view(0,0,16,16),'total_cells'=>256,'start_utc'=>$start,'end_utc_exclusive'=>$start+7200,
    'step_seconds'=>3600,'epochs'=>[$start,$start+3600,$start+7199]];
$d=['25','50','100','150','200','500','1000','1500'];
$plan=veda_solar_window_plan($base,$d);
sw_check($plan!==null&&count($plan['frame_windows'])===16&&count($plan['duration_windows'])===16&&
    $plan['potential_cell_times']===1280&&$plan['potential_radial_samples']===10240&&$plan['api_calls']===64,
    '256 native cells within aggregate and original operation budgets');
$bad=$base;$bad['total_cells']=257;$bad['viewport']=sw_view(0,0,257,1);
sw_check(veda_solar_window_plan($bad,$d)===null,'Native metric capacity');
$bad=$base;$bad['epochs']=range(1,20);sw_check(veda_solar_window_plan($bad,$d)===null,'Combined temporal budget');
sw_check(veda_solar_window_plan($base,array_reverse($d))===null,'Distance ordering');
$small=array_replace($base,['viewport'=>sw_view(0,0,4,4),'total_cells'=>16,'mode'=>'duration',
    'end_utc_exclusive'=>$start+86400,'step_seconds'=>900]);
$long=veda_solar_window_plan($small,$d);
sw_check($long!==null&&count($long['duration_windows'])===8&&$long['frame_windows']===[],
    'Long duration reduces spatial window capacity');
$small['step_seconds']=600;sw_check(veda_solar_window_plan($small,$d)===null,'Existing midpoint bin bound preserved');
echo "VEDA_SOLAR_WINDOW_PLAN=PASS exact clipped lattice partitions, per-call limits and aggregate budget\n";

if(!is_dir($root.'/vendor/astronomy-php/library')){echo "VEDA_SOLAR_WINDOW_PROVIDER=SKIP no isolated pinned provider\n";exit;}
$ctx=CmsCoreApiContext::anonymous();
$tile=static function(int $offset,string $west):array {
    $values=[];for($r=0;$r<5;++$r){
        $row=[];for($c=0;$c<5;++$c){
            $x=$offset+$c;
            $row[]=$x===7&&$r===3?null:($x===5?'300':'100');
        }$values[]=$row;
    }
    return ['model_id'=>'solar-window-fixture','revision'=>'tile-'.$offset,'source_sha256'=>hash('sha256',(string)$offset),
        'source_kind'=>'dtm','horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
        'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>['latitude_south'=>'-0.002','longitude_west'=>$west,
            'latitude_step'=>'0.001','longitude_step'=>'0.001','periodic_longitude'=>false,'values_m'=>$values]];
};
$spec=['region'=>['latitude_south'=>'-0.002','longitude_west'=>'179.996','latitude_step'=>'0.001','longitude_step'=>'0.001',
    'rows'=>5,'columns'=>9],'anchor_longitude'=>'179.996','window_rows'=>5,'window_columns'=>5,
    'tiles'=>[['index'=>0,'terrain'=>$tile(0,'179.996')],['index'=>1,'terrain'=>$tile(4,'-180')]]];
$v=sw_view(0,0,8,4);
$native=cms_core_api_call('block.position.terrain_region_surface_metrics',$spec+['viewport'=>$v],$ctx,1);
$native['source_sha256']=$h;
$engine=cms_core_api_call('block.astronomy.equatorial_sample',['utc'=>$start,'bodies'=>['sun']],$ctx,1)['engine'];
$b=array_replace($base,['viewport'=>$v,'total_cells'=>32,'engine'=>$engine,'end_utc_exclusive'=>$start+3600,
    'epochs'=>[$start,$start+3599]]);
$d=['25','50','100','150','200','500'];
$windows=veda_solar_window_plan($b,$d);$calls=0;
$read=static function(string $kind,array $view,?int $epoch)use($spec,$d,$ctx,$b,&$calls):array {
    ++$calls;$req=$spec+['viewport'=>$view,'distances_m'=>$d];
    return $kind==='frames'?cms_core_api_call('block.astronomy.terrain_region_solar_shadows',$req+['utc'=>$epoch],$ctx,1):
        cms_core_api_call('block.astronomy.terrain_region_solar_duration',$req+['start_utc'=>$b['start_utc'],
            'end_utc'=>$b['end_utc_exclusive'],'step_seconds'=>$b['step_seconds']],$ctx,1);
};
$result=veda_solar_window_run($b,$native,$d,$native['references'],$windows,$read);
sw_check($calls===$windows['api_calls']&&count($result['frames'])===2&&count($result['frames'][0]['cells'])===32&&
    count($result['duration']['cells'])===32,'Full actual mosaic across two source windows');
foreach([0,3,4,7,19,22,23,31] as $i){
    $c=$native['cells'][$i];$view=sw_view($c['column'],$c['row'],1,1);
    $slice=veda_solar_window_slice($b,$native,$view);
    foreach($result['frames'] as $f){
        $direct=veda_solar_frame($slice['base'],$slice['metrics'],$read('frames',$view,$f['epoch']),$native['references'],$d,$f['epoch']);
        sw_check($direct['cells'][0]===$f['cells'][$i],'Window and single-cell instant equivalence');
    }
    $direct=veda_solar_duration($slice['base'],$slice['metrics'],$read('duration',$view,null),$native['references'],$d);
    sw_check($direct['cells'][0]===$result['duration']['cells'][$i],'Window and single-cell duration equivalence');
}
foreach($native['cells'] as $i=>$c)if($c['state']!=='ok'){
    sw_check($result['frames'][0]['cells'][$i]['shadow_state']==='unknown'&&
        $result['duration']['cells'][$i]['unknown_bin_seconds']===3600&&
        $result['duration']['cells'][$i]['sampled_lit_fraction']===null,'NoData preserved across the mosaic');
}
$target=sw_view(3,1,1,1);
$full=cms_core_api_call('block.astronomy.terrain_region_solar_shadows',$spec+['viewport'=>$target,'distances_m'=>$d,'utc'=>$start],$ctx,1);
$cut=$spec;array_pop($cut['tiles']);
$partial=cms_core_api_call('block.astronomy.terrain_region_solar_shadows',$cut+['viewport'=>$target,'distances_m'=>$d,'utc'=>$start],$ctx,1);
sw_check($full['cells'][0]['shadow_state']==='sampled-obstructed'&&$partial['cells'][0]['shadow_state']==='unknown',
    'Ridge in the adjacent native source window obstructs a ray across the antimeridian');
$bad=$windows;$bad['frame_windows'][1]=$bad['frame_windows'][0];
sw_reject(fn()=>veda_solar_window_run($b,$native,$d,$native['references'],$bad,$read));
$badReader=static function(string $kind,array $view,?int $epoch)use($read):array {
    $reply=$read($kind,$view,$epoch);$reply['references']=[];return $reply;
};
sw_reject(fn()=>veda_solar_window_run($b,$native,$d,$native['references'],$windows,$badReader));
$broken=static function(string $kind,array $view,?int $epoch)use($read):array {
    if($view['column_start']>0)throw new DomainException('Expired test source');
    return $read($kind,$view,$epoch);
};
sw_reject(fn()=>veda_solar_window_run($b,$native,$d,$native['references'],$windows,$broken));
$frame=$result['frames'][0];$digest=$frame['result_sha256'];unset($frame['result_sha256']);
sw_check(veda_solar_mosaic_receipt($b,$d,'frames',$windows['frame_windows'],$frame)===$digest,'Mosaic receipt reproducible');
$frame['window_sha256'][0]=str_repeat('f',64);
sw_check(veda_solar_mosaic_receipt($b,$d,'frames',$windows['frame_windows'],$frame)!==$digest,'Mosaic binds original window receipt');
echo "VEDA_SOLAR_WINDOW_PROVIDER=PASS real provider, cross-window ridge, antimeridian, NoData, equivalence and atomic refusal\n";

// Owner integration: a 24-cell admitted catalogue tile exceeds the
// previous 16-cell Veda limit. The complete display uses original cells.
$db=cms_db_connect(':memory:');cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$grid=['latitude_south'=>'-0.02','longitude_west'=>'-0.03','latitude_step'=>'0.01','longitude_step'=>'0.01',
    'periodic_longitude'=>false,'values_m'=>array_fill(0,5,array_fill(0,7,'10'))];
$siteTile=array_replace($tile(0,'179.996'),['grid'=>$grid]);
$env=['format'=>1,'operation'=>'block.position.terrain_heights','version'=>1,
    'provenance'=>['source'=>'synthetic solar windows fixture','sha256'=>$siteTile['source_sha256']],'data'=>['terrain'=>$siteTile],
    'probe'=>['points'=>[['latitude'=>'0','longitude'=>'0']]]];
$raw=json_encode($env,JSON_THROW_ON_ERROR);$dataset=hash('sha256',$raw);cms_block_dataset_install($db,$raw,$dataset);
$catalogue=['format'=>1,'sources'=>[['id'=>'solar-window-dem','kind'=>'terrain-heights','valid_until'=>2000,'allow_display'=>true,
    'dataset_sha256'=>$dataset,'license'=>'fixture','attribution'=>'Synthetic reviewed region']]];
$raw=json_encode($catalogue,JSON_THROW_ON_ERROR);cms_geodata_catalog_replace($db,$raw,hash('sha256',$raw),hash('sha256',''));
$noon=(new DateTimeImmutable('2026-03-20T12:00:00Z'))->getTimestamp();
$in=['mode'=>'topocentric-geometric','observer'=>['latitude'=>'0','longitude'=>'0','height_m'=>'20'],
    'start_utc'=>$noon,'end_utc'=>$noon+7200,'step_seconds'=>3600,'bodies'=>['sun']];
$review=cms_visualizer_sky_catalogue_observation($db,$in,'1000','2',1000);
sw_check(is_array($review)&&$review['terrain']['mesh']['viewport_cells']===24,'Reviewed 24-cell source');
$session=CmsCoreApiContext::session($db);
$track=cms_core_api_call('block.astronomy.observer_track',$review['input'],$session,1);
$options=cms_visualizer_sky_owner_options($review['input'],['sky_title'=>'Sky','description'=>'Solar window fixture',
    'altitude_title'=>'Altitude','elapsed_seconds'=>'Seconds','cardinal_labels'=>['N','E','S','W']],['sun'=>'Sun']);
$fallback=null;
$model=cms_visualizer_spatial_sky($track,$review['profile'],$options['options'],$options['labels'],'1000000',
    $session,$fallback,false,$review['terrain']);
$model['native_terrain_metrics']=veda_observer_native_metrics($db,$review,$model,'1000',1000);
$packet=veda_observer_solar($db,$review,$model,'1000',1000,'both');
sw_check($packet!==null&&$packet['format']===2&&$packet['state']==='ready'&&$packet['total_cells']===24&&
    count($packet['window_plan']['frame_windows'])>1&&count($packet['frames'])===3&&
    count($packet['surface_binding']['cell_indices'])===48,'Owner regional orchestration, real provider and native 3D binding');
sw_check($packet['cache']['hits']===0&&$packet['cache']['computed']===$packet['window_plan']['api_calls']&&
    $packet['cache']['stored']===$packet['cache']['computed'],'Cold owner request stores validated numerical windows');
$warm=veda_observer_solar($db,$review,$model,'1000',1001,'both');
sw_check($warm['cache']['hits']===$packet['window_plan']['api_calls']&&$warm['cache']['computed']===0&&$warm['cache']['stored']===0,
    'Warm owner request reuses all numerical windows');
unset($warm['cache']);$cold=$packet;unset($cold['cache']);
sw_check($warm===$cold,'Warm and cold values, original and mosaic receipts, surface binding identical');
$view=$packet['window_plan']['frame_windows'][0];
$viewRequest=['sky_region_plan'=>$review['terrain_plan_sha256'],'region_viewport'=>json_encode($view,JSON_THROW_ON_ERROR),'region_stride'=>'0'];
$zoomReview=cms_visualizer_sky_catalogue_observation($db,$in,'1000','2',1001,null,$viewRequest);
sw_check($zoomReview!==null&&$zoomReview['terrain_navigation']['viewport']===$view&&
    $zoomReview['terrain_plan_sha256']===$review['terrain_plan_sha256'],'Current reviewed zoom viewport and unchanged source');
$zoomModel=cms_visualizer_spatial_sky($track,$zoomReview['profile'],$options['options'],$options['labels'],'1000000',
    $session,$fallback,false,$zoomReview['terrain']);
$zoomModel['native_terrain_metrics']=veda_observer_native_metrics($db,$zoomReview,$zoomModel,'1000',1001);
$zoom=veda_observer_solar($db,$zoomReview,$zoomModel,'1000',1001,'both');
sw_check($zoom['state']==='ready'&&$zoom['source_sha256']!==$packet['source_sha256']&&
    $zoom['cache']['hits']===$zoom['window_plan']['api_calls']&&$zoom['cache']['computed']===0&&
    $zoom['frames'][0]['window_sha256'][0]===$packet['frames'][0]['window_sha256'][0],
    'Exact window reused after new viewport and new display mesh receipt');
sw_check($zoom['frames'][0]['result_sha256']!==$packet['frames'][0]['result_sha256'],'New mosaic binds new display receipt');
echo "VEDA_SOLAR_WINDOW_CACHE=PASS exact warm parity, viewport reuse, fresh mosaic receipt\n";
$expired=veda_observer_solar($db,$review,$model,'1000',2000,'both');
sw_check($expired['state']==='unavailable'&&!$expired['frames']&&$expired['window_plan']===null,'Expired catalogue rejected before reuse');
echo "VEDA_SOLAR_WINDOW_OWNER=PASS reviewed 24 cells, native colour binding and expiry\n";

require_once $root.'/modules/veda/terrain-detail.php';
$model['native_terrain_solar']=$packet;
$detail=veda_terrain_detail($review,$model,'1000','both');
sw_check($detail!==null&&$detail['total_cells']===24&&$detail['stride']===1&&$detail['faces']===48&&
    $detail['represented_cells']===24&&$detail['omitted_cells']===0&&
    $detail['solar']['distances_m']===$packet['distances_m']&&
    $detail['solar']['epochs']===$packet['epochs'],'Admitted detail packet binds native receipt and exact budget');
$zoomModel['native_terrain_solar']=$zoom;$zoomDetail=veda_terrain_detail($zoomReview,$zoomModel,'1000','both');
sw_check($zoomDetail!==null&&$zoomDetail['viewport']===$view&&$zoomDetail['source_sha256']!==$detail['source_sha256']&&
    $zoomDetail['plan_sha256']===$detail['plan_sha256']&&$zoomDetail['solar']===$detail['solar'],'Detail preserves the physical region and time across viewport refresh');
$bad=$model;$bad['observation']['terrain_surface']['stride']=2;
sw_check(veda_terrain_detail($review,$bad,'1000','both')===null,'Changed stride refused');
$bad=$model;$bad['native_terrain_metrics']['source_sha256']=str_repeat('f',64);
sw_check(veda_terrain_detail($review,$bad,'1000','both')===null,'Changed metric receipt refused');
require_once $root.'/modules/veda/terrain-evidence.php';
$choices=veda_evidence_choices($review,$model);
sw_check($choices!==null&&count($choices['choices'])===5,'Metrics, three exact frames and duration admitted');
$byKind=static fn($kind)=>array_values(array_filter($choices['choices'],static fn($c)=>$c['kind']===$kind));
$metricChoice=$byKind('metrics')[0];$frameChoice=$byKind('solar-frame')[1];$durationChoice=$byKind('solar-duration')[0];
foreach([$metricChoice,$frameChoice,$durationChoice] as $choice){
    $epoch=$choice['epoch']===null?'':(string)$choice['epoch'];
    $e=veda_evidence_packet($review,$model,$choice['kind'],$epoch,$choice['selection_sha256'],'4,1');
    sw_check(array_column($e['selected_cells'],'cell_index')===[0,3]&&$e['result_sha256']===$choice['result_sha256'],
        'Selected original cell order and digest');
    $rawEvidence=cms_calculation_json($e);
    sw_check(!str_contains($rawEvidence,'"latitude"')&&!str_contains($rawEvidence,'"longitude"')&&
        !str_contains($rawEvidence,'"tiles"')&&!str_contains($rawEvidence,'"observer"'),'Minimized numerical evidence');
    if($choice['kind']==='solar-frame')sw_check($e['utc']===$frameChoice['epoch']&&
        $e['selected_cells'][0]['shadow_state']===$packet['frames'][1]['cells'][0]['shadow_state']&&
        $e['selected_cells'][1]['sampled_direct_factor']===$packet['frames'][1]['cells'][3]['sampled_direct_factor'],'Exact selected solar values');
    if($choice['kind']==='solar-duration')sw_check($e['bins']===$packet['duration']['bins']&&
        $e['selected_cells'][1]['unknown_bin_seconds']===$packet['duration']['cells'][3]['unknown_bin_seconds'],'Exact period and unknown duration');
}
foreach(['','0','1,1','25','1-3'] as $rows)sw_reject(fn()=>veda_evidence_packet(
    $review,$model,'metrics','',$metricChoice['selection_sha256'],$rows));
sw_reject(fn()=>veda_evidence_packet($review,$model,'solar-frame',(string)($frameChoice['epoch']+1),$frameChoice['selection_sha256'],'1'));
sw_reject(fn()=>veda_evidence_packet($zoomReview,$zoomModel,'solar-frame',(string)$frameChoice['epoch'],$frameChoice['selection_sha256'],'1'));
$bad=$model;$bad['native_terrain_solar']['state']='budget';
sw_reject(fn()=>veda_evidence_packet($review,$bad,'solar-frame',(string)$frameChoice['epoch'],$frameChoice['selection_sha256'],'1'));
// Real shared private-file broker and existing AI authorization graph.
define('HTTPS',true);$origin='https://veda-evidence.example.test';$GLOBALS['cms_host']=['origin'=>$origin,'primary'=>true];
cms_access_initialize($db);
foreach([1,2,3] as $i){
    cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,?)',
        [$i,'actor'.$i,'actor'.$i.'@example.test','fixture-password',time()]);
    cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',
        [hash('sha256',str_repeat((string)$i,64)),$i,$origin,time()+600]);
    cms_query($db,"INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES('site',?,'members')",[$i]);
}
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)');
cms_query($db,"INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('site','','member','files.upload')");
cms_query($db,"UPDATE core_group_records SET quota_bytes=4194304 WHERE kind='site' AND group_id='members'");
$ev=veda_evidence_packet($review,$model,'solar-frame',(string)$frameChoice['epoch'],$frameChoice['selection_sha256'],'1,4');
$save=static fn(int $actor)=>cms_transaction($db,static fn(PDO $db)=>cms_visualizer_region_evidence_save_inside($db,$actor,$ev));
sw_reject(fn()=>$save(2));$_COOKIE['__Host-cms_user']=str_repeat('1',64);sw_reject(fn()=>$save(1));
$_COOKIE['__Host-cms_user']=str_repeat('2',64);sw_reject(fn()=>$save(3));
$saved=$save(2);$ref=$saved['receipt'];
$read=static fn(array $ref)=>cms_core_api_call('evidence.read',$ref,CmsCoreApiContext::session($db,$origin),1);
sw_check($read($ref)['result']['text']===cms_calculation_json($ev),'Existing AI broker reads exactly the explicitly saved selection');
$_COOKIE['__Host-cms_user']=str_repeat('3',64);sw_reject(fn()=>$read($ref));
$_COOKIE['__Host-cms_user']=str_repeat('2',64);$bad=$ref;$bad['result_sha256']=str_repeat('0',64);sw_reject(fn()=>$read($bad));
unset($_COOKIE['__Host-cms_user']);
echo "VEDA_TERRAIN_AI_EVIDENCE=PASS real provider, selected cells, exact epochs, minimized data, private broker and foreign account refusal\n";
// A large, real Position mesh on a reviewed DEM requires overview geometry.
// Reuse the same catalogue flow and provider, not a fictional coarse sample.
$grid=['latitude_south'=>'-0.032','longitude_west'=>'-0.032','latitude_step'=>'0.002','longitude_step'=>'0.002',
    'periodic_longitude'=>false,'values_m'=>array_fill(0,33,array_fill(0,33,'10'))];
$siteTile=array_replace($siteTile,['grid'=>$grid,'revision'=>'overview-grid']);
$env['data']['terrain']=$siteTile;$raw=json_encode($env,JSON_THROW_ON_ERROR);
$largeDataset=hash('sha256',$raw);cms_block_dataset_install($db,$raw,$largeDataset);
$previousCatalogue=hash('sha256',json_encode($catalogue,JSON_THROW_ON_ERROR));
$catalogue['sources'][0]['dataset_sha256']=$largeDataset;
$raw=json_encode($catalogue,JSON_THROW_ON_ERROR);cms_geodata_catalog_replace($db,$raw,hash('sha256',$raw),$previousCatalogue);
$large=cms_visualizer_sky_catalogue_observation($db,$in,'1000','2',1001);
sw_check($large!==null&&$large['terrain']['mesh']['viewport_cells']===1024&&$large['terrain']['mesh']['stride']>1,
    'Large reviewed DEM selects true overview stride');
$largeModel=cms_visualizer_spatial_sky($track,$large['profile'],$options['options'],$options['labels'],'1000000',
    $session,$fallback,false,$large['terrain']);
$largeModel['native_terrain_metrics']=veda_observer_native_metrics($db,$large,$largeModel,'1000',1001);
$largeModel['native_terrain_solar']=veda_observer_solar($db,$large,$largeModel,'1000',1001,'both');
$overview=veda_terrain_detail($large,$largeModel,'1000','both');
sw_check($overview!==null&&$overview['total_cells']===1024&&$overview['stride']>1&&
    $largeModel['native_terrain_metrics']['state']==='zoom-required'&&$largeModel['native_terrain_solar']['state']==='budget'&&
    !$largeModel['native_terrain_solar']['frames'],'Overview has no invented native results');
$smallView=sw_view(8,8,8,8);
$refined=cms_visualizer_sky_catalogue_observation($db,$in,'1000','2',1001,null,[
    'sky_region_plan'=>$large['terrain_plan_sha256'],'region_viewport'=>json_encode($smallView,JSON_THROW_ON_ERROR)]);
sw_check($refined!==null&&$refined['terrain']['mesh']['stride']===1&&$refined['terrain']['mesh']['viewport_cells']===64&&
    $refined['terrain_plan_sha256']===$large['terrain_plan_sha256']&&$refined['profile']===$large['profile'],
    'Refined native rectangle preserves reviewed physical profile');
echo "VEDA_TERRAIN_DETAIL_NATIVE=PASS exact source, real overview and refined native geometry\n";
