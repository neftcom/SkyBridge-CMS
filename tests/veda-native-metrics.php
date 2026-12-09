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
