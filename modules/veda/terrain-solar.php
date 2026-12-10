<?php
// SPDX-License-Identifier: MIT
// Veda presentation composition. Astronomy and Position own all numerical
// results; re-admit the reviewed regional source before using their APIs.
require_once __DIR__.'/terrain-metrics.php';
require_once __DIR__.'/terrain-solar-windows.php';
require_once __DIR__.'/solar-cache.php';

function veda_solar_context(array $reviewed,array $model,string $mode): ?array {
    if(!in_array($mode,['frames','duration','both'],true))return null;
    $metric=veda_native_metric_context($reviewed,$model);
    if($metric===null)return null;
    $epochs=array_column($model['timeline']['frames']??[],'epoch');
    $in=$reviewed['input'];
    if(($in['mode']??null)!=='topocentric-geometric'||!$epochs||
        $epochs[0]!==$in['start_utc']||end($epochs)!==$in['end_utc']-1||$in['step_seconds']<1||
        !is_string($model['binding']['observation_sha256']??null)||
        !preg_match('/^[a-f0-9]{64}$/D',$model['binding']['observation_sha256']))return null;
    $last=null;
    foreach($epochs as $epoch){
        if(!is_int($epoch)||($last!==null&&($epoch<=$last||$epoch!==min($in['end_utc']-1,$last+$in['step_seconds'])))||$epoch<$in['start_utc']||$epoch>=$in['end_utc']||
            (($epoch-$in['start_utc'])%$in['step_seconds']!==0&&$epoch!==$in['end_utc']-1))return null;
        $last=$epoch;
    }
    $native=$model['native_terrain_metrics']??null;
    $ready=is_array($native)&&$native['source_sha256']===$metric['source_sha256']&&
        $native['dataset_sha256']===$metric['dataset_sha256']&&$native['viewport']===$metric['viewport']&&
        $native['plan_sha256']===$metric['plan_sha256']&&$native['result_sha256']!==null&&
        count($native['cells'])===$metric['total_cells'];
    return ['format'=>2,'mode'=>$mode,'plan_sha256'=>$metric['plan_sha256'],'dataset_sha256'=>$metric['dataset_sha256'],
        'source_sha256'=>$metric['source_sha256'],'observation_sha256'=>$model['binding']['observation_sha256'],
        'track_sha256'=>$model['observation']['track_sha256'],'engine'=>$model['observation']['engine'],
        'viewport'=>$metric['viewport'],'total_cells'=>$metric['total_cells'],'epochs'=>$epochs,
        'start_utc'=>$in['start_utc'],'end_utc_exclusive'=>$in['end_utc'],'step_seconds'=>$in['step_seconds'],
        'state'=>$metric['total_cells']>256?'budget':($ready?'pending':'unavailable'),
        'distances_m'=>[],'frames'=>[],'duration'=>null,'window_plan'=>null];
}
function veda_solar_budget(array $base,array $distances): bool {
    return veda_solar_window_plan($base,$distances)!==null;
}
function veda_solar_decimal(mixed $v,float $min,float $max): bool {
    return is_string($v)&&is_numeric($v)&&is_finite((float)$v)&&(float)$v>=$min&&(float)$v<=$max;
}
function veda_solar_source(array $base,array $native,array $reply,array $references,array $distances): void {
    if($reply['engine']!==$base['engine']||$reply['viewport']!==$base['viewport']||
        $reply['references']!==$references||$reply['total_cells']!==$base['total_cells']||
        $reply['available_cells']!==$native['available_cells']||
        !veda_solar_decimal($reply['maximum_distance_m'],1,500000)||
        (float)$reply['maximum_distance_m']!==(float)end($distances)||
        $reply['observer_offset_m']!=='0.01'||count($reply['cells'])!==$base['total_cells'])
        throw new LogicException('Solar source mismatch.');
    foreach($reply['cells'] as $i=>$c)foreach(['row','column','center','state','center_height_m','slope_degrees','aspect_degrees'] as $k)
        if($c[$k]!==$native['cells'][$i][$k])throw new LogicException('Solar native cell mismatch.');
}
function veda_solar_frame(array $base,array $native,array $reply,array $references,array $distances,int $epoch): array {
    veda_solar_source($base,$native,$reply,$references,$distances);
    if($reply['algorithm']!=='topocentric-native-cell-sampled-solar-shadows-v1'||
        $reply['coverage']!=='native-cell-centres-sampled-geodesic-rays-only'||$reply['utc']!==$epoch)
        throw new LogicException('Solar frame identity mismatch.');
    $cells=[];
    foreach($reply['cells'] as $c){
        $state=$c['shadow_state'];$factor=$c['sampled_direct_factor'];$cos=$c['incidence_cosine'];
        if(!in_array($state,['sampled-clear','sampled-obstructed','back-facing','sampled-contact','unknown'],true)||
            ($c['state']==='ok'?!veda_solar_decimal($cos,-1,1):$cos!==null||$state!=='unknown')||
            (match($state){'sampled-clear'=>!veda_solar_decimal($factor,0,1)||(float)$factor<=0,
                'sampled-obstructed','back-facing'=>!veda_solar_decimal($factor,0,0),default=>$factor!==null}))
            throw new LogicException('Invalid solar cell state.');
        $cells[]=array_intersect_key($c,array_fill_keys(['shadow_state','sampled_direct_factor','incidence_cosine',
            'unoccluded_projected_factor','solar_altitude_degrees','solar_azimuth_degrees','sampled_clearance_degrees',
            'available_radial_samples'],true));
    }
    return ['epoch'=>$epoch,'result_sha256'=>cms_calculation_digest($reply),'cells'=>$cells];
}
function veda_solar_duration(array $base,array $native,array $reply,array $references,array $distances): array {
    veda_solar_source($base,$native,$reply,$references,$distances);
    $seconds=$base['end_utc_exclusive']-$base['start_utc'];
    if($reply['algorithm']!=='topocentric-native-cell-midpoint-solar-shadow-bins-v1'||
        $reply['coverage']!=='sampled-time-bins-and-radial-rays-only'||$reply['start_utc']!==$base['start_utc']||
        $reply['end_utc_exclusive']!==$base['end_utc_exclusive']||$reply['step_seconds']!==$base['step_seconds']||
        $reply['duration_seconds']!==$seconds)throw new LogicException('Solar period identity mismatch.');
    $bins=$reply['time_bins'];$left=$base['start_utc'];
    foreach($bins as $b){
        $right=min($base['end_utc_exclusive'],$left+$base['step_seconds']);
        if($right<=$left||$b!==['start_utc'=>$left,'end_utc_exclusive'=>$right,'sample_utc'=>$left+intdiv($right-$left,2)])
            throw new LogicException('Solar period grid mismatch.');
        $left=$right;
    }
    if($left!==$base['end_utc_exclusive']||count($bins)*$base['total_cells']!==$reply['total_cell_bins'])
        throw new LogicException('Solar period coverage mismatch.');
    $cells=[];
    foreach($reply['cells'] as $c){
        $lit=$c['sampled_lit_bin_seconds'];$dark=$c['sampled_dark_bin_seconds'];$unknown=$c['unknown_bin_seconds'];
        $fraction=$c['sampled_lit_fraction'];
        if(min($lit,$dark,$unknown)<0||$lit+$dark+$unknown!==$seconds||
            ($unknown===0?!veda_solar_decimal($fraction,0,1):$fraction!==null))
            throw new LogicException('Solar duration coverage mismatch.');
        $cells[]=array_intersect_key($c,array_fill_keys(['sampled_lit_bin_seconds','sampled_dark_bin_seconds',
            'unknown_bin_seconds','sampled_lit_fraction','known_bin_projected_seconds'],true));
    }
    return ['result_sha256'=>cms_calculation_digest($reply),'bins'=>count($bins),'cells'=>$cells];
}
// Bind the native cell-centre result to the two ORIGINAL triangles of that
// exact cell. Coarse triangles, gaps and mixed sources have no substitute.
function veda_solar_surface_binding(array $base,array $reviewed,array $model): ?array {
    $mesh=$reviewed['terrain']['mesh']??null;$region=$reviewed['terrain_navigation']['spec']['region']??null;
    $native=$model['native_terrain_metrics']??null;$v=$base['viewport'];
    if(!is_array($mesh)||!is_array($region)||!is_array($native)||
        ($mesh['algorithm']??null)!=='aligned-regional-enu-viewport-mesh-v1'||($mesh['stride']??null)!==1||
        ($mesh['viewport']??null)!==$v||($native['viewport']??null)!==$v||
        ($native['source_sha256']??null)!==$base['source_sha256']||
        hash('sha256',cms_visualizer_dataset_bytes($mesh))!==$base['source_sha256'])return null;
    $columns=$region['columns']??null;$rows=$region['rows']??null;
    if(!is_int($columns)||!is_int($rows)||$columns<2||$rows<2||$columns>1024||$rows>1024||
        $v['column_end']>=$columns||$v['row_end']>=$rows||
        ($mesh['region_cells']??null)!==($columns-1)*($rows-1))return null;
    $nodes=$mesh['node_indices'];$faces=$mesh['faces'];$cells=$native['cells'];
    if(!array_is_list($nodes)||count($nodes)!==count($mesh['vertices'])||count(array_unique($nodes))!==count($nodes)||
        count($cells)!==$base['total_cells']||!$faces||count($faces)!==2*$native['available_cells']||
        count($faces)!==2*$mesh['represented_viewport_cells'])return null;
    foreach($nodes as $node)if(!is_int($node)||$node<0||$node>=$columns*$rows)return null;
    foreach(['earth','local'] as $panel){
        $surface=$model[$panel]['surface']??null;
        if(!is_array($surface)||$surface['source_sha256']!==$base['source_sha256']||
            count($surface['vertices'])!==count($nodes)||count($surface['faces'])!==count($faces))return null;
        foreach($faces as $i=>$f){
            $out=$surface['faces'][$i];
            if($out['id']!=='face-'.$i||[$out['a'],$out['b'],$out['c']]!==[$f['a'],$f['b'],$f['c']])return null;
        }
    }
    $width=$v['column_end']-$v['column_start'];$pairs=[];$indices=[];
    foreach($faces as $f){
        $n=[];
        foreach(['a','b','c'] as $key){
            $index=$f[$key]??null;
            if(!is_int($index)||!isset($nodes[$index]))return null;
            $n[]=$nodes[$index];
        }
        sort($n,SORT_NUMERIC);$sw=$n[0];$row=intdiv($sw,$columns);$column=$sw%$columns;
        if($row<$v['row_start']||$row>=$v['row_end']||$column<$v['column_start']||$column>=$v['column_end'])return null;
        $part=match($n){[$sw,$sw+1,$sw+$columns+1]=>1,[$sw,$sw+$columns,$sw+$columns+1]=>2,default=>0};
        $i=($row-$v['row_start'])*$width+$column-$v['column_start'];
        if($part===0||(($pairs[$i]??0)&$part)!==0||($cells[$i]['state']??null)!=='ok'||
            $cells[$i]['row']!==$row||$cells[$i]['column']!==$column)return null;
        $pairs[$i]=($pairs[$i]??0)|$part;$indices[]=$i;
    }
    foreach($cells as $i=>$c)if(($pairs[$i]??0)!==($c['state']==='ok'?3:0))return null;
    return ['format'=>1,'source_sha256'=>$base['source_sha256'],'columns'=>$columns,'rows'=>$rows,
        'node_indices'=>$nodes,'cell_indices'=>$indices];
}

function veda_observer_solar(PDO $db,array $reviewed,array $model,string $radius,int $now,string $mode): ?array {
    $base=veda_solar_context($reviewed,$model,$mode);
    if($base===null||$base['state']!=='pending')return $base;
    $base['state']='unavailable';$distances=cms_visualizer_sky_terrain_grid($radius)['distances_m'];
    $windows=veda_solar_window_plan($base,$distances);
    if($windows===null)return array_replace($base,['state'=>'budget']);
    try{
        return cms_transaction($db,static function(PDO $db)use($base,$reviewed,$model,$radius,$now,$distances,$windows):array {
            $point=array_intersect_key($reviewed['input']['observer'],array_fill_keys(['latitude','longitude'],true));
            $plan=cms_geodata_observer_terrain_plan_inside($db,$point,$radius,$now);$source=$plan['source'];
            if($source===null||$plan['plan_sha256']!==$base['plan_sha256']||
                $plan['catalogue_sha256']!==$reviewed['source']['catalogue_sha256']||
                ($source['region_sha256']??$source['dataset_sha256'])!==$base['dataset_sha256'])return $base;
            $spec=$plan['regional']??cms_visualizer_sky_tile_region($plan['tile']);
            if(array_intersect_key($spec,array_fill_keys(['region','anchor_longitude','window_rows','window_columns'],true))!==
                $reviewed['terrain_navigation']['spec'])return $base;
            $references=array_map(static fn(array $w):array=>['index'=>$w['index'],'reference'=>$w['reference']],
                $reviewed['terrain']['mesh']['windows']);
            $ctx=CmsCoreApiContext::session($db);$native=$model['native_terrain_metrics'];
            // The complete reviewed regional mosaic is passed to every call.
            // Never trim obstacle search to the calculation window.
            $read=static function(string $kind,array $view,?int $epoch)use($spec,$distances,$base,$ctx,$source):array {
                if(PHP_SAPI!=='cli'&&time()>=$source['valid_until'])throw new DomainException('Terrain source review expired.');
                $request=$spec+['viewport'=>$view,'distances_m'=>$distances];
                return $kind==='frames'?cms_core_api_call('block.astronomy.terrain_region_solar_shadows',$request+['utc'=>$epoch],$ctx,1):
                    cms_core_api_call('block.astronomy.terrain_region_solar_duration',$request+[
                        'start_utc'=>$base['start_utc'],'end_utc'=>$base['end_utc_exclusive'],'step_seconds'=>$base['step_seconds']],$ctx,1);
            };
            $cache=veda_solar_cache_scope($db,$base,$plan,$spec,$references,$now);
            $result=veda_solar_window_run($base,$native,$distances,$references,$windows,$read,$cache);
            if(PHP_SAPI!=='cli'&&time()>=$source['valid_until'])return $base;
            return array_replace($base,$result,['state'=>'ready','distances_m'=>$distances,
                'surface_binding'=>veda_solar_surface_binding($base,$reviewed,$model)]);
        });
    }catch(Throwable $e){error_log('Veda native solar analysis unavailable: '.get_class($e));return $base;}
}
