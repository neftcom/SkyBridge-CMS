<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
$n=0;
function regional_metric_check(bool $ok,string $why): void {
    global $n;if(!$ok) throw new LogicException($why);++$n;
}
function regional_metric_reject(callable $run,string $why): void {
    try {$run();} catch(InvalidArgumentException $e) {regional_metric_check(true,$why);return;}
    throw new LogicException('Expected refusal: '.$why);
}
function regional_metric_tile(int $x,string $west,int $east=10,int $north=20): array {
    $values=[];for($y=0;$y<5;++$y) {
        $line=[];for($i=0;$i<5;++$i) $line[]=(string)(100+$east*($x+$i)+$north*$y);
        $values[]=$line;
    }
    return ['model_id'=>'metric-fixture','revision'=>'tile-'.$x,'source_sha256'=>hash('sha256',(string)$x),
        'source_kind'=>'dtm','horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal',
        'vertical_datum'=>'WGS84-ellipsoid','grid_registration'=>'point','vertical_accuracy_m'=>null,
        'grid'=>['latitude_south'=>'0','longitude_west'=>$west,'latitude_step'=>'0.001','longitude_step'=>'0.001',
            'periodic_longitude'=>false,'values_m'=>$values]];
}
$base=['region'=>['latitude_south'=>'0','longitude_west'=>'179.996','latitude_step'=>'0.001',
    'longitude_step'=>'0.001','rows'=>5,'columns'=>9],'anchor_longitude'=>'179.996','window_rows'=>5,'window_columns'=>5,
    'tiles'=>[['index'=>0,'terrain'=>regional_metric_tile(0,'179.996')],
        ['index'=>1,'terrain'=>regional_metric_tile(4,'-180')]],
    'viewport'=>['column_start'=>0,'column_end'=>8,'row_start'=>0,'row_end'=>4]];
$call=static fn(array $in)=>cms_core_api_call('block.position.terrain_region_surface_metrics',$in,null,1);
$r=$call($base);$cells=$r['cells'];
regional_metric_check($r['state']==='complete'&&$r['total_cells']===32&&$r['available_cells']===32&&
    $r['flat_cells']===0&&count($cells)===32,'All native cells exactly once');
$cell=$cells[0];$phi=deg2rad(0.0005);$a=6378137.0;$e2=0.0066943799901413165;
$q=1-$e2*sin($phi)**2;$dx=$a/sqrt($q)*cos($phi)*deg2rad(0.001);
$dy=$a*(1-$e2)/($q**1.5)*deg2rad(0.001);
$g1=10/$dx;$g2=20/$dy;
regional_metric_check(abs((float)$cell['east_gradient']-$g1)<1e-12&&abs((float)$cell['north_gradient']-$g2)<1e-12&&
    abs((float)$cell['slope_degrees']-rad2deg(atan(hypot($g1,$g2))))<1e-10&&
    abs((float)$cell['aspect_degrees']-(180+rad2deg(atan($g1/$g2))))<1e-10,'Independent ellipsoid differential');
regional_metric_check($cell['corner_heights_m']===['100','110','130','120']&&$cell['center_height_m']==='115',
    'Exact corner order and centre height');
regional_metric_check($cells[3]['window_index']===0&&$cells[4]['window_index']===1&&
    $cells[3]['corners'][1]['longitude']==='-180'&&$cells[4]['corners'][0]['longitude']==='-180',
    'Antimeridian shared edge without duplicate cells');
regional_metric_check($call(array_replace($base,['tiles'=>array_reverse($base['tiles'])]))===$r,'Stable order');
$sub=$base;$sub['viewport']=['column_start'=>3,'column_end'=>5,'row_start'=>1,'row_end'=>2];$s=$call($sub);
regional_metric_check($s['cells']===[$cells[11],$cells[12]],'Viewport never changes native cell metrics');
$one=$base;$one['tiles']=[$base['tiles'][0]];$o=$call($one);
regional_metric_check($o['state']==='partial'&&$o['available_cells']===16&&$o['cells'][4]['state']==='unavailable-window'&&
    $o['cells'][4]['slope_degrees']===null,'Missing window remains unknown');
$bad=$base;$bad['tiles'][0]['terrain']['grid']['values_m'][1][1]=null;$m=$call($bad);
regional_metric_check($m['available_cells']===28&&$m['cells'][0]['state']==='nodata'&&
    $m['cells'][0]['corner_heights_m'][2]===null&&$m['cells'][0]['slope_degrees']===null&&
    $m['cells'][0]['aspect_degrees']===null,'All four touching cells retain no-data');
$flat=$base;foreach($flat['tiles'] as &$tile) $tile['terrain']=regional_metric_tile($tile['index']*4,$tile['index']?'-180':'179.996',0,0);
unset($tile);$flat['tiles'][1]['terrain']['grid']['longitude_west']='-180';
$z=$call($flat);regional_metric_check($z['flat_cells']===32&&$z['maximum_slope_degrees']==='0'&&
    $z['cells'][0]['aspect_degrees']===null,'Flat has no downhill direction');
foreach([[10,0,270],[-10,0,90],[0,20,180],[0,-20,0]] as [$east,$north,$aspect]) {
    $card=$base;$card['tiles']=[['index'=>0,'terrain'=>regional_metric_tile(0,'179.996',$east,$north)],
        ['index'=>1,'terrain'=>regional_metric_tile(4,'-180',$east,$north)]];
    regional_metric_check(abs((float)$call($card)['cells'][0]['aspect_degrees']-$aspect)<1e-9,'Cardinal downhill aspect');
}
$bad=$base;$bad['tiles'][1]['terrain']['grid']['values_m'][4][0]='999';
regional_metric_reject(fn()=>$call($bad),'Conflicting seam rejected even outside viewport');
$bad=$base;$bad['viewport']['column_end']=9;regional_metric_reject(fn()=>$call($bad),'Invalid cell extent');
$bad=$base;$bad['region']['rows']=65;$bad['viewport']['row_end']=65;
regional_metric_reject(fn()=>$call($bad),'Out-of-bounds extent');
$bad['viewport']['row_end']=64;regional_metric_reject(fn()=>$call($bad),'More than 256 cells refused');
$allMissing=$base;$allMissing['tiles']=[['index'=>0,'terrain'=>$base['tiles'][0]['terrain']]];
$allMissing['viewport']=['column_start'=>4,'column_end'=>8,'row_start'=>0,'row_end'=>4];$a=$call($allMissing);
regional_metric_check($a['state']==='unavailable'&&$a['maximum_slope_degrees']===null&&$a['minimum_slope_degrees']===null,'No available gradients');
require_once dirname(__DIR__).'/system/core/visualizer/terrain-region-evidence.php';
$datasets=[['index'=>0,'dataset'=>['sha256'=>str_repeat('a',64)]],
    ['index'=>1,'dataset'=>['sha256'=>str_repeat('b',64)]]];
$model=['analysis'=>['result'=>$r,'result_sha256'=>cms_calculation_digest($r),'metric'=>'slope'],'datasets'=>$datasets];
$id=cms_visualizer_region_surface_identity($model);
$packet=cms_visualizer_region_surface_packet($model,$id,'5,1');
regional_metric_check(array_column($packet['selected_cells'],'cell_index')===[0,4]&&
    $packet['selected_cells'][0]['corner_heights_m']===$r['cells'][0]['corner_heights_m']&&
    $packet['selected_cells'][1]['window_index']===1&&count($packet['sources'])===2&&
    !isset($packet['cells'],$packet['tiles']),'Exact selected native cells and provenance only');
$model['analysis']['metric']='aspect';
regional_metric_check(cms_visualizer_region_surface_identity($model)===$id&&
    cms_visualizer_region_surface_packet($model,$id,'1,5')===$packet,'Selection identity independent of palette');
foreach(['0','1,1','33','1:2',''] as $bad)
    regional_metric_reject(fn()=>cms_visualizer_region_surface_packet($model,$id,$bad),'Reject invalid cell ordinal');
$changed=$model;$changed['analysis']['result_sha256']=str_repeat('0',64);
try {cms_visualizer_region_surface_packet($changed,$id,'1');throw new LogicException('Stale cell selection accepted');}
catch(DomainException $e) {regional_metric_check(true,'Changed result digest refused');}
$unknown=$model;$unknown['analysis']['result']=$o;$unknown['analysis']['result_sha256']=cms_calculation_digest($o);
$missing=cms_visualizer_region_surface_packet($unknown,cms_visualizer_region_surface_identity($unknown),'5');
regional_metric_check($missing['selected_cells'][0]['state']==='unavailable-window'&&
    $missing['selected_cells'][0]['slope_degrees']===null,'Selected unavailable cell remains unknown');
// Solar presentation and evidence share the native Position geometry.
$solarOptions=cms_visualizer_region_solar_options(['region_solar_utc'=>'2000-01-01T12:00:00Z',
    'region_solar_distances'=>'10, 25,100'],'solar-shadow');
regional_metric_check($solarOptions===['utc'=>946728000,'distances_m'=>['10','25','100']],
    'Explicit UTC and strictly ordered radial sampling');
regional_metric_check(cms_visualizer_region_solar_options([],'slope')===null,'Ordinary metric does not require UTC');
foreach([['region_solar_utc'=>'2000-02-30T12:00:00Z','region_solar_distances'=>'10'],
    ['region_solar_utc'=>'2000-01-01T12:00:00Z','region_solar_distances'=>'20,10'],
    ['region_solar_utc'=>'2000-01-01T12:00:00Z','region_solar_distances'=>'10,10'],
    ['region_solar_utc'=>'2000-01-01T12:00:00Z','region_solar_distances'=>'0']] as $invalid)
    regional_metric_reject(fn()=>cms_visualizer_region_solar_options($invalid,'solar-shadow'),'Reject invalid UTC or radial distances');
$palette=cms_visualizer_region_metric_palette('solar-shadow');
foreach(['sampled-clear','sampled-obstructed','back-facing','sampled-contact','unknown'] as $i=>$state) {
    regional_metric_check(cms_visualizer_region_metric_color(['state'=>'ok','shadow_state'=>$state],'solar-shadow')===
        ($i===4?'#b9bec5':$palette[$i][1]),'Distinct solar map status '.$state);
}
regional_metric_check(cms_visualizer_region_metric_color(['state'=>'ok','unoccluded_projected_factor'=>'0'],'solar-incidence')!==
    cms_visualizer_region_metric_color(['state'=>'ok','unoccluded_projected_factor'=>null],'solar-incidence'),
    'Zero incidence is not missing light evidence');
$projected=$r;
foreach($projected['cells'] as &$cell) unset($cell['corners']);
unset($cell);
$withCorners=cms_visualizer_region_solar_display($projected,$r);
regional_metric_check($withCorners===$r||cms_calculation_digest($withCorners)===cms_calculation_digest($r),
    'Solar overlay restores only original native corners');
$bad=$projected;$bad['cells'][0]['row']=999;
try {cms_visualizer_region_solar_display($bad,$r);throw new RuntimeException('Invalid native cell accepted');}
catch(LogicException $e) {regional_metric_check(true,'Foreign native cell cannot be projected');}
$period=cms_visualizer_region_solar_options(['region_solar_utc'=>'2000-01-01T00:00:00Z',
    'region_solar_end'=>'2000-01-02T00:00:00Z','region_solar_step'=>'1800','region_solar_distances'=>'10,50'],'solar-duration');
regional_metric_check($period===['start_utc'=>946684800,'end_utc'=>946771200,'step_seconds'=>1800,
    'distances_m'=>['10','50']],'Explicit half-open solar period and radial distances');
regional_metric_check(cms_visualizer_region_metric_color(['state'=>'ok','sampled_lit_fraction'=>'0'],'solar-duration')!==
    cms_visualizer_region_metric_color(['state'=>'ok','sampled_lit_fraction'=>null],'solar-duration'),
    'Zero estimated daylight is not incomplete temporal coverage');
$timeRows=[['start_utc'=>100,'end_utc_exclusive'=>160,'sample_utc'=>130],
    ['start_utc'=>160,'end_utc_exclusive'=>161,'sample_utc'=>160]];
$samples=[['solar_altitude_degrees'=>'30','solar_azimuth_degrees'=>'90','shadow_state'=>'sampled-clear',
    'sampled_direct_factor'=>'0.5','sampled_clearance_degrees'=>'10','maximum_sampled_altitude_degrees'=>'20',
    'peak_distance_m'=>'100','peak_window_indices'=>[0,1],'available_radial_samples'=>2],
    ['solar_altitude_degrees'=>null,'solar_azimuth_degrees'=>null,'shadow_state'=>'unknown',
    'sampled_direct_factor'=>null,'sampled_clearance_degrees'=>null,'maximum_sampled_altitude_degrees'=>null,
    'peak_distance_m'=>null,'peak_window_indices'=>[],'available_radial_samples'=>0]];
$compact=cms_visualizer_region_solar_compact_series(['time_bins'=>$timeRows,'selected_cells'=>[['samples'=>$samples]]]);
regional_metric_check(array_map(static fn($v)=>array_combine($compact['time_bin_fields'],$v),$compact['time_bins'])===$timeRows&&
    array_map(static fn($v)=>array_combine($compact['sample_fields'],$v),$compact['selected_cells'][0]['samples'])===$samples,
    'Lossless compact temporal rows retain nulls, angles and source windows');
echo "POSITION_TERRAIN_REGION_METRICS=PASS checks=$n\n";
