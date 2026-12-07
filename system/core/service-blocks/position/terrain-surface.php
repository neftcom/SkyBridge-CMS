<?php
// SPDX-License-Identifier: MIT
// Position owns the sampled terrestrial surface and geodesic sections.
// The common visualizer receives data, not a second elevation algorithm.
function cms_position_terrain_section(array $in): array {
    [$reference,$grid]=cms_position_terrain_prepare($in['terrain']);
    $n=$in['segments'];
    if(!is_int($n)||$n<1||$n>511) throw new InvalidArgumentException('position_terrain_section_budget');
    $leg=cms_position_terrain_leg($in['start'],$in['end']);
    $length=$leg['length'];$line=$leg['line'];
    [$samples,$available]=cms_position_terrain_leg_samples($grid,$leg,$n);
    return ['algorithm'=>'sampled-wgs84-geodesic-section-v1','reference'=>$reference,
        'state'=>$available===0?'unavailable':($available===$n+1?'complete':'partial'),
        'length_m'=>$line['distance_m'],'step_m'=>cms_position_geodesy_text($length/$n),'samples'=>$samples];
}

// Shared by straight and piecewise-geodesic profiles.
function cms_position_terrain_leg(array $start,array $end): array {
    [$latA,$lonA]=cms_position_geodesy_latlon($start);
    [$latB,$lonB]=cms_position_geodesy_latlon($end);
    $a=['latitude'=>cms_position_geodesy_text($latA),'longitude'=>cms_position_geodesy_text($lonA)];
    $b=['latitude'=>cms_position_geodesy_text($latB),'longitude'=>cms_position_geodesy_text($lonB)];
    $line=cms_position_geodesy_geodesic_inverse(['ellipsoid'=>'WGS84',
        'latitude_a'=>$a['latitude'],'longitude_a'=>$a['longitude'],
        'latitude_b'=>$b['latitude'],'longitude_b'=>$b['longitude']]);
    if($line['state']!=='ok'||$line['distance_m']===null||$line['azimuth_a']===null)
        throw new InvalidArgumentException('position_terrain_section_geodesic');
    $length=(float)$line['distance_m'];
    if($length<=0.0||$length>500000.0) throw new InvalidArgumentException('position_terrain_section_range');
    return compact('a','b','line','length');
}
function cms_position_terrain_leg_samples(array $grid,array $leg,int $n): array {
    $length=$leg['length'];
    $samples=[];$available=0;
    for($i=0;$i<=$n;++$i) {
        $distance=$i===$n?$length:$length*$i/$n;
        $point=cms_position_terrain_leg_point($leg,$distance);
        $row=cms_position_terrain_sample($grid,$point,$distance);
        if($row['state']==='ok') ++$available;
        $samples[]=$row;
    }
    return [$samples,$available];
}

// Shared geodesic station and terrain sample kernels.
function cms_position_terrain_leg_point(array $leg,float $distance): array {
    $a=$leg['a'];$b=$leg['b'];$line=$leg['line'];
    if($distance===0.0) return $a+['azimuth_b'=>$line['azimuth_a']];
    if($distance===$leg['length']) return $b+['azimuth_b'=>$line['azimuth_b']];
    if($distance<0.0||$distance>$leg['length']) throw new InvalidArgumentException('position_terrain_station');
    return cms_position_geodesy_geodesic_direct(['ellipsoid'=>'WGS84',
        'latitude'=>$a['latitude'],'longitude'=>$a['longitude'],
        'azimuth'=>$line['azimuth_a'],'distance_m'=>cms_position_geodesy_text($distance)]);
}
function cms_position_terrain_sample(array $grid,array $point,float $distance): array {
    [$lat,$lon]=cms_position_geodesy_latlon($point);
    [$state,$height]=cms_position_geodesy_regular_grid_sample($grid,$lat,$lon);
    return ['distance_m'=>cms_position_geodesy_text($distance),
        'latitude'=>$point['latitude'],'longitude'=>$point['longitude'],'state'=>$state,
        'height_m'=>$height===null?null:cms_position_geodesy_text($height)];
}

// A display mesh of sampled nodes, not a continuous terrain certificate.
// Keep the original height datum; do not bridge a missing corner or seam.
function cms_position_terrain_mesh(array $in): array {
    [$reference,$grid]=cms_position_terrain_prepare($in['terrain']);
    $nx=$grid['nx'];$ny=$grid['ny'];
    if($grid['periodic']||$nx*$ny>4096||($nx-1)*$grid['dx']>=180.0||
        abs($grid['south'])===90.0||abs($grid['south']+($ny-1)*$grid['dy'])>=90.0)
        throw new InvalidArgumentException('position_terrain_mesh_window');
    $vertices=[];
    for($y=0;$y<$ny;++$y) for($x=0;$x<$nx;++$x) {
        $h=$grid['values'][$y][$x];
        $vertices[]=['latitude'=>cms_position_geodesy_text($grid['south']+$y*$grid['dy']),
            // Longitudes are unwrapped in a regional chart, so a face does
            // not span the world at the antimeridian. Project/split upstream.
            'longitude'=>cms_position_geodesy_text($grid['west']+$x*$grid['dx']),
            'height_m'=>$h===null?null:cms_position_geodesy_text($h)];
    }
    $faces=[];$missing=0;
    for($y=0;$y<$ny-1;++$y) for($x=0;$x<$nx-1;++$x) {
        $a=$y*$nx+$x;$b=$a+1;$c=$a+$nx;$d=$c+1;
        if($vertices[$a]['height_m']===null||$vertices[$b]['height_m']===null||
            $vertices[$c]['height_m']===null||$vertices[$d]['height_m']===null) {++$missing;continue;}
        $faces[]=['a'=>$a,'b'=>$b,'c'=>$d];$faces[]=['a'=>$a,'b'=>$d,'c'=>$c];
    }
    $total=($nx-1)*($ny-1);
    return ['algorithm'=>'regional-unwrapped-point-grid-mesh-v1','reference'=>$reference,
        'state'=>!$faces?'unavailable':($missing===0?'complete':'partial'),
        'vertices'=>$vertices,'faces'=>$faces,'missing_cells'=>$missing,'total_cells'=>$total];
}
