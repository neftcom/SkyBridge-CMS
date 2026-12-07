<?php
// SPDX-License-Identifier: MIT
// A local longitude chart for straight longitude/latitude polygon edges.
// Reject pole vertices, global winding and half-world/ambiguous spans.
// The geometric topology solver owns all planar predicates and clipping.
function cms_position_geodesy_polygon_patch(array $rings): array {
    if(!$rings||count($rings)>16) throw new InvalidArgumentException('position_polygon_size');
    $out=[];$count=0;$center=null;
    foreach($rings as $ring) {
        if(count($ring)<3||count($ring)>257) throw new InvalidArgumentException('position_polygon_size');
        $raw=[];
        foreach($ring as $p) {
            [$lat,$lon]=cms_position_geodesy_latlon($p);
            if(abs($lat)===90.0) throw new InvalidArgumentException('position_polygon_pole');
            $raw[]=[$lon,$lat];
        }
        if($raw[0]===$raw[count($raw)-1]) array_pop($raw);
        $count+=count($raw);if(count($raw)<3||$count>256) throw new InvalidArgumentException('position_polygon_size');
        $unwrapped=[$raw[0]];$x=$raw[0][0];
        for($i=1;$i<=count($raw);++$i) {
            $j=$i%count($raw);$delta=cms_position_geodesy_angle($raw[$j][0]-$raw[$i-1][0]);
            if(abs($delta)>=180.0-1e-12) throw new InvalidArgumentException('position_polygon_longitude_edge');
            $x+=$delta;
            if($j!==0) $unwrapped[]=[$x,$raw[$j][1]];
        }
        if(abs($x-$raw[0][0])>1e-9) throw new InvalidArgumentException('position_polygon_global_winding');
        $xs=array_column($unwrapped,0);$min=min($xs);$max=max($xs);$mid=($min+$max)/2;
        if($max-$min>=180.0-1e-9) throw new InvalidArgumentException('position_polygon_span');
        if($center===null) {$center=$mid;$west=$min;$east=$max;}
        $shift=360.0*round(($center-$mid)/360.0);
        $out[]=array_map(static fn($v)=>cms_position_geodesy_vector_text([$v[0]+$shift,$v[1]]),$unwrapped);
    }
    return [$out,$center,$west,$east];
}
function cms_position_geodesy_polygon_topology(array $in): array {
    [$rings,$center,$west,$east]=cms_position_geodesy_polygon_patch($in['rings']);
    if(count($in['points'])>512) throw new InvalidArgumentException('position_polygon_query_size');
    $points=[];
    foreach($in['points'] as $p) {
        [$lat,$lon]=cms_position_geodesy_latlon($p);
        $x=$lon+360.0*round(($center-$lon)/360.0);
        $points[]=cms_position_geodesy_vector_text([$x,$lat]);
    }
    return cms_core_api_call('block.geometry.polygon_topology',['rings'=>$rings,'points'=>$points],null,1);
}
function cms_position_geodesy_split_polygon(array $in): array {
    [$rings,$center,$west,$east]=cms_position_geodesy_polygon_patch($in['rings']);
    $first=(int)floor(($west+180.0)/360.0);$last=(int)floor(($east+180.0)/360.0);$out=[];
    // Validate even a single-strip polygon. Clip uses a directed graph
    // and reconstructs separate shell/hole components, not a flat ring.
    for($k=$first;$k<=$last;++$k) {
        $shift=360.0*$k;
        $r=cms_core_api_call('block.geometry.polygon_clip_slab',['rings'=>$rings,
            'min_x'=>cms_position_geodesy_text(-180.0+$shift),'max_x'=>cms_position_geodesy_text(180.0+$shift)],null,1);
        foreach($r['polygons'] as $poly) {
            $out[]=array_map(static fn($ring)=>array_map(static fn($v)=>[
                'longitude'=>cms_position_geodesy_text((float)$v[0]-$shift),'latitude'=>$v[1]],$ring),$poly);
        }
    }
    if(!$out) throw new DomainException('position_polygon_empty');
    return ['polygons'=>$out];
}

// Geographic coordinate and edge semantics remain in Position. Generic
// spherical topology, gnomonic chart and minor-arc distance are in Geometry.
function cms_position_geodesy_sphere_point(array $p): array {
    [$lat,$lon]=cms_position_geodesy_latlon($p);
    return ['latitude'=>cms_position_geodesy_text($lat),
        'longitude'=>cms_position_geodesy_text(abs($lat)===90.0?0.0:$lon)];
}
function cms_position_geodesy_sphere_topology(array $rings,array $points,array $center,string $band): array {
    if(!$rings||count($rings)>16||count($points)>512) throw new InvalidArgumentException('position_sphere_polygon_size');
    $requests=[];$sizes=[];$total=0;
    foreach($rings as $ring) {
        if(count($ring)<3||count($ring)>257) throw new InvalidArgumentException('position_sphere_polygon_size');
        $ring=array_map('cms_position_geodesy_sphere_point',$ring);
        if($ring[0]===$ring[count($ring)-1]) array_pop($ring);
        $sizes[]=count($ring);$total+=count($ring);
        if(count($ring)<3||$total>256) throw new InvalidArgumentException('position_sphere_polygon_size');
        array_push($requests,...$ring);
    }
    foreach($points as $p) $requests[]=cms_position_geodesy_sphere_point($p);
    $requests[]=cms_position_geodesy_sphere_point($center);
    // One existing batch dispatch; no per-point provider load or new executor.
    $vectors=array_column(cms_core_api_read_many('block.geometry.spherical_to_cartesian',
        array_map(static fn($p)=>$p+['radius'=>'1'],$requests)),'vector');
    $offset=0;$out=[];
    foreach($sizes as $n) {$out[]=array_slice($vectors,$offset,$n);$offset+=$n;}
    return cms_core_api_call('block.geometry.spherical_polygon_topology',[
        'center'=>$vectors[count($vectors)-1],'rings'=>$out,'points'=>array_slice($vectors,$offset,count($points)),
        'boundary_degrees'=>$band],null,1);
}
function cms_position_geodesy_great_circle_polygon(array $in): array {
    return cms_position_geodesy_sphere_topology($in['rings'],$in['points'],$in['center'],$in['boundary_degrees']);
}
function cms_position_geodesy_geodesic_polygon_preview(array $in): array {
    $ellipsoid=$in['ellipsoid'];$m=cms_position_geodesy_ellipsoid($ellipsoid);
    $step=cms_position_geodesy_number($in['max_segment_m'],500000.0);
    if($step<100.0||!$in['rings']||count($in['rings'])>16||count($in['points'])>512)
        throw new InvalidArgumentException('position_geodesic_preview_limits');
    $rings=[];$total=0;$maxStep=0.0;
    foreach($in['rings'] as $ring) {
        if(count($ring)<3||count($ring)>257) throw new InvalidArgumentException('position_sphere_polygon_size');
        $ring=array_map('cms_position_geodesy_sphere_point',$ring);
        if($ring[0]===$ring[count($ring)-1]) array_pop($ring);
        $n=count($ring);if($n<3) throw new InvalidArgumentException('position_sphere_polygon_size');
        $sample=[];
        for($i=0;$i<$n;++$i) {
            $a=$ring[$i];$b=$ring[($i+1)%$n];
            $lat=(float)$a['latitude'];$lon=(float)$a['longitude'];
            [$dist,$az,]=cms_position_geodesy_edge($ellipsoid,$lat,$lon,(float)$b['latitude'],(float)$b['longitude']);
            $pieces=max(1,(int)ceil($dist/$step));$total+=$pieces;
            if($total>256) throw new InvalidArgumentException('position_geodesic_preview_budget');
            $segment=$dist/$pieces;$maxStep=max($maxStep,$segment);
            $sample[]=$a;
            for($j=1;$j<$pieces;++$j) {
                [$phi,$lambda,]=cms_position_geodesy_geodesic_trace($m,$lat,$az,$segment*$j);
                $sample[]=['latitude'=>cms_position_geodesy_text(rad2deg($phi)),
                    'longitude'=>cms_position_geodesy_text(cms_position_geodesy_angle($lon+rad2deg($lambda)))];
            }
        }
        $rings[]=$sample;
    }
    $result=cms_position_geodesy_sphere_topology($rings,$in['points'],$in['center'],$in['boundary_degrees']);
    // These are classifications of a sampled contour, NOT a proof of
    // ellipsoidal edge intersections or exact topology between samples.
    $result['classifications']=array_map(static fn($s)=>$s==='boundary'?'uncertain':$s,$result['classifications']);
    return $result+['approximation'=>'sampled-ellipsoid-geodesic-v1','sampled_rings'=>$rings,
        'sample_count'=>$total,'max_step_m'=>cms_position_geodesy_text($maxStep)];
}
