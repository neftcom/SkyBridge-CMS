<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli')exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
require_once dirname(__DIR__).'/modules/veda/terrain-metrics.php';
function veda_metric_check(bool $ok,string $label): void {if(!$ok)throw new LogicException($label);}
function veda_metric_reject(callable $fn): void {try {$fn();}catch(LogicException $e){return;}throw new RuntimeException('Expected metric refusal.');}
$tile=static function(int $offset,string $west,bool $flat=false): array {
    $values=[];
    for($y=0;$y<3;$y++) {$row=[];for($x=0;$x<3;$x++)$row[]=(string)($flat?100:100+10*($offset+$x)+20*$y);$values[]=$row;}
    return ['model_id'=>'veda-metric-fixture','revision'=>'tile-'.$offset,'source_sha256'=>hash('sha256',(string)$offset),
        'source_kind'=>'dtm','horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
        'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>['latitude_south'=>'0','longitude_west'=>$west,
            'latitude_step'=>'0.001','longitude_step'=>'0.001','periodic_longitude'=>false,'values_m'=>$values]];
};
$spec=['region'=>['latitude_south'=>'0','longitude_west'=>'179.998','latitude_step'=>'0.001','longitude_step'=>'0.001',
    'rows'=>3,'columns'=>5],'anchor_longitude'=>'179.998','window_rows'=>3,'window_columns'=>3,
    'tiles'=>[['index'=>0,'terrain'=>$tile(0,'179.998')],['index'=>1,'terrain'=>$tile(2,'-180')]],
    'viewport'=>['column_start'=>0,'column_end'=>4,'row_start'=>0,'row_end'=>2]];
$plan=str_repeat('a',64);$dataset=str_repeat('b',64);$origin=['latitude'=>'0','longitude'=>'179.998','height_m'=>'105'];
$run=static function(array $spec)use($plan,$dataset,$origin): array {
    $mesh=cms_core_api_call('block.position.terrain_region_view_mesh',$spec+['origin'=>$origin,'stride'=>0,'face_limit'=>1000],null,1);
    $model=['observation'=>['terrain_surface'=>['dataset_sha256'=>$dataset,'source_sha256'=>hash('sha256',cms_visualizer_dataset_bytes($mesh)),
        'faces'=>count($mesh['faces'])]]];
    $reviewed=['terrain'=>['dataset_sha256'=>$dataset,'mesh'=>$mesh],'terrain_navigation'=>['plan_sha256'=>$plan,'viewport'=>$spec['viewport']]];
    $base=veda_native_metric_context($reviewed,$model);
    veda_metric_check($base!==null,'Exact reviewed surface accepted');
    $native=cms_core_api_call('block.position.terrain_region_surface_metrics',$spec,null,1);
    $packet=veda_native_metric_packet($base,$mesh,$native);
    veda_metric_check($packet['result_sha256']===cms_calculation_digest($native),'Exact result digest');
    foreach($packet['cells'] as $i=>$c)foreach(['slope_degrees','aspect_degrees','center','center_height_m','state'] as $key)
        veda_metric_check($c[$key]===$native['cells'][$i][$key],'Preserve native '.$key);
    return compact('base','mesh','native','packet','reviewed','model');
};
$a=$run($spec);veda_metric_check($a['packet']['state']==='complete'&&$a['packet']['available_cells']===8,'Complete antimeridian viewport');
veda_metric_check((float)$a['packet']['cells'][0]['aspect_degrees']>180&&(float)$a['packet']['cells'][0]['aspect_degrees']<270,'Downhill southwest');
$b=$spec;array_pop($b['tiles']);$partial=$run($b);
veda_metric_check($partial['packet']['state']==='partial'&&$partial['packet']['available_cells']===4&&$partial['packet']['cells'][2]['aspect_degrees']===null,'Missing native window');
$b=$spec;$b['tiles'][0]['terrain']['grid']['values_m'][0][0]=null;$nodata=$run($b);
veda_metric_check($nodata['packet']['cells'][0]['state']==='nodata'&&$nodata['packet']['cells'][0]['slope_degrees']===null,'Nodata is not zero slope');
$b=$spec;$b['tiles']=[['index'=>0,'terrain'=>$tile(0,'179.998',true)],['index'=>1,'terrain'=>$tile(2,'-180',true)]];$flat=$run($b);
veda_metric_check($flat['packet']['flat_cells']===8&&$flat['packet']['cells'][0]['aspect_degrees']===null&&$flat['packet']['cells'][0]['slope_degrees']==='0','Flat slope with no aspect');
foreach(['viewport','references','cells','total_cells'] as $key){
    $bad=$a['native'];if($key==='viewport')$bad[$key]['row_end']=1;elseif($key==='total_cells')$bad[$key]++;else array_pop($bad[$key]);
    veda_metric_reject(fn()=>veda_native_metric_packet($a['base'],$a['mesh'],$bad));
}
$bad=$a['model'];$bad['observation']['terrain_surface']['source_sha256']=str_repeat('f',64);
veda_metric_check(veda_native_metric_context($a['reviewed'],$bad)===null,'Different mesh digest refused');
$bad=$a['reviewed'];$bad['terrain_navigation']['viewport']['row_end']=1;
veda_metric_check(veda_native_metric_context($bad,$a['model'])===null,'Different viewport refused');
$bad=$a['reviewed'];$bad['terrain']['mesh']['viewport']=$bad['terrain_navigation']['viewport']=['column_start'=>0,'column_end'=>17,'row_start'=>0,'row_end'=>17];
$bad['terrain']['mesh']['viewport_cells']=289;$model=$a['model'];$model['observation']['terrain_surface']['source_sha256']=hash('sha256',cms_visualizer_dataset_bytes($bad['terrain']['mesh']));
veda_metric_check(veda_native_metric_context($bad,$model)['state']==='zoom-required','Native budget, no coarse substitute');
cms_core_block_api_assert_caller('block.position.terrain_region_surface_metrics',dirname(__DIR__).'/modules/veda/terrain-metrics.php',1);
echo "VEDA_NATIVE_TERRAIN_METRICS=PASS native source, partial, flat, nodata, antimeridian, receipt, budget\n";

require_once dirname(__DIR__).'/modules/veda/terrain-solar.php';
$review=$a['reviewed'];$model=$a['model'];$engine=['provider'=>'fixture','version'=>'1','commit'=>'fixture','data_sha256'=>str_repeat('c',64),'frame'=>'fixture'];
$review['input']=['mode'=>'topocentric-geometric','start_utc'=>1000,'end_utc'=>1600,'step_seconds'=>300,'observer'=>$origin];
$model['observation']['track_sha256']=str_repeat('d',64);$model['observation']['engine']=$engine;
$model['binding']['observation_sha256']=str_repeat('e',64);
$model['timeline']['frames']=[['epoch'=>1000],['epoch'=>1300],['epoch'=>1599]];
$model['native_terrain_metrics']=$a['packet'];
$solar=veda_solar_context($review,$model,'both');$distances=['25','50','100','200'];
veda_metric_check($solar['state']==='pending'&&veda_solar_budget($solar,$distances),'Native solar context and combined budget');
$bad=$model;$bad['timeline']['frames']=[['epoch'=>1000],['epoch'=>1599]];
veda_metric_check(veda_solar_context($review,$bad,'both')===null,'Refuse missing exact epoch');
$bad=$solar;$bad['total_cells']=257;$bad['viewport']=['column_start'=>0,'column_end'=>257,'row_start'=>0,'row_end'=>1];
veda_metric_check(!veda_solar_budget($bad,$distances),'No coarse shadow substitution above native metric capacity');
$bad=$solar;$bad['epochs']=range(1000,1300);veda_metric_check(!veda_solar_budget($bad,$distances),'Bound combined time-cell cost');
$references=array_map(static fn(array $w):array=>['index'=>$w['index'],'reference'=>$w['reference']],$a['mesh']['windows']);
$reply=['engine'=>$engine,'viewport'=>$solar['viewport'],'references'=>$references,'total_cells'=>8,'available_cells'=>8,
    'maximum_distance_m'=>'200','observer_offset_m'=>'0.01','algorithm'=>'topocentric-native-cell-sampled-solar-shadows-v1',
    'coverage'=>'native-cell-centres-sampled-geodesic-rays-only','utc'=>1300,'cells'=>[]];
$states=['sampled-clear','sampled-obstructed','back-facing','sampled-contact','unknown'];
foreach($a['packet']['cells'] as $i=>$c){
    $state=$states[$i%count($states)];
    $factor=match($state){'sampled-clear'=>'0.5','sampled-obstructed','back-facing'=>'0',default=>null};
    $reply['cells'][]=$c+['shadow_state'=>$state,'sampled_direct_factor'=>$factor,'incidence_cosine'=>$state==='back-facing'?'-0.5':'0.5',
        'unoccluded_projected_factor'=>$state==='back-facing'?'0':'0.5','solar_altitude_degrees'=>'45','solar_azimuth_degrees'=>'90',
        'sampled_clearance_degrees'=>null,'available_radial_samples'=>0];
}
$frame=veda_solar_frame($solar,$a['packet'],$reply,$references,$distances,1300);
veda_metric_check($frame['epoch']===1300&&$frame['cells'][4]['sampled_direct_factor']===null&&
    $frame['cells'][3]['sampled_direct_factor']===null&&$frame['cells'][1]['sampled_direct_factor']==='0','Contact and unknown differ from shadow');
foreach(['utc','engine','cell','unknown','clear'] as $mutation){
    $bad=$reply;
    if($mutation==='utc')$bad['utc']++;
    elseif($mutation==='engine')$bad['engine']['commit']='wrong';
    elseif($mutation==='cell')$bad['cells'][0]['column']++;
    elseif($mutation==='unknown')$bad['cells'][4]['sampled_direct_factor']='0';
    else $bad['cells'][0]['sampled_direct_factor']='0';
    veda_metric_reject(fn()=>veda_solar_frame($solar,$a['packet'],$bad,$references,$distances,1300));
}
$duration=array_replace($reply,['algorithm'=>'topocentric-native-cell-midpoint-solar-shadow-bins-v1',
    'coverage'=>'sampled-time-bins-and-radial-rays-only','start_utc'=>1000,'end_utc_exclusive'=>1600,
    'step_seconds'=>300,'duration_seconds'=>600,'total_cell_bins'=>16,'time_bins'=>[
        ['start_utc'=>1000,'end_utc_exclusive'=>1300,'sample_utc'=>1150],
        ['start_utc'=>1300,'end_utc_exclusive'=>1600,'sample_utc'=>1450]],'cells'=>[]]);
foreach($a['packet']['cells'] as $i=>$c)$duration['cells'][]=$c+[
    'sampled_lit_bin_seconds'=>300,'sampled_dark_bin_seconds'=>$i?300:0,'unknown_bin_seconds'=>$i?0:300,
    'sampled_lit_fraction'=>$i?'0.5':null,'known_bin_projected_seconds'=>'150'];
$period=veda_solar_duration($solar,$a['packet'],$duration,$references,$distances);
veda_metric_check($period['bins']===2&&$period['cells'][0]['sampled_lit_fraction']===null&&$period['cells'][1]['sampled_lit_fraction']==='0.5','Unknown duration retained');
$bad=$duration;$bad['time_bins'][0]['sample_utc']++;
veda_metric_reject(fn()=>veda_solar_duration($solar,$a['packet'],$bad,$references,$distances));
$bad=$duration;$bad['cells'][0]['sampled_lit_fraction']='0.5';
veda_metric_reject(fn()=>veda_solar_duration($solar,$a['packet'],$bad,$references,$distances));
foreach(['terrain_region_solar_shadows','terrain_region_solar_duration'] as $op)
    cms_core_block_api_assert_caller('block.astronomy.'.$op,dirname(__DIR__).'/modules/veda/terrain-solar.php',1);
echo "VEDA_NATIVE_SOLAR=PASS source identity, exact epochs, cell budgets, unknown, midpoint bins\n";

$bind=static function(array $fixture,array $spec): array {
    $base=$fixture['base'];$review=$fixture['reviewed'];$model=$fixture['model'];$mesh=$fixture['mesh'];
    $review['terrain_navigation']['spec']=$spec;$model['native_terrain_metrics']=$fixture['packet'];
    $faces=[];foreach($mesh['faces'] as $i=>$f)$faces[]=['id'=>'face-'.$i]+$f;
    $surface=['source_sha256'=>$base['source_sha256'],'vertices'=>$mesh['vertices'],'faces'=>$faces];
    $model['local']['surface']=$model['earth']['surface']=$surface;
    return [$base,$review,$model];
};
foreach([$a,$partial,$nodata,$flat] as $fixture){
    [$base,$review,$model]=$bind($fixture,$spec);
    $binding=veda_solar_surface_binding($base,$review,$model);
    veda_metric_check($binding!==null&&$binding['source_sha256']===$base['source_sha256']&&
        count($binding['cell_indices'])===2*$fixture['packet']['available_cells'],'Native face binding matches known cell count');
    $counts=array_count_values($binding['cell_indices']);
    foreach($fixture['packet']['cells'] as $i=>$c)
        veda_metric_check(($counts[$i]??0)===($c['state']==='ok'?2:0),'Exactly two faces for known cell, none for gap');
}
[$base,$review,$model]=$bind($a,$spec);
$bad=$model;$bad['earth']['surface']['faces'][0]['b']=$bad['earth']['surface']['faces'][0]['a'];
veda_metric_check(veda_solar_surface_binding($base,$review,$bad)===null,'Reject mixed renderer face identity');
$bad=$model;$bad['native_terrain_metrics']['cells'][0]['column']++;
veda_metric_check(veda_solar_surface_binding($base,$review,$bad)===null,'Reject changed cell identity');
$bad=$review;$bad['terrain_navigation']['spec']['region']['columns']++;
veda_metric_check(veda_solar_surface_binding($base,$bad,$model)===null,'Reject changed lattice shape');
$bad=$review;$bad['terrain']['mesh']['stride']=2;
veda_metric_check(veda_solar_surface_binding($base,$bad,$model)===null,'Never colour decimated triangles');
echo "VEDA_NATIVE_SOLAR_SURFACE=PASS exact source, antimeridian, complete native triangle pairs, gaps and mixed identity\n";
