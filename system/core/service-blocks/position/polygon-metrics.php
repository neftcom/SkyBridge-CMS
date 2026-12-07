<?php
// SPDX-License-Identifier: MIT
// Minimal circular longitude interval for sample points, not curved-edge
// extrema. At poles longitude is undefined; tied largest gaps are ambiguous.
function cms_position_geodesy_bounds(array $in): array {
    $points=$in['points'];if(!$points||count($points)>2048) throw new InvalidArgumentException('position_bounds_size');
    $south=90.0;$north=-90.0;$lons=[];
    foreach($points as $p) {
        [$lat,$lon]=cms_position_geodesy_latlon($p);
        $south=min($south,$lat);$north=max($north,$lat);
        if(abs($lat)!==90.0) $lons[]=$lon;
    }
    $out=['south'=>cms_position_geodesy_text($south),'north'=>cms_position_geodesy_text($north),'longitude_state'=>'undefined',
        'west'=>null,'east'=>null,'span_degrees'=>null,'crosses_antimeridian'=>null];
    if(!$lons) return $out;
    sort($lons,SORT_NUMERIC);$n=count($lons);$max=-1.0;$idx=[];
    for($i=0;$i<$n;++$i) {
        $gap=($i+1===$n?$lons[0]+360.0:$lons[$i+1])-$lons[$i];
        if($gap>$max+1e-12) {$max=$gap;$idx=[$i];}
        elseif(abs($gap-$max)<=1e-12) $idx[]=$i;
    }
    $out['span_degrees']=cms_position_geodesy_text(max(0.0,360.0-$max));
    if(count($idx)!==1) {$out['longitude_state']='ambiguous';return $out;}
    $i=$idx[0];$west=$lons[($i+1)%$n];$east=$lons[$i];
    $out['longitude_state']='ok';$out['west']=cms_position_geodesy_text($west);$out['east']=cms_position_geodesy_text($east);
    $out['crosses_antimeridian']=$west>$east;return $out;
}
// Solve the actual shortest geodesic for a seam, reusing the inverse and
// direct numerical kernels. No interpolation fallback on ambiguity.
function cms_position_geodesy_edge(string $ellipsoid,float $lat1,float $lon1,float $lat2,float $lon2): array {
    $r=cms_position_geodesy_geodesic_inverse(['ellipsoid'=>$ellipsoid,'latitude_a'=>cms_position_geodesy_text($lat1),
        'longitude_a'=>cms_position_geodesy_text($lon1),'latitude_b'=>cms_position_geodesy_text($lat2),
        'longitude_b'=>cms_position_geodesy_text($lon2)]);
    if($r['state']!=='ok') throw new DomainException('position_geodesic_edge_'.$r['state']);
    return [(float)$r['distance_m'],(float)$r['azimuth_a'],(float)$r['azimuth_b']];
}
function cms_position_geodesy_seam_latitude(array $m,float $lat,float $az,float $dist,float $delta): float {
    $target=deg2rad($delta);$lo=0.0;$hi=$dist;$east=$target>0;
    $end=cms_position_geodesy_geodesic_trace($m,$lat,$az,$dist)[1];
    if($east?$end<$target:$end>$target) throw new DomainException('position_seam_bracket');
    $r=null;
    for($i=0;$i<64;++$i) {
        $mid=($lo+$hi)/2;$r=cms_position_geodesy_geodesic_trace($m,$lat,$az,$mid);
        if(abs($r[1]-$target)<=2e-14) break;
        if(($r[1]<$target)===$east) $lo=$mid;else $hi=$mid;
    }
    if($r===null||abs($r[1]-$target)>1e-11||abs($r[0])>=M_PI/2)
        throw new DomainException('position_seam_nonconvergent');
    return rad2deg($r[0]);
}
// Ellipsoid surface primitive difference (square metres per radian).
// Stable differences avoid subtracting two large nearly equal primitives.
function cms_position_geodesy_surface_delta(array $m,float $phi,float $ref): float {
    $u=sin($phi);$v=sin($ref);$d=2*cos(($phi+$ref)/2)*sin(($phi-$ref)/2);
    $e2=$m['e2'];$e=sqrt($e2);
    return $m['a']*$m['a']*(1-$e2)/2*(
        $d*(1+$e2*$u*$v)/((1-$e2*$u*$u)*(1-$e2*$v*$v))+
        atanh($e*$d/(1-$e2*$u*$v))/$e);
}
function cms_position_geodesy_edge_area(array $m,float $lat,float $az,float $endAz,float $dist,float $ref,int &$budget): float {
    // Integrate the specific geodesic area one-form (Q(phi)-Q(ref)) dlon.
    // No arbitrary callback is accepted by the public operation.
    $value=static function(float $t)use($m,$lat,$az,$dist,$ref,&$budget):float {
        if(--$budget<0) throw new DomainException('position_area_budget');
        [$phi,,$arrival]=cms_position_geodesy_geodesic_trace($m,$lat,$az,$dist*$t);
        $cp=cos($phi);if($cp<1e-10) throw new DomainException('position_area_polar_conditioning');
        $n=$m['a']/sqrt(1-$m['e2']*sin($phi)**2);
        return cms_position_geodesy_surface_delta($m,$phi,$ref)*sin($arrival)*$dist/($n*$cp);
    };
    $integrate=static function(float $a,float $b,float $fa,float $fm,float $fb,float $whole,float $tol,int $depth)use(&$integrate,$value):float {
        $mid=($a+$b)/2;$fl=$value(($a+$mid)/2);$fr=$value(($mid+$b)/2);
        $l=($mid-$a)/6*($fa+4*$fl+$fm);$r=($b-$mid)/6*($fm+4*$fr+$fb);$delta=$l+$r-$whole;
        if(abs($delta)<=15*$tol) return $l+$r+$delta/15;
        if($depth===0) throw new DomainException('position_area_nonconvergent');
        return $integrate($a,$mid,$fa,$fl,$fm,$l,$tol/2,$depth-1)+$integrate($mid,$b,$fm,$fr,$fb,$r,$tol/2,$depth-1);
    };
    $cuts=[0.0,0.25,0.5,0.75,1.0];
    $ca=cos(deg2rad($az));$cb=cos(deg2rad($endAz));
    // Place a node at a latitude extremum so that narrow near-polar peaks cannot
    // be missed simply because an initial quadrature node was too far away.
    if($ca*$cb<0.0) {
        $lo=0.0;$hi=1.0;
        for($i=0;$i<48;++$i) {
            $t=($lo+$hi)/2;$c=cos(cms_position_geodesy_geodesic_trace($m,$lat,$az,$dist*$t)[2]);
            if(($c>0)===($ca>0)) $lo=$t;else $hi=$t;
        }
        $cuts[]=($lo+$hi)/2;sort($cuts,SORT_NUMERIC);
    }
    $sum=0.0;
    for($i=1;$i<count($cuts);++$i) {
        $a=$cuts[$i-1];$b=$cuts[$i];if($b-$a<1e-14) continue;
        $fa=$value($a);$fm=$value(($a+$b)/2);$fb=$value($b);$whole=($b-$a)/6*($fa+4*$fm+$fb);
        $sum+=$integrate($a,$b,$fa,$fm,$fb,$whole,max(0.0005,abs($whole)*2e-12),24);
    }
    return $sum;
}
function cms_position_geodesy_polygon_metrics(array $in): array {
    $ellipsoid=$in['ellipsoid'];$m=cms_position_geodesy_ellipsoid($ellipsoid);
    $rings=$in['rings'];if(!$rings||count($rings)>8) throw new InvalidArgumentException('position_ring_size');
    $budget=65536;$count=0;$results=[];$totalArea=0.0;$totalPerimeter=0.0;
    $pole=cms_position_geodesy_surface_delta($m,M_PI/2,0.0);$surface=4*M_PI*$pole;
    foreach($rings as $ring) {
        if(count($ring)<3||count($ring)>129) throw new InvalidArgumentException('position_ring_size');
        $raw=[];
        foreach($ring as $p) {
            [$lat,$lon]=cms_position_geodesy_latlon($p);
            if(abs($lat)===90.0) throw new InvalidArgumentException('position_ring_pole');
            $raw[]=[$lat,$lon];
        }
        if($raw[0]===$raw[count($raw)-1]) array_pop($raw);
        $n=count($raw);$count+=$n;
        if($n<3||$n>128||$count>256) throw new InvalidArgumentException('position_ring_size');
        $ref=deg2rad($raw[0][0]);$qref=cms_position_geodesy_surface_delta($m,$ref,0.0);
        $perimeter=0.0;$integral=0.0;$longitudeSum=0.0;
        for($i=0;$i<$n;++$i) {
            [$lat,$lon]=$raw[$i];[$lat2,$lon2]=$raw[($i+1)%$n];
            $dl=cms_position_geodesy_angle($lon2-$lon);
            if(abs($dl)===180.0||($lat===$lat2&&$dl==0.0)) throw new InvalidArgumentException('position_ring_edge');
            [$dist,$az,$endAz]=cms_position_geodesy_edge($ellipsoid,$lat,$lon,$lat2,$lon2);
            $perimeter+=$dist;$longitudeSum+=$dl;
            if($dl!=0.0) $integral+=cms_position_geodesy_edge_area($m,$lat,$az,$endAz,$dist,$ref,$budget);
        }
        $winding=round($longitudeSum/360.0);
        if(abs($longitudeSum-360*$winding)>1e-8) throw new DomainException('position_ring_winding');
        // Polar closure and reference subtraction; representative signed area
        // in (-surface/2,surface/2], CCW positive. Algebraic, not union area.
        $area=fmod(-$integral+($pole-$qref)*2*M_PI*$winding,$surface);
        if($area<=-$surface/2) $area+=$surface;elseif($area>$surface/2) $area-=$surface;
        $totalArea+=$area;$totalPerimeter+=$perimeter;
        $results[]=['vertices'=>$n,'perimeter_m'=>cms_position_geodesy_text($perimeter),'signed_area_m2'=>cms_position_geodesy_text($area)];
    }
    return ['rings'=>$results,'perimeter_m'=>cms_position_geodesy_text($totalPerimeter),
        'signed_area_m2'=>cms_position_geodesy_text($totalArea),'area_m2'=>cms_position_geodesy_text(abs($totalArea))];
}
