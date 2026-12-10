<?php
// SPDX-License-Identifier: MIT
// Minimized selected numerical projections of the already admitted
// observer model. No browser values, direct AI calls or new data grants.
require_once __DIR__.'/terrain-detail.php';
require_once __DIR__.'/section-solar-timeline.php';
require_once dirname(__DIR__,2).'/system/core/visualizer/terrain-region-evidence.php';

function veda_evidence_choice(array $model,string $kind,?int $epoch,array $source,array $result,int $count): array {
    $id=['kind'=>$kind,'epoch'=>$epoch,'count'=>$count,'plan_sha256'=>$source['plan_sha256'],
        'dataset_sha256'=>$source['dataset_sha256'],'observation_sha256'=>$model['binding']['observation_sha256'],
        'result_sha256'=>$result['result_sha256']];
    return $id+['selection_sha256'=>cms_calculation_digest($id)];
}
function veda_evidence_choices(array $reviewed,array $model): ?array {
    $plan=$reviewed['terrain_plan_sha256']??null;$source=$reviewed['source']??[];
    $dataset=$source['region_sha256']??$source['dataset_sha256']??null;
    $obs=$model['binding']['observation_sha256']??null;
    foreach([$plan,$dataset,$obs] as $digest)if(!veda_solar_cache_digest($digest))return null;
    $metric=$model['native_terrain_metrics']??null;$solar=$model['native_terrain_solar']??null;
    $section=$model['section_solar_timeline']??null;$out=[];
    $base=veda_native_metric_context($reviewed,$model);
    if($base!==null&&is_array($metric)&&$metric['plan_sha256']===$plan&&$metric['dataset_sha256']===$dataset&&
        $metric['source_sha256']===$base['source_sha256']&&$metric['viewport']===$base['viewport']&&
        veda_solar_cache_digest($metric['result_sha256']??null)&&count($metric['cells'])===$base['total_cells']&&$base['total_cells']<=256){
        $n=$base['total_cells'];$out[]=veda_evidence_choice($model,'metrics',null,$metric,$metric,$n);
        if(is_array($solar)&&$solar['state']==='ready'&&$solar['plan_sha256']===$plan&&$solar['dataset_sha256']===$dataset&&
            $solar['source_sha256']===$metric['source_sha256']&&$solar['viewport']===$metric['viewport']&&
            $solar['observation_sha256']===$obs&&$solar['track_sha256']===$model['observation']['track_sha256']&&
            $solar['engine']===$model['observation']['engine']&&$solar['total_cells']===$n&&
            $solar['epochs']===array_column($model['timeline']['frames'],'epoch')){
            foreach($solar['frames'] as $i=>$frame)if($frame['epoch']===$solar['epochs'][$i]&&
                veda_solar_cache_digest($frame['result_sha256'])&&count($frame['cells'])===$n)
                $out[]=veda_evidence_choice($model,'solar-frame',$frame['epoch'],$solar,$frame,$n);
            if(is_array($solar['duration'])&&veda_solar_cache_digest($solar['duration']['result_sha256'])&&
                count($solar['duration']['cells'])===$n)
                $out[]=veda_evidence_choice($model,'solar-duration',null,$solar,$solar['duration'],$n);
        }
    }
    if(is_array($section)&&$section['state']==='ready'){
        $context=veda_section_solar_context($reviewed,$model,$section['bearing']);
        if($context!==null&&$section['plan_sha256']===$plan&&$section['dataset_sha256']===$dataset&&
            $section['observation_sha256']===$obs&&$section['section_sha256']===$context['section_sha256']&&
            $section['track_sha256']===$context['track_sha256']&&$section['engine']===$context['engine']&&
            $section['points']===$context['points']&&$section['epochs']===$context['epochs']){
            $n=count($section['points']);
            foreach($section['frames'] as $i=>$frame)if($frame['epoch']===$section['epochs'][$i]&&
                veda_solar_cache_digest($frame['result_sha256'])&&count($frame['rows'])===$n)
                $out[]=veda_evidence_choice($model,'section',$frame['epoch'],$section,$frame,$n);
        }
    }
    return $out?['format'=>1,'observation_sha256'=>$obs,'choices'=>$out]:null;
}
function veda_evidence_pick(array $reviewed,array $model,string $kind,string $rawEpoch,string $expected): array {
    if(!in_array($kind,['metrics','solar-frame','solar-duration','section'],true)||
        !veda_solar_cache_digest($expected)||
        ($rawEpoch!==''&&(!preg_match('/^-?(?:0|[1-9][0-9]{0,11})$/D',$rawEpoch)||(string)(int)$rawEpoch!==$rawEpoch)))
        throw new InvalidArgumentException('Veda evidence selection.');
    $epoch=$rawEpoch===''?null:(int)$rawEpoch;
    $choices=veda_evidence_choices($reviewed,$model);
    foreach($choices['choices']??[] as $c)if($c['kind']===$kind&&$c['epoch']===$epoch&&hash_equals($c['selection_sha256'],$expected))return $c;
    throw new DomainException('Veda evidence source changed.');
}
function veda_evidence_packet(array $reviewed,array $model,string $kind,string $rawEpoch,string $expected,string $rows): array {
    $choice=veda_evidence_pick($reviewed,$model,$kind,$rawEpoch,$expected);$epoch=$choice['epoch'];
    $metric=$model['native_terrain_metrics']??null;$solar=$model['native_terrain_solar']??null;$section=$model['section_solar_timeline']??null;
    $packet=['format'=>1,'kind'=>'selected-veda-'.$kind,'selection_source_sha256'=>$expected,
        'result_sha256'=>$choice['result_sha256'],'dataset_sha256'=>$choice['dataset_sha256'],
        'selection_count'=>$choice['count'],'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal',
        'units'=>['height'=>'m','angles'=>'degrees','distance'=>'m','time'=>'seconds','factor'=>'dimensionless'],
        'coverage'=>'reviewed sampled terrain only; no continuous shadow or irradiance inference'];
    if($kind==='section'){
        $frame=null;foreach($section['frames'] as $f)if($f['epoch']===$epoch)$frame=$f;
        $indices=cms_visualizer_region_evidence_rows($rows,$section['points'],'station_index');
        $selected=[];
        foreach($indices as $c){
            $i=$c['station_index'];$selected[]=array_intersect_key($c,array_fill_keys(['station_index','distance_m','height_m','state'],true))+$frame['rows'][$i];
        }
        // Do not export observer coordinates or unselected stations, even
        // through a boundary that includes a neighbouring unselected point.
        $packet+=['operation'=>'sampled-section-solar-centre-v1','utc'=>$epoch,'bearing_degrees'=>$section['bearing'],
            'engine'=>$section['engine'],'distances_m'=>$section['distances_m'],'selected_stations'=>$selected];
    }else{
        $indices=cms_visualizer_region_evidence_rows($rows,$metric['cells'],'cell_index');$selected=[];
        $frame=null;
        if($kind==='solar-frame')foreach($solar['frames'] as $f)if($f['epoch']===$epoch)$frame=$f;
        if($kind==='solar-duration')$frame=$solar['duration'];
        foreach($indices as $c){
            $i=$c['cell_index'];
            // Relative native indices and numerical facts only: no raw
            // observer or cell geographic coordinates in the AI projection.
            $item=array_intersect_key($c,array_fill_keys(['cell_index','row','column','state','center_height_m','slope_degrees','aspect_degrees'],true));
            $selected[]=$frame===null?$item:$item+$frame['cells'][$i];
        }
        $packet+=['viewport'=>$metric['viewport'],'selected_cells'=>$selected,'aspect_reference'=>'downhill-geodetic-north-clockwise'];
        if($kind==='metrics')$packet+=['operation'=>'block.position.terrain_region_surface_metrics','operation_version'=>1];
        else{
            $packet+=['operation'=>$kind==='solar-frame'?'block.astronomy.terrain_region_solar_shadows':'block.astronomy.terrain_region_solar_duration',
                'operation_version'=>1,'engine'=>$solar['engine'],'distances_m'=>$solar['distances_m']];
            if($kind==='solar-frame')$packet['utc']=$epoch;
            else $packet+=array_intersect_key($solar,array_fill_keys(['start_utc','end_utc_exclusive','step_seconds'],true))+
                ['bins'=>$frame['bins'],'time_basis'=>'midpoint-bin estimates; unknown duration is not dark'];
        }
    }
    $packet['sources']=array_map(static fn(array $s):array=>array_intersect_key($s,array_fill_keys(['dataset_sha256','source_sha256','revision','license','attribution'],true)),
        $reviewed['source']['region_sources']??[$reviewed['source']]);
    if(strlen(cms_calculation_json($packet))>CMS_SELECTED_FILE_BYTES)
        throw new LengthException('Veda selected evidence exceeds shared private file budget.');
    return $packet;
}
