<?php
// SPDX-License-Identifier: MIT
// Display native Position metrics for the same reviewed region and viewport.
// No gradient calculation, raw source publication, new grant or network IO.
require_once dirname(__DIR__,2).'/system/core/visualizer/sky-terrain.php';

function veda_native_metric_context(array $reviewed,array $model): ?array {
    $mesh=$reviewed['terrain']['mesh']??null;$n=$reviewed['terrain_navigation']??null;
    $s=$model['observation']['terrain_surface']??null;
    if(!is_array($mesh)||!is_array($n)||!is_array($s)||empty($mesh['faces'])||
        !preg_match('/^[a-f0-9]{64}$/D',$n['plan_sha256']??'')||
        $s['dataset_sha256']!==($reviewed['terrain']['dataset_sha256']??null)||
        $s['source_sha256']!==hash('sha256',cms_visualizer_dataset_bytes($mesh))||
        $s['faces']!==count($mesh['faces'])||$mesh['viewport']!==$n['viewport'])return null;
    $v=$n['viewport'];$count=($v['column_end']-$v['column_start'])*($v['row_end']-$v['row_start']);
    if($count<1||$count!==$mesh['viewport_cells'])return null;
    return ['format'=>1,'plan_sha256'=>$n['plan_sha256'],'dataset_sha256'=>$s['dataset_sha256'],
        'source_sha256'=>$s['source_sha256'],'viewport'=>$v,'total_cells'=>$count,
        'state'=>$count>256?'zoom-required':'unavailable','available_cells'=>0,'flat_cells'=>0,
        'result_sha256'=>null,'cells'=>[]];
}
function veda_native_metric_packet(array $base,array $mesh,array $native): array {
    $references=array_map(static fn(array $w):array=>['index'=>$w['index'],'reference'=>$w['reference']],$mesh['windows']);
    if($base['total_cells']>256||$native['algorithm']!=='bilinear-centre-wgs84-ellipsoid-gradient-v1'||
        $native['coverage']!=='native-cell-centres-only'||$native['aspect_reference']!=='downhill-geodetic-north-clockwise'||
        $native['viewport']!==$base['viewport']||$native['references']!==$references||
        $native['total_cells']!==$base['total_cells']||count($native['cells'])!==$base['total_cells'])
        throw new LogicException('Veda native metric source mismatch.');
    $v=$base['viewport'];$cells=[];$available=0;$flat=0;$i=0;
    for($row=$v['row_start'];$row<$v['row_end'];++$row)for($column=$v['column_start'];$column<$v['column_end'];++$column){
        $c=$native['cells'][$i++];
        if($c['row']!==$row||$c['column']!==$column||!in_array($c['state'],['ok','nodata','unavailable-window'],true))
            throw new LogicException('Veda native metric cell mismatch.');
        if($c['state']==='ok') {++$available;if($c['aspect_degrees']===null)++$flat;}
        elseif($c['slope_degrees']!==null||$c['aspect_degrees']!==null)
            throw new LogicException('Veda native metric missing cell mismatch.');
        $cells[]=array_intersect_key($c,array_fill_keys(['row','column','center','state','center_height_m','slope_degrees','aspect_degrees'],true));
    }
    $state=$available===0?'unavailable':($available===$base['total_cells']?'complete':'partial');
    if($native['available_cells']!==$available||$native['flat_cells']!==$flat||$native['state']!==$state)
        throw new LogicException('Veda native metric coverage mismatch.');
    return array_replace($base,['state'=>$state,'available_cells'=>$available,'flat_cells'=>$flat,
        'result_sha256'=>cms_calculation_digest($native),'cells'=>$cells]);
}
function veda_observer_native_metrics(PDO $db,array $reviewed,array $model,string $radius,int $now): ?array {
    $base=veda_native_metric_context($reviewed,$model);
    if($base===null||$base['state']==='zoom-required')return $base;
    // The existing owner catalogue guard rechecks current rights and expiry.
    // Re-admit the same physical plan; do not use browser-supplied tiles.
    try {
        return cms_transaction($db,static function(PDO $db)use($base,$reviewed,$radius,$now):array {
            $point=array_intersect_key($reviewed['input']['observer'],array_fill_keys(['latitude','longitude'],true));
            $plan=cms_geodata_observer_terrain_plan_inside($db,$point,$radius,$now);$source=$plan['source'];
            if($source===null||$plan['plan_sha256']!==$base['plan_sha256']||
                ($source['region_sha256']??$source['dataset_sha256'])!==$base['dataset_sha256'])return $base;
            $spec=$plan['regional']??cms_visualizer_sky_tile_region($plan['tile']);
            if(array_intersect_key($spec,array_fill_keys(['region','anchor_longitude','window_rows','window_columns'],true))!==
                $reviewed['terrain_navigation']['spec'])return $base;
            $native=cms_core_api_call('block.position.terrain_region_surface_metrics',$spec+['viewport'=>$base['viewport']],
                CmsCoreApiContext::session($db),1);
            if(PHP_SAPI!=='cli'&&time()>=$source['valid_until'])return $base;
            return veda_native_metric_packet($base,$reviewed['terrain']['mesh'],$native);
        });
    } catch(Throwable $e){error_log('Veda native terrain metrics unavailable: '.get_class($e));return $base;}
}
