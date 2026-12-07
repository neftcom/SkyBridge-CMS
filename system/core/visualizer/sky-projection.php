<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/chart.php';
require_once dirname(__DIR__).'/api.php';
// Presentation scale only. Geometry owns trigonometry; source operations
// own apparent local directions, azimuth and terrain heights.
function cms_visualizer_sky_number($v,float $lo,float $hi): float {
    $n=(float)cms_visualizer_dataset_number($v);
    if($n<$lo||$n>$hi) throw new InvalidArgumentException('visualizer_sky_range');
    return $n;
}
function cms_visualizer_sky_project(array $samples,float $minimum,int $size,?CmsCoreApiContext $context=null): array {
    $radius=$size/2-30;$polar=[];$indices=[];$out=[];
    foreach(cms_visualizer_list($samples,1024) as $i=>$row) {
        cms_visualizer_keys($row,['altitude_degrees','azimuth_degrees']);
        $out[$i]=['x'=>'0','y'=>null];
        $alt=$row['altitude_degrees'];$az=$row['azimuth_degrees'];
        if($az!==null) $az=cms_visualizer_sky_number($az,0,360);
        if($alt===null) continue;
        $alt=cms_visualizer_sky_number($alt,-90,90);
        if($alt<$minimum) continue;
        if($az===null) {
            if(abs($alt-90.0)>1e-8) throw new InvalidArgumentException('visualizer_sky_azimuth');
            $alt=90.0;$az=0.0;
        }
        $polar[]=['angle_degrees'=>sprintf('%.17H',90.0-$az),
            'radius'=>sprintf('%.17H',$radius*(90.0-$alt)/(90.0-$minimum))];$indices[]=$i;
    }
    if($polar) {
        $center=sprintf('%.17H',$size/2);
        $r=cms_core_api_call('block.geometry.polar_points',['center_x'=>$center,'center_y'=>$center,
            'points'=>$polar],$context,1);
        foreach($r['points'] as $j=>$p) $out[$indices[$j]]=['x'=>cms_visualizer_chart_coordinate((float)$p['x']),
            'y'=>cms_visualizer_chart_coordinate((float)$p['y'])];
    }
    return $out;
}
// Keep only complete radial samples from the exact observer. No closure
// across unknown or excessively separated rays, including the 0/360 seam.
function cms_visualizer_sky_horizon(array $profile,array $observer,float $gap): array {
    if($profile['observer']!==$observer||$profile['azimuth_reference']!=='geodetic-north-clockwise')
        throw new InvalidArgumentException('visualizer_sky_observer');
    if($profile['observer_surface_state']!=='ok'||$profile['state']==='observer-below-sampled-surface')
        return [];
    $rays=cms_visualizer_list($profile['rays'],180);$out=[];$last=null;$first=null;
    foreach($rays as $ray) {
        $az=cms_visualizer_sky_number($ray['azimuth_degrees'],0,360);
        if($az>=360.0||($last!==null&&$az<=$last)) throw new InvalidArgumentException('visualizer_sky_horizon_order');
        if($last!==null&&$az-$last>$gap) $out[]=['azimuth_degrees'=>null,'altitude_degrees'=>null];
        $row=['azimuth_degrees'=>$ray['azimuth_degrees'],
            'altitude_degrees'=>$ray['state']==='sampled-complete'?$ray['maximum_sampled_altitude_degrees']:null];
        if($first===null) $first=$row;
        $out[]=$row;$last=$az;
    }
    if(count($rays)>1&&360.0+(float)$first['azimuth_degrees']-$last<=$gap) $out[]=$first;
    return $out;
}
