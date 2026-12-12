<?php
// SPDX-License-Identifier: MIT
function cms_position_geodesy_geodesic_coefficients(array $m,float $cos2): array {
    $u=$cos2*($m['a']*$m['a']-$m['b']*$m['b'])/($m['b']*$m['b']);
    return [1+$u/16384*(4096+$u*(-768+$u*(320-175*$u))),
        $u/1024*(256+$u*(-128+$u*(74-47*$u)))];
}
function cms_position_geodesy_geodesic_delta(float $B,float $sigma,float $c): float {
    $s=sin($sigma);$t=cos($sigma);
    return $B*$s*($c+$B/4*($t*(-1+2*$c*$c)-$B/6*$c*(-3+4*$s*$s)*(-3+4*$c*$c)));
}
function cms_position_geodesy_reduced_latitude(float $lat,float $f): float {
    $p=deg2rad($lat);
    return atan2((1-$f)*sin($p),abs($lat)===90.0?0.0:cos($p));
}
// Vincenty auxiliary-sphere series, with a bracketed inverse close to
// the antimeridian and an analytic symmetric-latitude branch.
// No spherical distance is substituted for an ellipsoidal result.
function cms_position_geodesy_geodesic_c(float $f,float $cos2): float {
    return $f/16*$cos2*(4+$f*(4-3*$cos2));
}
function cms_position_geodesy_geodesic_pair(float $a,float $b): array {
    return ['azimuth_a'=>cms_position_geodesy_text(cms_position_geodesy_angle($a,false)),
        'azimuth_b'=>cms_position_geodesy_text(cms_position_geodesy_angle($b,false))];
}
function cms_position_geodesy_geodesic_result(string $state,?float $distance,?array $pair=null,array $alternatives=[]): array {
    return ['state'=>$state,'distance_m'=>$distance===null?null:cms_position_geodesy_text($distance),
        'azimuth_a'=>$pair['azimuth_a']??null,'azimuth_b'=>$pair['azimuth_b']??null,'alternatives'=>$alternatives];
}
function cms_position_geodesy_geodesic_eval(float $f,float $u1,float $u2,float $w,bool $anti): ?array {
    $s1=sin($u1);$c1=cos($u1);$s2=sin($u2);$c2=cos($u2);
    // Evaluate the complement directly near pi; avoid subtracting cosines
    // and tiny sin(pi) residuals at the antimeridian.
    $sl=sin($w);$q=2*sin($w/2)**2;
    if($anti) {
        $cl=-cos($w);$y=sin($u1+$u2)-$s1*$c2*$q;
        $y2=-sin($u1+$u2)+$c1*$s2*$q;
    } else {
        $cl=cos($w);$y=sin($u2-$u1)+$s1*$c2*$q;
        $y2=sin($u2-$u1)-$c1*$s2*$q;
    }
    $ss=hypot($c2*$sl,$y);
    if($ss==0.0) return null;
    $cs=$s1*$s2+$c1*$c2*$cl;$sigma=atan2($ss,$cs);
    $sa=max(0.0,min(1.0,$c1*$c2*$sl/$ss));$ca=max(0.0,1-$sa*$sa);
    $cm=$ca>1e-15?max(-1.0,min(1.0,$cs-2*$s1*$s2/$ca)):0.0;
    $C=cms_position_geodesy_geodesic_c($f,$ca);
    $cor=(1-$C)*$f*$sa*($sigma+$C*$ss*($cm+$C*$cs*(-1+2*$cm*$cm)));
    return [$cor,$sigma,$ca,$cm,$sl,$y,$y2];
}
function cms_position_geodesy_geodesic_inverse(array $in): array {
    $m=cms_position_geodesy_ellipsoid($in['ellipsoid']);$f=$m['f'];
    [$p1,$l1]=cms_position_geodesy_latlon($in,'_a');[$p2,$l2]=cms_position_geodesy_latlon($in,'_b');
    $dl=cms_position_geodesy_angle($l2-$l1);$sign=$dl<0.0?-1.0:1.0;
    $L=deg2rad(abs($dl));$gap=deg2rad(180.0-abs($dl));
    $fail=cms_position_geodesy_geodesic_result('nonconvergent',null);
    if($p1===$p2&&($dl==0.0||abs($p1)===90.0))
        return cms_position_geodesy_geodesic_result('coincident',0.0);
    $U1=cms_position_geodesy_reduced_latitude($p1,$f);$U2=cms_position_geodesy_reduced_latitude($p2,$f);
    $c1=cos($U1);$c2=cos($U2);
    if(abs($p1)===90.0||abs($p2)===90.0) {
        [$A,$B]=cms_position_geodesy_geodesic_coefficients($m,1.0);
        $sigma=abs($U2-$U1);$distance=$m['b']*$A*($sigma-cms_position_geodesy_geodesic_delta($B,$sigma,cos($U1+$U2)));
        if(abs($p1)===90.0&&abs($p2)===90.0)
            return cms_position_geodesy_geodesic_result('antipodal',$distance); // infinitely many meridians
        if(abs($p1)===90.0) $pair=cms_position_geodesy_geodesic_pair($p1>0?180-$dl:$dl,$p1>0?180:0);
        else $pair=cms_position_geodesy_geodesic_pair($p2>0?0:180,$p2>0?$dl:180-$dl);
        return cms_position_geodesy_geodesic_result('ok',$distance,$pair);
    }
    // Opposite reduced latitudes: the auxiliary arc may be exactly pi.
    // The usual longitude iteration is discontinuous there. Solve the
    // Clairaut constant on its bounded interval instead.
    $limit=M_PI*$f*$c1*(1-cms_position_geodesy_geodesic_c($f,1-$c1*$c1));
    if($p1===-$p2&&$gap<=$limit) {
        $lo=0.0;$hi=$c1;
        if($gap==0.0) $hi=0.0;
        for($i=0;$i<64;++$i) {
            $s=($lo+$hi)/2;
            if(M_PI*$f*$s*(1-cms_position_geodesy_geodesic_c($f,1-$s*$s))<$gap) $lo=$s;else $hi=$s;
        }
        $s=($lo+$hi)/2;[$A,]=cms_position_geodesy_geodesic_coefficients($m,1-$s*$s);
        $distance=$m['b']*$A*M_PI;
        if($gap!=0.0&&abs($gap-$limit)<=1e-11)
            return cms_position_geodesy_geodesic_result('indeterminate_azimuth',$distance);
        $az=rad2deg(asin(min(1.0,$s/$c1)));
        return cms_position_geodesy_geodesic_result($gap==0.0?'antipodal':'ambiguous',$distance,null,[
            cms_position_geodesy_geodesic_pair($sign*$az,$sign*(180-$az)),
            cms_position_geodesy_geodesic_pair($sign*(180-$az),$sign*$az)]);
    }
    $anti=$gap<0.1;
    if($anti) {
        $lo=0.0;$hi=$gap;
        // A non-symmetric endpoint has a continuous residual on the
        // complement interval. Bisection avoids Vincenty's oscillation.
        for($i=0;$i<80&&$lo<$hi;++$i) {
            $mid=($lo+$hi)/2;
            if($mid===$lo||$mid===$hi) break;
            $r=cms_position_geodesy_geodesic_eval($f,$U1,$U2,$mid,true);
            if($r===null) return $fail;
            if($mid+$r[0]<$gap) $lo=$mid;else $hi=$mid;
        }
        $w=($lo+$hi)/2;
    } else {
        $w=$L;$ok=$L==0.0;
        for($i=0;$i<100&&!$ok;++$i) {
            $r=cms_position_geodesy_geodesic_eval($f,$U1,$U2,$w,false);
            if($r===null) return $fail;
            $next=$L+$r[0];$ok=abs($next-$w)<=max(abs($w)*2e-15,1e-300);
            $w=$next;
        }
        if(!$ok) return $fail;
    }
    $r=cms_position_geodesy_geodesic_eval($f,$U1,$U2,$w,$anti);
    if($r===null) return $fail;
    [$cor,$sigma,$ca,$cm,$sl,$y,$y2]=$r;
    if($anti&&abs($w+$cor-$gap)>1e-13) return $fail;
    [$A,$B]=cms_position_geodesy_geodesic_coefficients($m,$ca);
    $distance=$m['b']*$A*($sigma-cms_position_geodesy_geodesic_delta($B,$sigma,$cm));
    if(!is_finite($distance)||$distance<=0.0) return $fail;
    if($anti&&$p1===-$p2&&abs($gap-$limit)<=1e-11)
        return cms_position_geodesy_geodesic_result('indeterminate_azimuth',$distance);
    $pair=cms_position_geodesy_geodesic_pair(rad2deg(atan2($sign*$c2*$sl,$y)),rad2deg(atan2($sign*$c1*$sl,$y2)));
    return cms_position_geodesy_geodesic_result('ok',$distance,$pair);
}
function cms_position_geodesy_geodesic_direct(array $in): array {
    $m=cms_position_geodesy_ellipsoid($in['ellipsoid']);
    [$lat,$lon]=cms_position_geodesy_latlon($in);
    $az=cms_position_geodesy_number($in['azimuth'],360.0);
    $dist=cms_position_geodesy_number($in['distance_m'],4e7);
    if($az<0||$az>=360||$dist<0) throw new InvalidArgumentException('position_geodesic_range');
    if($dist==0.0) return ['latitude'=>cms_position_geodesy_text($lat),'longitude'=>cms_position_geodesy_text($lon),'azimuth_b'=>cms_position_geodesy_text($az)];
    $trace=cms_position_geodesy_geodesic_trace($m,$lat,$az,$dist);
    return cms_position_geodesy_geodesic_destination($trace,$lon)+[
        'azimuth_b'=>cms_position_geodesy_text(cms_position_geodesy_angle(rad2deg($trace[2]),false))];
}
// Latitude and longitude use exactly the same decimal transport for direct
// geodesics and sampled rays; only direct callers need the arrival azimuth.
function cms_position_geodesy_geodesic_destination(array $trace,float $lon): array {
    return ['latitude'=>cms_position_geodesy_text(rad2deg($trace[0])),
        'longitude'=>cms_position_geodesy_text(cms_position_geodesy_angle($lon+rad2deg($trace[1])))];
}
function cms_position_geodesy_geodesic_trace(array $m,float $lat,float $az,float $dist): array {
    if($dist==0.0) return [deg2rad($lat),0.0,deg2rad($az)];
    return cms_position_geodesy_geodesic_trace_at(cms_position_geodesy_geodesic_prepare($m,$lat,$az),$dist);
}
// The auxiliary sphere and coefficients are independent of distance.
// A prepared ray belongs only to its fixed origin, ellipsoid and azimuth.
function cms_position_geodesy_geodesic_prepare(array $m,float $lat,float $az): array {
    $f=$m['f'];
    $alpha=deg2rad($az);$U=cms_position_geodesy_reduced_latitude($lat,$f);
    $su=sin($U);$cu=cos($U);$sa=sin($alpha);$ca=cos($alpha);
    $sigma1=atan2($su,$cu*$ca);$sinAlpha=$cu*$sa;
    $cos2=max(0.0,1-$sinAlpha*$sinAlpha);
    [$A,$B]=cms_position_geodesy_geodesic_coefficients($m,$cos2);
    $C=cms_position_geodesy_geodesic_c($f,$cos2);
    return [$lat,$az,$f,$su,$cu,$sa,$ca,$sigma1,$sinAlpha,$m['b']*$A,$B,$C];
}
function cms_position_geodesy_geodesic_trace_at(array $ray,float $dist): array {
    [$lat,$az,$f,$su,$cu,$sa,$ca,$sigma1,$sinAlpha,$denominator,$B,$C]=$ray;
    if($dist==0.0) return [deg2rad($lat),0.0,deg2rad($az)];
    $base=$dist/$denominator;$sigma=$base;$ok=false;
    for($i=0;$i<200;++$i) {
        $next=$base+cms_position_geodesy_geodesic_delta($B,$sigma,cos(2*$sigma1+$sigma));
        if(abs($next-$sigma)<=1e-13) {$sigma=$next;$ok=true;break;}
        $sigma=$next;
    }
    if(!$ok) throw new DomainException('position_geodesic_nonconvergent');
    $ss=sin($sigma);$cs=cos($sigma);$cm=cos(2*$sigma1+$sigma);
    $tmp=$su*$ss-$cu*$cs*$ca;
    $p=atan2($su*$cs+$cu*$ss*$ca,(1-$f)*hypot($sinAlpha,$tmp));
    $lambda=atan2($ss*$sa,$cu*$cs-$su*$ss*$ca);
    $L=$lambda-(1-$C)*$f*$sinAlpha*($sigma+$C*$ss*($cm+$C*$cs*(-1+2*$cm*$cm)));
    return [$p,$L,atan2($sinAlpha,-$tmp)];
}
