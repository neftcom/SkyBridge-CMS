<?php
// SPDX-License-Identifier: MIT
// Presentation description of an admitted native lattice and its current
// calculation budget. This is not a data selector or a new numerical API.
require_once __DIR__.'/terrain-solar.php';
function veda_terrain_detail(array $reviewed,array $model,string $radius,string $mode): ?array {
    $base=veda_native_metric_context($reviewed,$model);
    if($base===null)return null;
    $mesh=$reviewed['terrain']['mesh'];$n=$reviewed['terrain_navigation'];$r=$n['spec']['region'];
    $surface=$model['observation']['terrain_surface'];$metrics=$model['native_terrain_metrics']??null;
    $binding=$model['binding']['observation_sha256']??null;
    if(!is_string($binding)||!preg_match('/^[a-f0-9]{64}$/D',$binding)||
        !is_int($r['columns'])||!is_int($r['rows'])||min($r['columns'],$r['rows'])<2||max($r['columns'],$r['rows'])>1024||
        $base['viewport']['column_end']>=$r['columns']||$base['viewport']['row_end']>=$r['rows']||
        !is_int($mesh['stride'])||$mesh['stride']<1||$mesh['stride']!==$surface['stride']||
        $mesh['represented_viewport_cells']!==$surface['represented_cells']||
        $mesh['omitted_viewport_cells']!==$surface['omitted_cells']||
        $surface['represented_cells']+$surface['omitted_cells']!==$base['total_cells']||
        !is_array($metrics)||$metrics['viewport']!==$base['viewport']||$metrics['source_sha256']!==$base['source_sha256']||
        $metrics['plan_sha256']!==$base['plan_sha256']||$metrics['total_cells']!==$base['total_cells'])return null;
    $solar=null;
    if($mode!=='off'){
        $p=veda_solar_context($reviewed,$model,$mode);
        if($p===null)return null;
        $solar=array_intersect_key($p,array_fill_keys(['mode','start_utc','end_utc_exclusive','step_seconds','epochs'],true))+
            ['distances_m'=>cms_visualizer_sky_terrain_grid($radius)['distances_m']];
    }
    return ['format'=>1,'plan_sha256'=>$base['plan_sha256'],'dataset_sha256'=>$base['dataset_sha256'],
        'source_sha256'=>$base['source_sha256'],'observation_sha256'=>$binding,
        'region'=>['columns'=>$r['columns'],'rows'=>$r['rows']],'viewport'=>$base['viewport'],
        'total_cells'=>$base['total_cells'],'stride'=>$mesh['stride'],'represented_cells'=>$surface['represented_cells'],
        'omitted_cells'=>$surface['omitted_cells'],'faces'=>$surface['faces'],'solar'=>$solar];
}
