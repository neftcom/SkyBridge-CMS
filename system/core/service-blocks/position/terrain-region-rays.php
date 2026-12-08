<?php
// SPDX-License-Identifier: MIT
// A bounded batch of sampled radial comparisons. Shared preparation, no
// mesh, no continuous intersection or far-field visibility certificate.
function cms_position_terrain_region_ray_checks(array $in): array {
    $queries=$in['queries'];$distances=$in['distances_m'];
    if(!$distances||count($queries)>32||count($distances)>128||
        count($queries)*count($distances)>2048)
        throw new InvalidArgumentException('position_terrain_region_ray_budget');
    $last=0.0;
    foreach($distances as $raw) {
        $d=cms_position_geodesy_number($raw,500000.0);
        if($d<1.0||$d<=$last) throw new InvalidArgumentException('position_terrain_distances');
        $last=$d;
    }
    $prepared=cms_position_terrain_region_prepare($in);
    $references=cms_position_terrain_region_references($prepared);
    $sample=static fn(array $point,float $distance):array=>cms_position_terrain_region_sample($prepared,$point,$distance);
    $rows=[];$seen=[];$profiles=[];
    foreach($queries as $q) {
        $id=$q['id'];
        if($id<0||isset($seen[$id])) throw new InvalidArgumentException('position_terrain_region_ray_id');
        $seen[$id]=true;
        $alt=cms_position_geodesy_number($q['altitude_degrees'],90.0);
        // A ray's terrain samples do not depend on the comparison altitude
        // or query ID. Reuse only exact inputs within this operation; the
        // prepared terrain and distance sequence are fixed for all queries.
        $key=serialize([$q['observer'],$q['azimuth_degrees']]);
        if(!isset($profiles[$key])) {
            $profile=cms_position_terrain_horizon_kernel([
                'observer'=>$q['observer'],'azimuths_degrees'=>[$q['azimuth_degrees']],
                'distances_m'=>$distances],$sample,['references'=>$references],true);
            $profiles[$key]=cms_position_terrain_region_ray_summary($profile);
        }
        $row=cms_position_terrain_region_ray_result($profiles[$key],$alt);
        $rows[]=['id'=>$id,'observer'=>$q['observer'],'azimuth_degrees'=>$q['azimuth_degrees'],
            'altitude_degrees'=>$q['altitude_degrees']]+$row;
    }
    return ['algorithm'=>'sampled-regional-radial-angle-comparison-v1',
        'coverage'=>'sampled-geodesic-rays-only','maximum_distance_m'=>cms_position_geodesy_text($last),
        'requested_samples'=>count($queries)*count($distances),
        'references'=>$references,'queries'=>$rows];
}
// Retain the compact evidence needed for classification, not sample arrays.
function cms_position_terrain_region_ray_summary(array $profile): array {
    $ray=$profile['rays'][0]??null;$peak=$ray['maximum_sampled_altitude_degrees']??null;
    $index=$ray['peak_index']??null;$point=$index===null?null:$ray['samples'][$index];
    return ['profile_state'=>$profile['state'],
        'observer_surface_state'=>$profile['observer_surface_state'],
        'available_samples'=>$profile['available_samples'],
        'maximum_sampled_altitude_degrees'=>$peak,
        'ray_state'=>$ray['state']??null,
        'peak_distance_m'=>$point['distance_m']??null,
        'peak_window_indices'=>$point['window_indices']??[]];
}
function cms_position_terrain_region_ray_result(array $summary,float $alt): array {
    $peak=$summary['maximum_sampled_altitude_degrees'];
    $state='unknown';$clearance=$peak===null?null:$alt-(float)$peak;
    if($summary['observer_surface_state']==='ok'&&$summary['profile_state']!=='observer-below-sampled-surface'&&$clearance!==null) {
        if($clearance< -1e-8) $state='sampled-obstructed';
        elseif($summary['ray_state']==='sampled-complete')
            $state=$clearance>1e-8?'sampled-clear':'sampled-contact';
    }
    return ['state'=>$state,'profile_state'=>$summary['profile_state'],
        'observer_surface_state'=>$summary['observer_surface_state'],
        'available_samples'=>$summary['available_samples'],
        'maximum_sampled_altitude_degrees'=>$peak,
        'sampled_clearance_degrees'=>$clearance===null?null:cms_position_geodesy_text($clearance),
        'peak_distance_m'=>$summary['peak_distance_m'],
        'peak_window_indices'=>$summary['peak_window_indices']];
}
