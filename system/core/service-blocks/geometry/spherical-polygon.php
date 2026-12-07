<?php
// SPDX-License-Identifier: MIT

// Spherical topology on minor great-circle arcs in a caller-selected
// open hemisphere. Gnomonic projection maps these arcs to straight lines;
// the existing planar polygon validator remains the only topology solver.
function cms_geometry_sphere_arc_distance(array $p,array $a,array $b,array $normal): float {
    $angle=static fn(array $u,array $v):float=>atan2(cms_geometry_norm(cms_geometry_cross($u,$v)),cms_geometry_dot($u,$v));
    $d=cms_geometry_dot($p,$normal);
    $foot=cms_geometry_subtract($p,cms_geometry_scale($normal,$d));
    $len=cms_geometry_norm($foot);
    if($len>1e-14) {
        $q=cms_geometry_scale($foot,1/$len);
        if(cms_geometry_dot(cms_geometry_cross($a,$q),$normal)>=-1e-14&&
            cms_geometry_dot(cms_geometry_cross($q,$b),$normal)>=-1e-14)
            return atan2(abs($d),$len);
    }
    return min($angle($p,$a),$angle($p,$b));
}
function cms_geometry_spherical_polygon_topology(array $in): array {
    $center=cms_geometry_unit(cms_geometry_vector($in['center'],3));
    $axis=[1.0,0.0,0.0];$least=abs($center[0]);
    foreach([1,2] as $i) if(abs($center[$i])<$least) {
        $axis=[0.0,0.0,0.0];$axis[$i]=1.0;$least=abs($center[$i]);
    }
    $east=cms_geometry_unit(cms_geometry_cross($axis,$center));
    $north=cms_geometry_cross($center,$east);
    $project=static function(array $v,float $dot)use($east,$north):array {
        return [cms_geometry_dot($v,$east)/$dot,cms_geometry_dot($v,$north)/$dot];
    };
    $raw=$in['rings'];
    if(!$raw||count($raw)>16||count($in['points'])>512) throw new InvalidArgumentException('geometry_sphere_polygon_size');
    $band=cms_geometry_number_exact($in['boundary_degrees']);
    if($band<0||$band>1.0) throw new InvalidArgumentException('geometry_sphere_boundary_band');
    $band=deg2rad(max(1e-10,$band));
    $rings=[];$edges=[];$total=0;$minDot=1.0;
    foreach($raw as $ring) {
        if(count($ring)<3||count($ring)>257) throw new InvalidArgumentException('geometry_sphere_polygon_size');
        $ring=array_map(static fn($v)=>cms_geometry_unit(cms_geometry_vector($v,3)),$ring);
        if($ring[0]===$ring[count($ring)-1]) array_pop($ring);
        $n=count($ring);$total+=$n;
        if($n<3||$total>256) throw new InvalidArgumentException('geometry_sphere_polygon_size');
        $chart=[];
        foreach($ring as $p) {
            $dot=cms_geometry_dot($center,$p);
            if($dot<0.001) throw new InvalidArgumentException('geometry_sphere_hemisphere');
            $minDot=min($minDot,$dot);$chart[]=$project($p,$dot);
        }
        for($i=0;$i<$n;++$i) {
            $a=$ring[$i];$b=$ring[($i+1)%$n];$v=cms_geometry_cross($a,$b);
            if(cms_geometry_norm($v)<=1e-12) throw new InvalidArgumentException('geometry_sphere_degenerate_edge');
            $edges[]=[$a,$b,cms_geometry_unit($v)];
        }
        $rings[]=$chart;
    }
    $eps=cms_geometry_polygon_eps($rings);
    $orient=cms_geometry_polygon_validate($rings,$eps);
    $class=[];$dist=[];
    foreach($in['points'] as $point) {
        $p=cms_geometry_unit(cms_geometry_vector($point,3));$d=M_PI;
        foreach($edges as [$a,$b,$normal]) $d=min($d,cms_geometry_sphere_arc_distance($p,$a,$b,$normal));
        $dist[]=cms_geometry_exact_text(rad2deg($d));
        if($d<=$band) {$class[]='boundary';continue;}
        $dot=cms_geometry_dot($center,$p);
        // Every interior point projects inside the vertex bounding disk.
        // A query outside the selected cap cannot be an interior point.
        $class[]=$dot<$minDot/2?'outside':cms_geometry_polygon_state($rings,$project($p,$dot),$eps);
    }
    return ['orientations'=>$orient,'classifications'=>$class,'boundary_distance_degrees'=>$dist];
}
