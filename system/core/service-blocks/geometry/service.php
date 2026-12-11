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
    if(!is_finite($degrees)) throw new InvalidArgumentException('Non-finite angle.');
    // Reduce before shifting: adding 180 loses tiny angles and can overflow
    // near the finite binary64 limit. Preserve canonical signed values.
    $v=fmod($degrees,360.0);
    if($v>=180.0) $v-=360.0;
    elseif($v< -180.0) $v+=360.0;
    return $v===0.0?0.0:$v;
}
// Cartesian angle convention: 0 right, 90 up; screen y increases downward.
function cms_geometry_circle_point(float $degrees,float $radius,float $cx,float $cy,int $places=3): array {
    if(!is_finite($degrees)||!is_finite($radius)||!is_finite($cx)||!is_finite($cy)||$radius<0||$places<0||$places>12)
        throw new InvalidArgumentException('Invalid circle geometry.');
    $a=deg2rad($degrees);
    return [round($cx+$radius*cos($a),$places),round($cy-$radius*sin($a),$places)];
}
// Keep circular labels as close as possible to the supplied sorted anchor angles.
// Pool adjacent overlapping groups around their mean, preserving order at ties.
function cms_geometry_circle_labels(array $anchors,float $gap): array {
    $count=count($anchors);
    if(!array_is_list($anchors)||!is_finite($gap)||$gap<0||$count*$gap>360)
        throw new InvalidArgumentException('Invalid circular label spacing.');
    $previous=-1.0;
    foreach($anchors as $angle) {
        if((!is_float($angle)&&!is_int($angle))||!is_finite($angle)||$angle<0||$angle>=360||$angle<$previous)
            throw new InvalidArgumentException('Expected ordered circular angles.');
        $previous=$angle;
    }
    if($count<2) return $anchors;
    // At least one gap is free when there is spare circumference. Cutting there
    // turns the cyclic problem into ordinary ordered least squares.
    for($cut=0;$cut<$count;++$cut) {
        $groups=[];
        for($i=0;$i<$count;++$i) {
            $index=($cut+$i)%$count;
            $sum=$anchors[$index]+($index<$cut?360:0)-$i*$gap;
            $size=1;
            while($groups&&end($groups)['mean']>$sum/$size) {
                $last=array_pop($groups);
                $sum+=$last['sum'];$size+=$last['size'];
            }
            $groups[]=['mean'=>$sum/$size,'sum'=>$sum,'size'=>$size];
        }
        $fitted=[];$i=0;
        foreach($groups as $group) for($j=0;$j<$group['size'];++$j)
            $fitted[]=$group['mean']+$i++*$gap;
        if($fitted[$count-1]+$gap>$fitted[0]+360+1e-9) continue;
        $labels=array_fill(0,$count,0.0);
        foreach($fitted as $i=>$angle) $labels[($cut+$i)%$count]=cms_geometry_angle($angle);
        return $labels;
    }
    throw new LogicException('Circular label layout unavailable.');
}
// Great-circle angular separation on a unit sphere, in degrees. Longitude
// and latitude must be expressed in one consistent coordinate frame.
// No ellipsoid, distance in metres, atmospheric or astronomical model.
function cms_geometry_spherical_separation(float $lon1,float $lat1,float $lon2,float $lat2): float {
    foreach([$lon1,$lat1,$lon2,$lat2] as $v) if(!is_finite($v)) throw new InvalidArgumentException('Non-finite coordinate.');
    if(abs($lat1)>90||abs($lat2)>90) throw new InvalidArgumentException('Invalid latitude.');
    $d=deg2rad(cms_geometry_signed_angle(cms_geometry_signed_angle($lon2)-cms_geometry_signed_angle($lon1)));
    $a=deg2rad($lat1);$b=deg2rad($lat2);
    $x=cos($b)*sin($d);
    $y=cos($a)*sin($b)-sin($a)*cos($b)*cos($d);
    $dot=sin($a)*sin($b)+cos($a)*cos($b)*cos($d);
    return rad2deg(atan2(hypot($x,$y),$dot));
}

// Exact finite binary64 transport. Keep the existing rounded display
// operations separate; exact transport is not arbitrary-precision math.
function cms_geometry_number_exact(string $raw): float {
    if(strlen($raw)>40||!preg_match('/^[+-]?(?:0|[1-9][0-9]{0,23})(?:\.[0-9]{1,24})?(?:[eE][+-]?[0-9]{1,3})?$/D',$raw))
        throw new InvalidArgumentException('Invalid geometry decimal.');
    $v=(float)$raw;
    if(!is_finite($v)||($v==0.0&&preg_match('/[1-9]/',preg_split('/[eE]/',$raw,2)[0])))
        throw new InvalidArgumentException('Invalid geometry decimal.');
    return $v;
}
function cms_geometry_exact_text(float $v): string {
    if(!is_finite($v)) throw new InvalidArgumentException('Invalid geometry result.');
    return sprintf('%.17H',$v===0.0?0.0:$v);
}
// New spatial kernels use bounded magnitudes to keep products and norms
// away from overflow and input underflow. Outputs are finite binary64.
function cms_geometry_spatial_number(string $raw): float {
    $v=cms_geometry_number_exact($raw);
    if(abs($v)>1e12||($v!=0.0&&abs($v)<1e-100)) throw new InvalidArgumentException('geometry_spatial_range');
    return $v;
}
function cms_geometry_vector(array $raw,int $dimension): array {
    if(!array_is_list($raw)||count($raw)!==$dimension||!in_array($dimension,[2,3],true))
        throw new InvalidArgumentException('geometry_dimension');
    return array_map('cms_geometry_spatial_number',$raw);
}
function cms_geometry_vector_text(array $v): array {
    return array_map('cms_geometry_exact_text',$v);
}
function cms_geometry_add(array $a,array $b): array {
    return array_map(static fn($x,$y)=>$x+$y,$a,$b);
}
function cms_geometry_subtract(array $a,array $b): array {
    return array_map(static fn($x,$y)=>$x-$y,$a,$b);
}
function cms_geometry_scale(array $a,float $factor): array {
    return array_map(static fn($x)=>$x*$factor,$a);
}
function cms_geometry_dot(array $a,array $b): float {
    $sum=0.0;foreach($a as $i=>$v) $sum+=$v*$b[$i];return $sum;
}
function cms_geometry_norm(array $a): float {
    $norm=0.0;foreach($a as $v) $norm=hypot($norm,$v);return $norm;
}
function cms_geometry_unit_from_norm(array $a,float $norm): array {
    if($norm===0.0) throw new InvalidArgumentException('geometry_zero_direction');
    return array_map(static fn($x)=>$x/$norm,$a);
}
function cms_geometry_unit(array $a): array {
    return cms_geometry_unit_from_norm($a,cms_geometry_norm($a));
}
function cms_geometry_cross(array $a,array $b): array {
    return [$a[1]*$b[2]-$a[2]*$b[1],$a[2]*$b[0]-$a[0]*$b[2],$a[0]*$b[1]-$a[1]*$b[0]];
}
function cms_geometry_det2(array $a,array $b): float {
    return $a[0]*$b[1]-$a[1]*$b[0];
}
function cms_geometry_vector_metrics(array $a,array $b): array {
    $na=cms_geometry_norm($a);$nb=cms_geometry_norm($b);
    $ua=$na===0.0?[]:cms_geometry_unit_from_norm($a,$na);
    $ub=$nb===0.0?[]:cms_geometry_unit_from_norm($b,$nb);
    $difference=cms_geometry_subtract($a,$b);
    $cross=count($a)===2?[0.0,0.0,cms_geometry_det2($a,$b)]:cms_geometry_cross($a,$b);
    $angle=null;
    if($ua&&$ub) {
        $s=count($a)===2?abs(cms_geometry_det2($ua,$ub)):cms_geometry_norm(cms_geometry_cross($ua,$ub));
        $angle=cms_geometry_exact_text(rad2deg(atan2($s,cms_geometry_dot($ua,$ub))));
    }
    return ['dimension'=>count($a),'sum'=>cms_geometry_vector_text(cms_geometry_add($a,$b)),
        'difference'=>cms_geometry_vector_text($difference),
        'dot'=>cms_geometry_exact_text(cms_geometry_dot($a,$b)),'cross'=>cms_geometry_vector_text($cross),
        'norm_a'=>cms_geometry_exact_text($na),'norm_b'=>cms_geometry_exact_text($nb),
        'distance'=>cms_geometry_exact_text(cms_geometry_norm($difference)),
        'unit_a'=>cms_geometry_vector_text($ua),'unit_b'=>cms_geometry_vector_text($ub),
        'projection_a_on_b'=>$ub?cms_geometry_vector_text(cms_geometry_scale($ub,cms_geometry_dot($a,$ub))):[],
        'angle_degrees'=>$angle];
}
// Ordered positive circular sectors, one winding, [start,next). No
// astrology semantics: sector numbering begins at the caller's first start.
// 360 is accepted as a boundary alias to preserve the original float kernel.
function cms_geometry_circular_partition(array $starts,array $angles,float $minimum): array {
    $n=count($starts);
    if($n<2||$n>128||count($angles)>4096||$minimum<0||$minimum>360)
        throw new InvalidArgumentException('geometry_partition');
    foreach([...$starts,...$angles] as $v) if($v<0||$v>360)
        throw new InvalidArgumentException('geometry_partition');
    $widths=[];$total=0.0;
    for($i=0;$i<$n;++$i) {
        $w=cms_geometry_angle($starts[($i+1)%$n]-$starts[$i]);
        if($w<=0.0||$w<$minimum) throw new InvalidArgumentException('geometry_partition');
        $widths[]=$w;$total+=$w;
    }
    if(abs($total-360.0)>1e-7) throw new InvalidArgumentException('geometry_partition');
    $sectors=[];
    foreach($angles as $angle) {
        $found=null;
        foreach($starts as $i=>$start) if(cms_geometry_angle($angle-$start)<$widths[$i]) {
            $found=$i+1;break;
        }
        if($found===null) throw new InvalidArgumentException('geometry_partition');
        $sectors[]=$found;
    }
    return ['widths'=>cms_geometry_vector_text($widths),'sectors'=>$sectors];
}
// Small square matrices, row-major, column-vector convention.
function cms_geometry_matrix(array $raw,int $n): array {
    if(!array_is_list($raw)||count($raw)!==$n) throw new InvalidArgumentException('geometry_dimension');
    return array_map(static fn($r)=>cms_geometry_vector($r,$n),$raw);
}
function cms_geometry_matrix_text(array $m): array {return array_map('cms_geometry_vector_text',$m);}
function cms_geometry_matvec(array $m,array $v): array {
    return array_map(static fn($row)=>cms_geometry_dot($row,$v),$m);
}
function cms_geometry_matmul(array $a,array $b): array {
    $n=count($a);$out=[];
    for($i=0;$i<$n;++$i) {
        $row=[];for($j=0;$j<$n;++$j) $row[]=cms_geometry_dot($a[$i],array_column($b,$j));
        $out[]=$row;
    }
    return $out;
}
function cms_geometry_matrix_norm(array $m): float {
    return max(array_map(static fn($r)=>array_sum(array_map('abs',$r)),$m));
}
function cms_geometry_matrix_inverse(array $m): array {
    $n=count($m);$scale=cms_geometry_matrix_norm($m);
    if($scale===0.0) throw new InvalidArgumentException('geometry_singular_or_ill_conditioned');
    $aug=[];
    foreach($m as $i=>$row) {
        $r=array_map(static fn($v)=>$v/$scale,$row);
        for($j=0;$j<$n;++$j) $r[]=$i===$j?1.0:0.0;
        $aug[]=$r;
    }
    for($i=0;$i<$n;++$i) {
        $pivot=$i;
        for($j=$i+1;$j<$n;++$j) if(abs($aug[$j][$i])>abs($aug[$pivot][$i])) $pivot=$j;
        if(abs($aug[$pivot][$i])<=1e-12) throw new InvalidArgumentException('geometry_singular_or_ill_conditioned');
        [$aug[$i],$aug[$pivot]]=[$aug[$pivot],$aug[$i]];
        $d=$aug[$i][$i];$aug[$i]=array_map(static fn($v)=>$v/$d,$aug[$i]);
        for($j=0;$j<$n;++$j) if($j!==$i) {
            $f=$aug[$j][$i];
            for($k=0;$k<2*$n;++$k) $aug[$j][$k]-=$f*$aug[$i][$k];
        }
    }
    $inv=array_map(static fn($r)=>array_map(static fn($v)=>$v/$scale,array_slice($r,$n)),$aug);
    if($scale*cms_geometry_matrix_norm($inv)>1e12) throw new InvalidArgumentException('geometry_singular_or_ill_conditioned');
    return $inv;
}
function cms_geometry_affine(array $m,array $offset,array $points,string $mode): array {
    if(!in_array($mode,['forward','inverse'],true)) throw new InvalidArgumentException('geometry_transform_mode');
    if($mode==='inverse') $m=cms_geometry_matrix_inverse($m);
    $out=[];
    foreach($points as $p) {
        $v=$mode==='inverse'?cms_geometry_matvec($m,cms_geometry_subtract($p,$offset)):
            cms_geometry_add(cms_geometry_matvec($m,$p),$offset);
        $out[]=cms_geometry_vector_text($v);
    }
    return ['points'=>$out];
}
// Abstract spherical coordinates, right-handed axes. No Earth model.
function cms_geometry_spherical_to_cartesian(float $longitude,float $latitude,float $radius): array {
    if(abs($latitude)>90||$radius<0) throw new InvalidArgumentException('geometry_spherical_range');
    if($latitude===90.0||$latitude===-90.0) return [0.0,0.0,$latitude>0?$radius:-$radius];
    $a=deg2rad(cms_geometry_angle($longitude));$b=deg2rad($latitude);
    $r=$radius*cos($b);
    return [$r*cos($a),$r*sin($a),$radius*sin($b)];
}
function cms_geometry_cartesian_to_spherical(array $v): array {
    $r=cms_geometry_norm($v);$horizontal=hypot($v[0],$v[1]);
    $longitude=$horizontal===0.0?null:cms_geometry_angle(rad2deg(atan2($v[1],$v[0])));
    if($longitude!==null&&$longitude>=360.0) $longitude=0.0;
    return ['radius'=>cms_geometry_exact_text($r),
        'longitude'=>$longitude===null?null:cms_geometry_exact_text($longitude),
        'latitude'=>$r===0.0?null:cms_geometry_exact_text(rad2deg(atan2($v[2],$horizontal)))];
}
