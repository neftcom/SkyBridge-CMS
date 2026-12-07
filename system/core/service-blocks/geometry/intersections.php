<?php
// SPDX-License-Identifier: MIT
// Intersections of infinite lines/planes/spheres. Directions and normals
// are normalized before conditioning checks. Small nonzero determinants
// or near-tangent residuals are explicitly indeterminate, not exact hits.
const CMS_GEOMETRY_DIRECTION_EPS=1e-12;
function cms_geometry_line_line_2d(array $p,array $u,array $q,array $v): array {
    $u=cms_geometry_unit($u);$v=cms_geometry_unit($v);
    $d=cms_geometry_subtract($q,$p);$den=cms_geometry_det2($u,$v);
    if(abs($den)<=CMS_GEOMETRY_DIRECTION_EPS) {
        $state=$den!==0.0?'near-parallel':(cms_geometry_det2($d,$u)===0.0?'coincident':'parallel');
        return ['state'=>$state,'point'=>[],'distance_a'=>null,'distance_b'=>null];
    }
    $t=cms_geometry_det2($d,$v)/$den;$s=cms_geometry_det2($d,$u)/$den;
    return ['state'=>'point','point'=>cms_geometry_vector_text(cms_geometry_add($p,cms_geometry_scale($u,$t))),
        'distance_a'=>cms_geometry_exact_text($t),'distance_b'=>cms_geometry_exact_text($s)];
}
function cms_geometry_line_plane(array $p,array $u,array $q,array $n): array {
    $u=cms_geometry_unit($u);$n=cms_geometry_unit($n);
    $num=cms_geometry_dot(cms_geometry_subtract($q,$p),$n);$den=cms_geometry_dot($u,$n);
    if(abs($den)<=CMS_GEOMETRY_DIRECTION_EPS) {
        $state=$den!==0.0?'near-parallel':($num===0.0?'contained':'parallel');
        return ['state'=>$state,'point'=>[],'distance'=>null];
    }
    $t=$num/$den;
    return ['state'=>'point','point'=>cms_geometry_vector_text(cms_geometry_add($p,cms_geometry_scale($u,$t))),
        'distance'=>cms_geometry_exact_text($t)];
}
function cms_geometry_plane_plane(array $p,array $n,array $q,array $m): array {
    $n=cms_geometry_unit($n);$m=cms_geometry_unit($m);
    $axis=cms_geometry_cross($n,$m);$s=cms_geometry_norm($axis);
    $delta=cms_geometry_subtract($q,$p);$height=cms_geometry_dot($delta,$m);
    if($s<=CMS_GEOMETRY_DIRECTION_EPS) {
        $state=$s!==0.0?'near-parallel':($height===0.0?'coincident':'parallel');
        return ['state'=>$state,'point'=>[],'direction'=>[]];
    }
    // Point relative to first plane origin, in its plane perpendicular
    // to the intersection line: cross(axis,n) dot m = |axis|^2.
    $shift=cms_geometry_scale(cms_geometry_cross($axis,$n),$height/($s*$s));
    return ['state'=>'line','point'=>cms_geometry_vector_text(cms_geometry_add($p,$shift)),
        'direction'=>cms_geometry_vector_text(cms_geometry_unit($axis))];
}
function cms_geometry_radial_state(float $d,float $r): string {
    if($d===$r) return 'tangent';
    if(abs($d-$r)<=CMS_GEOMETRY_DIRECTION_EPS*max($d,$r)) return 'near-tangent';
    return $d>$r?'disjoint':'intersect';
}
function cms_geometry_line_sphere(array $p,array $u,array $center,float $radius): array {
    if($radius<=0.0) throw new InvalidArgumentException('geometry_radius');
    $u=cms_geometry_unit($u);$delta=cms_geometry_subtract($center,$p);
    $t=cms_geometry_dot($delta,$u);
    $distance=cms_geometry_norm(cms_geometry_subtract($delta,cms_geometry_scale($u,$t)));
    $state=cms_geometry_radial_state($distance,$radius);$roots=[];
    if($state==='tangent') $roots=[$t];
    elseif($state==='intersect') {
        $h=sqrt(($radius-$distance)*($radius+$distance));$roots=[$t-$h,$t+$h];$state='two-points';
        if($roots[0]===$roots[1]) {$roots=[];$state='indeterminate-resolution';}
    }
    $points=[];foreach($roots as $root) $points[]=cms_geometry_vector_text(cms_geometry_add($p,cms_geometry_scale($u,$root)));
    return ['state'=>$state,'points'=>$points,'distances'=>cms_geometry_vector_text($roots)];
}
function cms_geometry_plane_sphere(array $p,array $n,array $center,float $radius): array {
    if($radius<=0.0) throw new InvalidArgumentException('geometry_radius');
    $n=cms_geometry_unit($n);$d=cms_geometry_dot(cms_geometry_subtract($center,$p),$n);
    $state=cms_geometry_radial_state(abs($d),$radius);
    $out=['state'=>$state,'center'=>[],'normal'=>[],'radius'=>null];
    if($state==='tangent'||$state==='intersect') {
        $out['state']=$state==='intersect'?'circle':'tangent';
        $out['center']=cms_geometry_vector_text(cms_geometry_subtract($center,cms_geometry_scale($n,$d)));
        $out['normal']=cms_geometry_vector_text($n);
        $out['radius']=cms_geometry_exact_text($state==='tangent'?0.0:sqrt(($radius-abs($d))*($radius+abs($d))));
    }
    return $out;
}
