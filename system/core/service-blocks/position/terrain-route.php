<?php
// SPDX-License-Identifier: MIT
// Chainage along the specified piecewise geodesic; one shared sampler.
function cms_position_terrain_route_section(array $in): array {
    [$reference,$grid]=cms_position_terrain_prepare($in['terrain']);
    return ['algorithm'=>'sampled-piecewise-wgs84-geodesic-section-v1','reference'=>$reference]+
        cms_position_terrain_route_sample($in,static fn($p,$d)=>cms_position_terrain_sample($grid,$p,$d));
}
function cms_position_terrain_route_sample(array $in,callable $sample): array {
    $route=cms_position_terrain_route_legs($in['waypoints']);
    $step=cms_position_geodesy_number($in['max_step_m'],500000.0);
    if($step<1.0) throw new InvalidArgumentException('position_terrain_route_spacing');
    $legs=[];$total=$route['length'];$segments=0;$maxStep=0.0;
    foreach($route['legs'] as $entry) {
        $leg=$entry['leg'];$n=max(1,(int)ceil($leg['length']/$step));
        $segments+=$n;
        if($segments>511)
            throw new InvalidArgumentException('position_terrain_route_budget');
        $maxStep=max($maxStep,$leg['length']/$n);
        $legs[]=[$leg,$n];
    }
    $samples=[];$indices=[0];$offset=0.0;$available=0;
    foreach($legs as $i=>[$leg,$n]) {
        for($j=$i===0?0:1;$j<=$n;++$j) {
            $distance=$j===$n?$leg['length']:$leg['length']*$j/$n;
            $row=$sample(cms_position_terrain_leg_point($leg,$distance),$distance);
            $row['distance_m']=cms_position_geodesy_text($offset+($j===$n?$leg['length']:(float)$row['distance_m']));
            if($row['state']==='ok') ++$available;
            $samples[]=$row;
        }
        $offset+=$leg['length'];$indices[]=count($samples)-1;
    }
    return ['state'=>$available===0?'unavailable':($available===count($samples)?'complete':'partial'),
        'length_m'=>cms_position_geodesy_text($total),'maximum_step_m'=>cms_position_geodesy_text($maxStep),
        'waypoint_indices'=>$indices,'samples'=>$samples];
}

// One cumulative leg inventory for longitudinal and transverse sections.
function cms_position_terrain_route_legs(array $waypoints): array {
    $count=count($waypoints);
    if($count<2||$count>32) throw new InvalidArgumentException('position_terrain_route_waypoints');
    $legs=[];$length=0.0;
    for($i=1;$i<$count;++$i) {
        $leg=cms_position_terrain_leg($waypoints[$i-1],$waypoints[$i]);
        $start=$length;$length+=$leg['length'];
        if($length>500000.0||$length<=$start) throw new InvalidArgumentException('position_terrain_route_budget');
        $legs[]=['start'=>$start,'end'=>$length,'leg'=>$leg];
    }
    return compact('legs','length');
}
