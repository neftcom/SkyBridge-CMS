<?php
// SPDX-License-Identifier: MIT
// Spatial request orchestration only. The existing typed Astronomy
// operations retain their original per-call limits and numerical ownership.
// Each window still receives ALL admitted regional terrain tiles for rays.

function veda_solar_window_rectangles(array $viewport,int $limit): array {
    if($limit<1||$limit>16)throw new InvalidArgumentException('Solar window capacity.');
    $w=(int)floor(sqrt($limit));$h=intdiv($limit,$w);
    $out=[];
    // Stable grid anchored to native lattice zero, not the camera. Clip
    // half-open outer windows to the requested native cell rectangle.
    for($row=$viewport['row_start'];$row<$viewport['row_end'];$row=$endRow){
        $endRow=min($viewport['row_end'],(intdiv($row,$h)+1)*$h);
        for($col=$viewport['column_start'];$col<$viewport['column_end'];$col=$endCol){
            $endCol=min($viewport['column_end'],(intdiv($col,$w)+1)*$w);
            $out[]=['column_start'=>$col,'column_end'=>$endCol,'row_start'=>$row,'row_end'=>$endRow];
        }
    }
    return $out;
}
function veda_solar_window_plan(array $base,array $distances): ?array {
    $v=$base['viewport']??null;$count=$base['total_cells']??null;
    if(!is_array($v)||!is_int($count)||$count<1||$count>256||
        !in_array($base['mode']??null,['frames','duration','both'],true)||
        !is_array($base['epochs']??null)||!$base['epochs']||count($base['epochs'])>512||
        !is_int($base['start_utc']??null)||!is_int($base['end_utc_exclusive']??null)||
        !is_int($base['step_seconds']??null)||$base['step_seconds']<60||$base['step_seconds']>3600||
        $base['end_utc_exclusive']<=$base['start_utc']||$base['end_utc_exclusive']-$base['start_utc']>86400||
        !array_is_list($distances)||!$distances||count($distances)>128)return null;
    foreach(['column_start','column_end','row_start','row_end'] as $k)
        if(!is_int($v[$k]??null)||$v[$k]<0||$v[$k]>1023)return null;
    if($v['column_end']<=$v['column_start']||$v['row_end']<=$v['row_start']||
        ($v['column_end']-$v['column_start'])*($v['row_end']-$v['row_start'])!==$count)return null;
    $last=0.0;
    foreach($distances as $d){
        if(!veda_solar_decimal($d,1,500000)||(float)$d<=$last)return null;
        $last=(float)$d;
    }
    $bins=(int)ceil(($base['end_utc_exclusive']-$base['start_utc'])/$base['step_seconds']);
    $frames=$base['mode']==='duration'?0:count($base['epochs']);
    $period=$base['mode']==='frames'?0:$bins;$radials=count($distances);
    $work=($frames+$period)*$count;$samples=$work*$radials;
    // Aggregate synchronous request budget, independent of actual sunlight
    // or gaps. Never trade missing data or coarser DEM for a cheap pass.
    if($period>96||$work>2048||$samples>65536)return null;
    $instantLimit=min(16,intdiv(2048,$radials));
    $durationLimit=$period?min(16,intdiv(256,$period),intdiv(8192,$period*$radials)):0;
    if($instantLimit<1||($period&&$durationLimit<1))return null;
    $instant=$frames?veda_solar_window_rectangles($v,$instantLimit):[];
    $duration=$period?veda_solar_window_rectangles($v,$durationLimit):[];
    $calls=count($instant)*$frames+count($duration);
    if($calls<1||$calls>192)return null;
    return ['format'=>1,'algorithm'=>'native-solar-aligned-window-v1','frame_windows'=>$instant,
        'duration_windows'=>$duration,'potential_cell_times'=>$work,'potential_radial_samples'=>$samples,'api_calls'=>$calls];
}

function veda_solar_window_slice(array $base,array $native,array $window): array {
    $v=$base['viewport'];$width=$v['column_end']-$v['column_start'];
    if($window['column_start']<$v['column_start']||$window['column_end']>$v['column_end']||
        $window['row_start']<$v['row_start']||$window['row_end']>$v['row_end']||
        $window['column_start']>=$window['column_end']||$window['row_start']>=$window['row_end'])
        throw new LogicException('Solar window outside native viewport.');
    $indices=[];$cells=[];$available=0;
    for($r=$window['row_start'];$r<$window['row_end'];++$r)
        for($c=$window['column_start'];$c<$window['column_end'];++$c){
            $i=($r-$v['row_start'])*$width+$c-$v['column_start'];
            $cell=$native['cells'][$i]??null;
            if(!is_array($cell)||$cell['row']!==$r||$cell['column']!==$c)
                throw new LogicException('Solar window metric identity.');
            $indices[]=$i;$cells[]=$cell;if($cell['state']==='ok')++$available;
        }
    $child=array_replace($base,['viewport'=>$window,'total_cells'=>count($indices)]);
    $metrics=array_replace($native,['viewport'=>$window,'total_cells'=>count($indices),
        'available_cells'=>$available,'cells'=>$cells]);
    return ['base'=>$child,'metrics'=>$metrics,'indices'=>$indices];
}
function veda_solar_window_slices(array $base,array $native,array $windows): array {
    $covered=[];$slices=[];
    foreach($windows as $window){
        $slice=veda_solar_window_slice($base,$native,$window);
        foreach($slice['indices'] as $i){
            if(isset($covered[$i]))throw new LogicException('Duplicate solar window cell.');
            $covered[$i]=true;
        }
        $slices[]=$slice;
    }
    if($windows&&count($covered)!==$base['total_cells'])throw new LogicException('Incomplete solar window coverage.');
    return $slices;
}
// A window receipt is the digest of the original typed numerical result.
// The outer receipt binds the entire ordered mosaic and its exact values,
// not a fictitious response from the Astronomy API for the whole region.
function veda_solar_mosaic_receipt(array $base,array $distances,string $kind,array $windows,array $result): string {
    return cms_calculation_digest(['algorithm'=>'veda-native-solar-window-mosaic-v1','kind'=>$kind,
        'plan_sha256'=>$base['plan_sha256'],'dataset_sha256'=>$base['dataset_sha256'],
        'source_sha256'=>$base['source_sha256'],'observation_sha256'=>$base['observation_sha256'],
        'track_sha256'=>$base['track_sha256'],'engine'=>$base['engine'],'viewport'=>$base['viewport'],
        'distances_m'=>$distances,'start_utc'=>$base['start_utc'],'end_utc_exclusive'=>$base['end_utc_exclusive'],
        'step_seconds'=>$base['step_seconds'],'windows'=>$windows,'result'=>$result]);
}
function veda_solar_mosaic(array $base,array $slices,array $distances,array $references,
    string $kind,?int $epoch,callable $read,?array $cache,array &$stats): array {
    $cells=[];$receipts=[];$bins=null;$windows=[];
    foreach($slices as $s){
        $window=$s['base']['viewport'];
        $operation=$kind==='frames'?'block.astronomy.terrain_region_solar_shadows':'block.astronomy.terrain_region_solar_duration';
        cms_core_block_api_assert_caller($operation,__FILE__,1);
        $query=['operation'=>$operation,'version'=>1,'viewport'=>$window,'distances_m'=>$distances]+
            ($kind==='frames'?['utc'=>$epoch]:['start_utc'=>$base['start_utc'],'end_utc_exclusive'=>$base['end_utc_exclusive'],
                'step_seconds'=>$base['step_seconds']]);
        $validate=static function(array $reply)use($operation,$s,$references,$distances,$kind,$epoch):array {
            $def=cms_core_block_api_definitions()[$operation];
            if($def['version']!==1||!cms_core_api_type($reply,$def['result']))throw new LogicException('Solar cache typed result mismatch.');
            return $kind==='frames'?veda_solar_frame($s['base'],$s['metrics'],$reply,$references,$distances,$epoch):
                veda_solar_duration($s['base'],$s['metrics'],$reply,$references,$distances);
        };
        $part=veda_solar_cache_resolve($cache,$query,static fn()=>$read($kind,$window,$epoch),$validate,$stats);
        if($kind==='duration'){
            if($bins!==null&&$bins!==$part['bins'])throw new LogicException('Solar mosaic time grid mismatch.');
            $bins=$part['bins'];
        }
        $windows[]=$window;$receipts[]=$part['result_sha256'];
        foreach($s['indices'] as $j=>$i){
            if(isset($cells[$i]))throw new LogicException('Duplicate mosaic value.');
            $cells[$i]=$part['cells'][$j];
        }
    }
    if(count($cells)!==$base['total_cells'])throw new LogicException('Incomplete mosaic.');
    ksort($cells,SORT_NUMERIC);
    if(array_keys($cells)!==range(0,$base['total_cells']-1))throw new LogicException('Mosaic cell identity.');
    $result=($kind==='frames'?['epoch'=>$epoch]:['bins'=>$bins])+['cells'=>$cells,'window_sha256'=>$receipts];
    return $result+['result_sha256'=>veda_solar_mosaic_receipt($base,$distances,$kind,$windows,$result)];
}
function veda_solar_window_run(array $base,array $native,array $distances,array $references,array $plan,callable $read,?array $cache=null): array {
    if($plan!==veda_solar_window_plan($base,$distances)||count($native['cells'])!==$base['total_cells']||
        $native['viewport']!==$base['viewport']||$native['source_sha256']!==$base['source_sha256'])
        throw new LogicException('Solar mosaic plan mismatch.');
    $instant=veda_solar_window_slices($base,$native,$plan['frame_windows']);
    $duration=veda_solar_window_slices($base,$native,$plan['duration_windows']);
    $frames=[];$period=null;$stats=veda_solar_cache_stats();
    foreach($instant?$base['epochs']:[] as $epoch)
        $frames[]=veda_solar_mosaic($base,$instant,$distances,$references,'frames',$epoch,$read,$cache,$stats);
    if($duration)$period=veda_solar_mosaic($base,$duration,$distances,$references,'duration',null,$read,$cache,$stats);
    return ['window_plan'=>$plan,'frames'=>$frames,'duration'=>$period,'cache'=>$stats];
}
