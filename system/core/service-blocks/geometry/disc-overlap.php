<?php
// SPDX-License-Identifier: MIT

// Plane circular segment with a stable small-angle evaluation. In the
// small-angle branch, the omitted series term is O(theta^9).
function cms_geometry_circle_segment_factor(float $theta): float {
    if($theta<1e-3) {
        $s=$theta*$theta;
        return (2.0/3.0)*$theta*$s*(1.0-$s/5.0+2.0*$s*$s/105.0);
    }
    return $theta-sin($theta)*cos($theta);
}
// Abstract planar circles, radii and centre distance in the same units.
// Normalize once to avoid large products. No sky projection is implied.
function cms_geometry_disc_overlap(float $ra,float $rb,float $distance): array {
    if($ra<=0.0||$rb<=0.0||$distance<0.0) throw new InvalidArgumentException('geometry_disc_domain');
    $scale=max($ra,$rb);$a=$ra/$scale;$b=$rb/$scale;$d=$distance/$scale;
    if(min($a,$b)<1e-6) throw new InvalidArgumentException('geometry_disc_conditioning');
    $sum=$a+$b;$diff=abs($a-$b);$areaA=M_PI*$a*$a;$areaB=M_PI*$b*$b;$limit=min($areaA,$areaB);
    if($d>=$sum) {$area=0.0;$state=$d===$sum?'external-tangent':'disjoint';}
    elseif($d<=$diff) {
        $area=$limit;$state=$d===0.0&&$a===$b?'coincident':($d===$diff?'internal-tangent':'contained');
    } else {
        $state='partial-overlap';
        // Half-chord from the factored triangle area; use atan2 rather
        // than acos of nearly equal values and subtract no large sector.
        $h=sqrt(($sum-$d)*($d-$diff)*($d+$diff)*($sum+$d))/(2.0*$d);
        $delta=($a-$b)*($a+$b);
        $x=($d*$d+$delta)/(2.0*$d);$y=($d*$d-$delta)/(2.0*$d);
        $area=$a*$a*cms_geometry_circle_segment_factor(atan2($h,$x))+
            $b*$b*cms_geometry_circle_segment_factor(atan2($h,$y));
        if(!is_finite($area)||$area<0.0||$area>$limit*(1.0+1e-9))
            throw new DomainException('geometry_disc_conditioning');
        // Only a bounded floating-point excursion at containment is clipped.
        $area=min($area,$limit);
    }
    return ['model'=>'planar-circle-overlap-v1','state'=>$state,
        'overlap_area'=>cms_geometry_exact_text($area*$scale*$scale),
        'fraction_a'=>cms_geometry_exact_text($area/$areaA),
        'fraction_b'=>cms_geometry_exact_text($area/$areaB)];
}
