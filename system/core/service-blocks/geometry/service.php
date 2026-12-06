<?php
// SPDX-License-Identifier: MIT
// Core service block geometry v1. Pure functions; no astronomy assumptions,
// database, network, location lookup, HTML or access to module records.
function cms_geometry_angle(float $degrees): float {
    if(!is_finite($degrees)) throw new InvalidArgumentException('Non-finite angle.');
    $v=fmod($degrees,360.0);if($v<0) $v+=360.0;
    return $v===0.0?0.0:$v;
}
function cms_geometry_signed_angle(float $degrees): float {
    $v=cms_geometry_angle($degrees+180.0)-180.0;
    return $v===0.0?0.0:$v;
}
// Cartesian angle convention: 0 right, 90 up; screen y increases downward.
function cms_geometry_circle_point(float $degrees,float $radius,float $cx,float $cy,int $places=3): array {
    if(!is_finite($degrees)||!is_finite($radius)||!is_finite($cx)||!is_finite($cy)||$radius<0||$places<0||$places>12)
        throw new InvalidArgumentException('Invalid circle geometry.');
    $a=deg2rad($degrees);
    return [round($cx+$radius*cos($a),$places),round($cy-$radius*sin($a),$places)];
}
// Great-circle angular separation on a unit sphere, in degrees. Longitude
// and latitude must be expressed in one consistent coordinate frame.
// No ellipsoid, distance in metres, atmospheric or astronomical model.
function cms_geometry_spherical_separation(float $lon1,float $lat1,float $lon2,float $lat2): float {
    foreach([$lon1,$lat1,$lon2,$lat2] as $v) if(!is_finite($v)) throw new InvalidArgumentException('Non-finite coordinate.');
    if(abs($lat1)>90||abs($lat2)>90) throw new InvalidArgumentException('Invalid latitude.');
    $d=deg2rad(cms_geometry_signed_angle(cms_geometry_angle($lon2)-cms_geometry_angle($lon1)));
    $a=deg2rad($lat1);$b=deg2rad($lat2);
    $x=cos($b)*sin($d);
    $y=cos($a)*sin($b)-sin($a)*cos($b)*cos($d);
    $dot=sin($a)*sin($b)+cos($a)*cos($b)*cos($d);
    return rad2deg(atan2(hypot($x,$y),$dot));
}
