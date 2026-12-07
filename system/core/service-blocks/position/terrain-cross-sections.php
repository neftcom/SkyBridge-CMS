<?php
// SPDX-License-Identifier: MIT
// Perpendicular geodesics at stations along a piecewise-geodesic route.
// Negative offsets left, positive right. At an exact interior waypoint
// choose the outgoing leg, not a guessed bisector.
function cms_position_terrain_cross_sections(array $in): array {
    [$reference,$grid]=cms_position_terrain_prepare($in['terrain']);
    return ['algorithm'=>'sampled-wgs84-perpendicular-geodesics-v1','reference'=>$reference]+
        cms_position_terrain_cross_sample($in,static fn($p,$d)=>cms_position_terrain_sample($grid,$p,$d));
}
function cms_position_terrain_cross_sample(array $in,callable $sample): array {
    $route=cms_position_terrain_route_legs($in['waypoints']);$length=$route['length'];$legs=$route['legs'];
    $step=cms_position_geodesy_number($in['station_step_m'],500000.0);
    $half=cms_position_geodesy_number($in['half_width_m'],50000.0);$side=$in['samples_per_side'];
    if($step<1.0||$half<1.0||!is_int($side)||$side<1||$side>128)
        throw new InvalidArgumentException('position_terrain_cross_options');
    $stations=[0.0];
    for($i=1;$i*$step<$length;++$i) {
        if(count($stations)>=31) throw new InvalidArgumentException('position_terrain_cross_budget');
        $stations[]=$i*$step;
    }
    $stations[]=$length;
    if(count($stations)*(2*$side+1)>2048) throw new InvalidArgumentException('position_terrain_cross_budget');
    $sections=[];$available=0;$total=0;$legIndex=0;
    foreach($stations as $station) {
        while($legIndex<count($legs)-1&&$station>=$legs[$legIndex]['end']) ++$legIndex;
        $entry=$legs[$legIndex];$leg=$entry['leg'];
        $local=$station===$entry['end']?$leg['length']:($station-$entry['start']);
        $point=cms_position_terrain_leg_point($leg,$local);
        if($point['azimuth_b']===null||abs((float)$point['latitude'])===90.0)
            throw new InvalidArgumentException('position_terrain_cross_tangent');
        $center=['latitude'=>$point['latitude'],'longitude'=>$point['longitude']];
        $az=(float)$point['azimuth_b'];$samples=[];$ok=0;
        for($i=-$side;$i<=$side;++$i) {
            $offset=$half*$i/$side;
            $p=$i===0?$center:cms_position_geodesy_geodesic_direct(['ellipsoid'=>'WGS84',
                'latitude'=>$center['latitude'],'longitude'=>$center['longitude'],
                'azimuth'=>cms_position_geodesy_text(cms_position_geodesy_angle($az+($i<0?-90.0:90.0),false)),
                'distance_m'=>cms_position_geodesy_text(abs($offset))]);
            $row=$sample($p,$offset);
            if($row['state']==='ok') ++$ok;
            $samples[]=$row;
        }
        $available+=$ok;$total+=count($samples);
        $sections[]=['station_m'=>cms_position_geodesy_text($station),'leg_index'=>$legIndex,'center'=>$center,
            'azimuth_degrees'=>$point['azimuth_b'],'state'=>$ok===0?'unavailable':($ok===count($samples)?'complete':'partial'),
            'samples'=>$samples];
    }
    return ['state'=>$available===0?'unavailable':($available===$total?'complete':'partial'),
        'length_m'=>cms_position_geodesy_text($length),'tangent_policy'=>'outgoing-at-exact-waypoint',
        'sections'=>$sections];
}
