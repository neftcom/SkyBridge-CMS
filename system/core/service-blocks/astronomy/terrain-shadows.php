<?php
// SPDX-License-Identifier: MIT
// Sampled solar shadow candidates on native terrain cells. The observer
// is explicitly raised by 1 cm to avoid a below-surface numerical contact.
// The result is a directional projected factor, not irradiance or a
// continuous proof of unobstructed sunlight.
function cms_astronomy_terrain_region_solar_shadows(array $in): array {
    $v=$in['viewport'];$count=($v['column_end']-$v['column_start'])*($v['row_end']-$v['row_start']);
    if($count<1||$count>16||!$in['distances_m']||count($in['distances_m'])>128||
        $count*count($in['distances_m'])>2048)
        throw new CmsAstronomyInput('terrain_solar_shadow_budget');
    $keys=['region','anchor_longitude','window_rows','window_columns','tiles'];
    $region=array_intersect_key($in,array_flip($keys));
    $base=cms_astronomy_terrain_region_solar_incidence($region+['viewport'=>$v,'utc'=>$in['utc']]);
    return cms_astronomy_terrain_shadows_at($region,$in['distances_m'],$base);
}
function cms_astronomy_terrain_shadows_at(array $region,array $distances,array $base): array {
    $queries=[];
    foreach($base['cells'] as $i=>$c) {
        if($c['state']!=='ok'||$c['solar_azimuth_degrees']===null||
            (float)$c['unoccluded_projected_factor']<=0.0) continue;
        $queries[]=['id'=>$i,'observer'=>$c['center']+[
            'height_m'=>cms_astronomy_decimal((float)$c['center_height_m']+0.01)],
            'azimuth_degrees'=>$c['solar_azimuth_degrees'],'altitude_degrees'=>$c['solar_altitude_degrees']];
    }
    // Even an empty query list validates the complete region and distances.
    $r=cms_core_api_call('block.position.terrain_region_ray_checks',
        $region+['queries'=>$queries,'distances_m'=>$distances],null,1);
    $rows=array_column($r['queries'],null,'id');
    $counts=['sampled_clear_cells'=>0,'sampled_obstructed_cells'=>0,'back_facing_cells'=>0,'unknown_cells'=>0];
    foreach($base['cells'] as $i=>&$c) {
        $ray=$rows[$i]??null;
        $out=cms_astronomy_terrain_shadow_cell($c,$ray);
        $c=array_replace($c,$out);
        ++$counts[match($out['shadow_state']){
            'sampled-clear'=>'sampled_clear_cells','sampled-obstructed'=>'sampled_obstructed_cells',
            'back-facing'=>'back_facing_cells',default=>'unknown_cells'}];
    }
    unset($c);
    return array_replace($base,['algorithm'=>'topocentric-native-cell-sampled-solar-shadows-v1',
        'coverage'=>'native-cell-centres-sampled-geodesic-rays-only',
        'shadow_model'=>'bounded-sampled-radial-angle-comparison',
        'observer_offset_m'=>'0.01','maximum_distance_m'=>$r['maximum_distance_m'],
        'requested_radial_samples'=>$r['requested_samples']]+$counts);
}
function cms_astronomy_terrain_shadow_cell(array $c,?array $ray): array {
    $state='unknown';$factor=null;
    if($c['state']==='ok') {
        if((float)$c['unoccluded_projected_factor']<=0.0) {$state='back-facing';$factor='0';}
        elseif($ray!==null) {
            $state=$ray['state'];
            if($state==='sampled-clear') $factor=$c['unoccluded_projected_factor'];
            elseif($state==='sampled-obstructed') $factor='0';
        }
    }
    return ['shadow_state'=>$state,'sampled_direct_factor'=>$factor,
        'sampled_clearance_degrees'=>$ray['sampled_clearance_degrees']??null,
        'maximum_sampled_altitude_degrees'=>$ray['maximum_sampled_altitude_degrees']??null,
        'peak_distance_m'=>$ray['peak_distance_m']??null,
        'peak_window_indices'=>$ray['peak_window_indices']??[],
        'available_radial_samples'=>$ray['available_samples']??0];
}

// Midpoint time bins partition the requested half-open UTC period exactly.
// They are quadrature weights, NOT proven intervals of sunlight. Unknown
// sample states keep their own weight; never extrapolate them as darkness.
function cms_astronomy_terrain_solar_time_bins(int $start,int $end,int $step): array {
    cms_astronomy_utc($start);cms_astronomy_utc($end);
    if($end<=$start||$end-$start>86400||$step<60||$step>3600||
        (int)ceil(($end-$start)/$step)>96)
        throw new CmsAstronomyInput('terrain_solar_duration_time_budget');
    $bins=[];
    for($left=$start;$left<$end;$left=$right) {
        $right=min($end,$left+$step);
        $bins[]=['start_utc'=>$left,'end_utc_exclusive'=>$right,'sample_utc'=>$left+intdiv($right-$left,2)];
    }
    return $bins;
}
function cms_astronomy_terrain_solar_bin_budget(int $cells,int $bins,int $distances): void {
    // At most 256 native cell-epochs and 8192 potential radial samples.
    // The limit counts even back-facing and unavailable cells.
    if($cells<1||$cells>16||$bins<1||$bins>96||$distances<1||$distances>128||
        $cells*$bins>256||$cells*$bins*$distances>8192)
        throw new CmsAstronomyInput('terrain_solar_duration_sample_budget');
}
function cms_astronomy_terrain_solar_duration_cell(array $cell,array $bins): array {
    if(count($cell['samples'])!==count($bins)) throw new LogicException('Solar bin count mismatch.');
    $lit=0;$dark=0;$unknown=0;$known=0;$factorSeconds=0.0;
    foreach($cell['samples'] as $i=>$s) {
        $seconds=$bins[$i]['end_utc_exclusive']-$bins[$i]['start_utc'];
        $factor=$s['sampled_direct_factor'];
        if($factor===null) {$unknown+=$seconds;continue;}
        $f=(float)$factor;
        if(!is_finite($f)||$f<0.0||$f>1.0) throw new LogicException('Invalid solar factor.');
        ++$known;$factorSeconds+=$f*$seconds;
        if($f>0.0) $lit+=$seconds;else $dark+=$seconds;
    }
    $total=$lit+$dark+$unknown;
    if($total<1) throw new LogicException('Empty solar bin partition.');
    return $cell+['sampled_lit_bin_seconds'=>$lit,'sampled_dark_bin_seconds'=>$dark,
        'unknown_bin_seconds'=>$unknown,'known_bins'=>$known,
        'sampled_lit_fraction'=>$unknown===0?cms_astronomy_decimal($lit/$total):null,
        'known_bin_projected_seconds'=>$known>0?cms_astronomy_decimal($factorSeconds):null];
}
function cms_astronomy_terrain_region_solar_duration(array $in): array {
    $bins=cms_astronomy_terrain_solar_time_bins($in['start_utc'],$in['end_utc'],$in['step_seconds']);
    $keys=['region','anchor_longitude','window_rows','window_columns','tiles'];
    $region=array_intersect_key($in,array_flip($keys));
    $metrics=cms_core_api_call('block.position.terrain_region_surface_metrics',
        $region+['viewport'=>$in['viewport']],null,1);
    $count=$metrics['total_cells'];$distances=$in['distances_m'];
    cms_astronomy_terrain_solar_bin_budget($count,count($bins),count($distances));
    // Validate the actual ordered distances even if every native cell is
    // missing or back-facing. Position retains authority over this input.
    $validated=cms_core_api_call('block.position.terrain_region_ray_checks',
        $region+['queries'=>[],'distances_m'=>$distances],null,1);
    $cells=[];$provider=new CmsAstronomyCandidate();$requested=0;
    $identityFields=array_fill_keys(['row','column','window_index','center','state','center_height_m',
        'slope_degrees','aspect_degrees'],true);
    $sampleFields=array_fill_keys(['solar_altitude_degrees','solar_azimuth_degrees','shadow_state',
        'sampled_direct_factor','sampled_clearance_degrees','maximum_sampled_altitude_degrees',
        'peak_distance_m','peak_window_indices','available_radial_samples'],true);
    foreach($metrics['cells'] as $c) $cells[]=array_intersect_key($c,$identityFields)+['samples'=>[]];
    $prepared=cms_astronomy_terrain_incidence_prepare($metrics);
    foreach($bins as $bin) {
        $physical=$provider->equatorialSample($bin['sample_utc'],['sun']);
        $incidence=cms_astronomy_terrain_incidence_at($metrics,$physical,$prepared);
        $shadow=cms_astronomy_terrain_shadows_at($region,$distances,$incidence);
        $requested+=$shadow['requested_radial_samples'];
        foreach($shadow['cells'] as $i=>$c) $cells[$i]['samples'][]=array_intersect_key($c,$sampleFields);
    }
    $known=0;
    foreach($cells as &$c) {$c=cms_astronomy_terrain_solar_duration_cell($c,$bins);$known+=$c['known_bins'];}
    unset($c);
    $total=$count*count($bins);
    return ['algorithm'=>'topocentric-native-cell-midpoint-solar-shadow-bins-v1',
        'coverage'=>'sampled-time-bins-and-radial-rays-only','shadow_model'=>'bounded-sampled-radial-angle-comparison',
        'engine'=>$provider->angularIdentity(),'start_utc'=>$in['start_utc'],'end_utc_exclusive'=>$in['end_utc'],
        'step_seconds'=>$in['step_seconds'],'duration_seconds'=>$in['end_utc']-$in['start_utc'],
        'time_bins'=>$bins,'viewport'=>$metrics['viewport'],'references'=>$metrics['references'],
        'total_cells'=>$count,'available_cells'=>$metrics['available_cells'],
        'total_cell_bins'=>$total,'known_cell_bins'=>$known,
        'state'=>$known===0?'unavailable':($known===$total?'complete':'partial'),
        'observer_offset_m'=>'0.01','maximum_distance_m'=>$validated['maximum_distance_m'],
        'requested_radial_samples'=>$requested,'cells'=>$cells];
}
