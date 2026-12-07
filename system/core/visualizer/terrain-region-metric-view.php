<?php
// SPDX-License-Identifier: MIT
// Presentation of Position's native-cell analysis. No height calculation,
// terrain resampling or second geographical projection in the visualizer.
require_once __DIR__.'/terrain-preview.php';
function cms_visualizer_region_metric_operation(string $metric): string {
    return match($metric) {
        'slope','aspect'=>'block.position.terrain_region_surface_metrics',
        'solar-incidence'=>'block.astronomy.terrain_region_solar_incidence',
        'solar-shadow'=>'block.astronomy.terrain_region_solar_shadows',
        'solar-duration'=>'block.astronomy.terrain_region_solar_duration',
        default=>throw new InvalidArgumentException('visualizer_region_metric')
    };
}
function cms_visualizer_region_metric_solar(string $metric): bool {
    return in_array($metric,['solar-incidence','solar-shadow','solar-duration'],true);
}
function cms_visualizer_region_solar_options(array $post,string $metric): ?array {
    if(!cms_visualizer_region_metric_solar($metric)) return null;
    $raw=$post['region_solar_utc']??null;
    if(!is_string($raw)||strlen($raw)!==20) throw new InvalidArgumentException('visualizer_region_solar_time');
    $utc=cms_core_api_call('block.position.utc',['utc'=>$raw],null,1)['timestamp'];
    $out=['utc'=>$utc];
    if($metric==='solar-duration') {
        $end=$post['region_solar_end']??null;$step=$post['region_solar_step']??null;
        if(!is_string($end)||strlen($end)!==20||!is_string($step)||!preg_match('/^[1-9][0-9]{0,3}$/D',$step))
            throw new InvalidArgumentException('visualizer_region_solar_period');
        $out=['start_utc'=>$utc,'end_utc'=>cms_core_api_call('block.position.utc',['utc'=>$end],null,1)['timestamp'],
            'step_seconds'=>(int)$step];
        $length=$out['end_utc']-$out['start_utc'];$seconds=$out['step_seconds'];
        if($length<1||$length>86400||$seconds<60||$seconds>3600||ceil($length/$seconds)>96)
            throw new InvalidArgumentException('visualizer_region_solar_period');
    }
    if(in_array($metric,['solar-shadow','solar-duration'],true)) {
        $raw=$post['region_solar_distances']??null;
        if(!is_string($raw)||strlen($raw)>512||trim($raw)==='')
            throw new InvalidArgumentException('visualizer_region_solar_distances');
        $parts=explode(',',$raw);$last=0.0;$distances=[];
        if(count($parts)>128) throw new InvalidArgumentException('visualizer_region_solar_distances');
        foreach($parts as $part) {
            $d=cms_visualizer_number(trim($part),1,500000);
            if((float)$d<=$last) throw new InvalidArgumentException('visualizer_region_solar_distances');
            $last=(float)$d;$distances[]=$d;
        }
        $out['distances_m']=$distances;
    }
    return $out;
}
function cms_visualizer_region_metric_palette(string $metric): array {
    return match($metric) {
        'slope'=>[['0–5°','#76a878'],['>5–15°','#c2bf69'],['>15–30°','#dca35e'],
            ['>30–45°','#c56b47'],['>45–90°','#70446d']],
        'aspect'=>[['337.5–360° / 0–22.5°','#386ca6'],['22.5–67.5°','#537fba'],
            ['67.5–112.5°','#56a38b'],['112.5–157.5°','#a2b95c'],
            ['157.5–202.5°','#e0bc52'],['202.5–247.5°','#cf8c53'],
            ['247.5–292.5°','#b56069'],['292.5–337.5°','#8563a6']],
        'solar-incidence','solar-duration'=>[['0','#374151'],['>0–0.25','#77614d'],['>0.25–0.5','#b38747'],
            ['>0.5–0.75','#e6b24e'],['>0.75–1','#f9dc79']],
        'solar-shadow'=>[['visualizer_terrain_solar_clear','#edba4d'],['visualizer_terrain_solar_obstructed','#485676'],
            ['visualizer_terrain_solar_back_facing','#283140'],['visualizer_terrain_solar_contact','#be94cb']],
        default=>throw new InvalidArgumentException('visualizer_region_metric')
    };
}
function cms_visualizer_region_metric_color(array $cell,string $metric): string {
    if($cell['state']!=='ok') return '#b9bec5';
    $palette=cms_visualizer_region_metric_palette($metric);
    if(in_array($metric,['solar-incidence','solar-duration'],true)) {
        $factor=$metric==='solar-duration'?($cell['sampled_lit_fraction']??null):($cell['unoccluded_projected_factor']??null);
        if($factor===null) return '#b9bec5';
        $i=0;foreach([0,0.25,0.5,0.75] as $limit) if((float)$factor>$limit) ++$i;
    } elseif($metric==='solar-shadow') {
        $i=match($cell['shadow_state']??'unknown') {
            'sampled-clear'=>0,'sampled-obstructed'=>1,'back-facing'=>2,'sampled-contact'=>3,default=>null
        };
        if($i===null) return '#b9bec5';
    } elseif($metric==='aspect') {
        if($cell['aspect_degrees']===null) return '#e8e8e8';
        $i=(int)floor(((float)$cell['aspect_degrees']+22.5)/45.0)%8;
    } else {
        $x=(float)$cell['slope_degrees'];$i=0;
        foreach([5,15,30,45] as $limit) if($x>$limit) ++$i;
    }
    return $palette[$i][1];
}
function cms_visualizer_region_metric_polygon(array $cell,string $metric,int $i,array $points,bool $raster): array {
    return ['id'=>'cell-'.$i,'type'=>'polygon','style'=>cms_visualizer_chart_style(
        cms_visualizer_region_metric_color($cell,$metric),'#47515b','0.5',$raster?'0.65':'1'),'points'=>$points];
}
// A fallback native lattice map is an index-space view, not a metric
// geographic projection. Equal screen cells deliberately have equal size.
function cms_visualizer_region_metric_grid(array $r,string $metric,array $labels): array {
    $v=$r['viewport'];$nx=$v['column_end']-$v['column_start'];$ny=$v['row_end']-$v['row_start'];
    $w=720;$h=480;$size=min($w/$nx,$h/$ny);$ox=($w-$nx*$size)/2;$oy=($h-$ny*$size)/2;
    $objects=[];
    $point=static fn(float $x,float $y):array=>['x'=>cms_visualizer_chart_coordinate($x),'y'=>cms_visualizer_chart_coordinate($y)];
    foreach($r['cells'] as $i=>$c) {
        $x=$ox+($c['column']-$v['column_start'])*$size;$y=$oy+($v['row_end']-$c['row']-1)*$size;
        $objects[]=cms_visualizer_region_metric_polygon($c,$metric,$i,
            [$point($x,$y+$size),$point($x+$size,$y+$size),$point($x+$size,$y),$point($x,$y)],false);
    }
    return cms_visualizer_scene(['format'=>1,'title'=>$labels['metric_title'],'description'=>$labels['metric_grid'],
        'width'=>$w,'height'=>$h,'layers'=>[['id'=>'native-cells','visible'=>true,'objects'=>$objects]]]);
}
// Use already loaded, reviewed cached map bytes and its exact projection.
// Omit partial/out-of-frame polygons instead of bridging a map seam.
function cms_visualizer_region_metric_map(array $r,string $metric,array $base,CmsCoreApiContext $context,array $labels): ?array {
    $scene=cms_visualizer_map_scene($base['base']['input'])['scene'];
    $count=0;foreach($scene['layers'] as $l) $count+=count($l['objects']);
    if($count+count($r['cells'])>1024||
        strlen(cms_visualizer_scene_bytes($scene))+count($r['cells'])*512+4096>1048576) return null;
    $points=[];foreach($r['cells'] as $c) array_push($points,...$c['corners']);
    $frame=cms_geodata_overlay_project($base['source']['review'],$points,$context);
    // The neutral scene includes the attribution footer; only the raster
    // extent participates in the geographic coordinate frame.
    if($frame['width']!==$base['base']['map_width']||$frame['height']!==$base['base']['map_height'])
        throw new LogicException('Metric map frame mismatch.');
    $objects=[];$omitted=0;
    foreach($r['cells'] as $i=>$c) {
        $quad=array_slice($frame['points'],$i*4,4);$draw=true;
        for($j=0;$j<4;++$j) if(!cms_geodata_overlay_edge($quad[$j],$quad[($j+1)%4],$frame['world_pixels'])) {$draw=false;break;}
        if(!$draw) {++$omitted;continue;}
        $objects[]=cms_visualizer_region_metric_polygon($c,$metric,$i,
            array_map('cms_geodata_overlay_display_point',$quad),true);
    }
    $scene['title']=$labels['metric_title'];$scene['description']=$labels['metric_map'];
    array_splice($scene['layers'],1,0,[['id'=>'native-cells','visible'=>true,'objects'=>$objects]]);
    return ['scene'=>cms_visualizer_scene($scene),'omitted'=>$omitted];
}
function cms_visualizer_region_metric_model(array $shared,array $request,?array $base,CmsCoreApiContext $context,array $labels): ?array {
    $metric=$request['surface_metric']??'';if($metric==='') return null;
    cms_visualizer_region_metric_palette($metric);
    $v=$request['viewport']??['column_start'=>0,'column_end'=>$shared['region']['columns']-1,
        'row_start'=>0,'row_end'=>$shared['region']['rows']-1];
    $limit=match($metric){'solar-shadow','solar-duration'=>16,'solar-incidence'=>64,default=>256};
    if(($v['column_end']-$v['column_start'])*($v['row_end']-$v['row_start'])>$limit)
        return ['metric'=>$metric,'state'=>'zoom-required','result'=>null,'browser'=>null];
    $operation=cms_visualizer_region_metric_operation($metric);
    $solar=cms_visualizer_region_metric_solar($metric);
    $options=$solar?($request['solar']??throw new InvalidArgumentException('visualizer_region_solar_time')):[];
    if($metric==='solar-duration') {
        $cells=($v['column_end']-$v['column_start'])*($v['row_end']-$v['row_start']);
        $bins=(int)ceil(($options['end_utc']-$options['start_utc'])/$options['step_seconds']);
        if($cells*$bins>256||$cells*$bins*count($options['distances_m'])>8192)
            return ['metric'=>$metric,'state'=>'zoom-required','result'=>null,'browser'=>null];
    }
    try {$result=cms_core_api_call($operation,$shared+['viewport'=>$v]+$options,$context,1);}
    catch(CmsAstronomyUnavailable $e) {
        if(!$solar||!str_starts_with($e->getMessage(),'engine_')) throw $e;
        return ['metric'=>$metric,'state'=>'provider-unavailable','result'=>null,'browser'=>null];
    }
    // The solar result stays byte-identical to Astronomy's typed result.
    // Reuse Position's original native cell corners only for map geometry.
    $display=$result;
    if($solar&&$base!==null) {
        $geometry=cms_core_api_call('block.position.terrain_region_surface_metrics',$shared+['viewport'=>$v],$context,1);
        $display=cms_visualizer_region_solar_display($result,$geometry);
    }
    $map=$base===null?null:cms_visualizer_region_metric_map($display,$metric,$base,$context,$labels);
    $scene=$map['scene']??cms_visualizer_region_metric_grid($display,$metric,$labels);
    $browser=cms_visualizer_browser_model($scene,array_column($scene['layers'],'id'));
    $state=$result['state'];
    if($metric==='solar-shadow') $state=$result['unknown_cells']===$result['total_cells']?'unavailable':
        ($result['unknown_cells']>0?'partial':'complete');
    return ['metric'=>$metric,'state'=>$state,'result'=>$result,'result_sha256'=>cms_calculation_digest($result),
        'map_state'=>$base===null?'grid':($map===null?'grid-budget':'reviewed-map'),
        'omitted_map_cells'=>$map['omitted']??null,'browser'=>$browser]+($solar?['solar_request'=>$options]:[]);
}
function cms_visualizer_region_solar_display(array $result,array $geometry): array {
    if($result['viewport']!==$geometry['viewport']||$result['references']!==$geometry['references']||
        count($result['cells'])!==count($geometry['cells']))
        throw new LogicException('Solar native cell geometry mismatch.');
    foreach($result['cells'] as $i=>&$cell) {
        $source=$geometry['cells'][$i];
        foreach(['row','column','window_index','center','state','center_height_m'] as $key)
            if($cell[$key]!==$source[$key]) throw new LogicException('Solar native cell identity mismatch.');
        $cell['corners']=$source['corners'];
    }
    unset($cell);
    return $result;
}
