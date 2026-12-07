<?php
// SPDX-License-Identifier: MIT
// WGS84 geographic coordinates -> Web tile Mercator or ellipsoidal World Mercator.
// EPSG:3857 uses the square tile extent, EPSG:3395 its published area of use.
function cms_position_geodesy_projection_spec(string $id): array {
    $m=cms_position_geodesy_ellipsoid('WGS84');
    return match($id) {
        'EPSG:3857'=>[$m['a'],0.0,-rad2deg(atan(sinh(M_PI))),rad2deg(atan(sinh(M_PI)))],
        'EPSG:3395'=>[$m['a'],sqrt($m['e2']),-80.0,84.0],
        default=>throw new InvalidArgumentException('position_projection')};
}
function cms_position_geodesy_mercator_y(float $phi,float $a,float $e): float {
    return $a*(asinh(tan($phi))-$e*atanh($e*sin($phi)));
}
function cms_position_geodesy_project(array $in): array {
    [$lat,$lon]=cms_position_geodesy_latlon($in);
    if(($spec=cms_position_geodesy_utm_spec($in['crs']))!==null) return cms_position_geodesy_utm_forward($spec,$lat,$lon);
    if(in_array($in['crs'],['EPSG:5041','EPSG:5042'],true)) return cms_position_geodesy_ups_forward($in['crs']==='EPSG:5041',$lat,$lon);
    [$a,$e,$min,$max]=cms_position_geodesy_projection_spec($in['crs']);
    if($lat<$min||$lat>$max) throw new InvalidArgumentException('position_projection_domain');
    return ['easting_m'=>cms_position_geodesy_text($a*deg2rad($lon)),
        'northing_m'=>cms_position_geodesy_text(cms_position_geodesy_mercator_y(deg2rad($lat),$a,$e))];
}
function cms_position_geodesy_unproject(array $in): array {
    $x=cms_position_geodesy_number($in['easting_m'],1e8);$y=cms_position_geodesy_number($in['northing_m'],1e8);
    if(($spec=cms_position_geodesy_utm_spec($in['crs']))!==null) return cms_position_geodesy_utm_inverse($spec,$x,$y);
    if(in_array($in['crs'],['EPSG:5041','EPSG:5042'],true)) return cms_position_geodesy_ups_inverse($in['crs']==='EPSG:5041',$x,$y);
    [$a,$e,$min,$max]=cms_position_geodesy_projection_spec($in['crs']);
    $lo=cms_position_geodesy_mercator_y(deg2rad($min),$a,$e);$hi=cms_position_geodesy_mercator_y(deg2rad($max),$a,$e);
    if(abs($x)>M_PI*$a+1e-7||$y<$lo-1e-7||$y>$hi+1e-7)
        throw new InvalidArgumentException('position_projection_domain');
    $p=cms_position_geodesy_isometric_inverse(max($lo,min($hi,$y))/$a,$e);
    $lon=rad2deg(max(-M_PI,min(M_PI,$x/$a)));
    return ['latitude'=>cms_position_geodesy_text(max($min,min($max,rad2deg($p)))),
        'longitude'=>cms_position_geodesy_text(cms_position_geodesy_angle($lon))];
}

// WGS84 standard-grid selection and explicit named CRS. Use a single
// implementation of the isometric latitude shared with Mercator.
function cms_position_geodesy_isometric_inverse(float $t,float $e): float {
    $p=atan(sinh($t));
    for($i=0;$i<32;++$i) {
        $next=atan(sinh($t+$e*atanh($e*sin($p))));
        if(abs($next-$p)<=1e-14) return $next;
        $p=$next;
    }
    throw new DomainException('position_projection_nonconvergent');
}
function cms_position_geodesy_grid(array $in): array {
    [$lat,$lon]=cms_position_geodesy_latlon($in);
    $north=$lat>=0.0;$hemisphere=$north?'north':'south';
    if($lat>84.0||$lat< -80.0)
        return ['crs'=>$north?'EPSG:5041':'EPSG:5042','hemisphere'=>$hemisphere,'zone'=>null];
    $zone=min(60,(int)floor(($lon+180)/6)+1);
    // Standard UTM grid exceptions, not a change to the CRS central meridian.
    if($lat>=56&&$lat<64&&$lon>=3&&$lon<12) $zone=32;
    if($lat>=72&&$lat<=84&&$lon>=0&&$lon<42)
        $zone=$lon<9?31:($lon<21?33:($lon<33?35:37));
    return ['crs'=>'EPSG:'.(($north?32600:32700)+$zone),'hemisphere'=>$hemisphere,'zone'=>(string)$zone];
}
function cms_position_geodesy_utm_spec(string $crs): ?array {
    if(!preg_match('/^EPSG:(326|327)(0[1-9]|[1-5][0-9]|60)$/D',$crs,$m)) return null;
    $z=(int)$m[2];return [$z,$m[1]==='326',$z*6.0-183.0];
}
function cms_position_geodesy_utm_domain(int $zone,bool $north,float $lat,float $lon,float $tol=0.0): bool {
    if($north?($lat< -$tol||$lat>84+$tol):($lat< -80-$tol||$lat>$tol)) return false;
    $d=abs(cms_position_geodesy_angle($lon-($zone*6.0-183.0)));
    if($d<=3+$tol) return true;
    if($north&&$zone===32&&$lat>=56-$tol&&$lat<=64+$tol&&$lon>=3-$tol&&$lon<=12+$tol) return true;
    if($north&&$lat>=72-$tol&&$lat<=84+$tol) {
        $bounds=match($zone){31=>[0,9],33=>[9,21],35=>[21,33],37=>[33,42],default=>null};
        if($bounds!==null&&$lon>=$bounds[0]-$tol&&$lon<=$bounds[1]+$tol) return true;
    }
    return false;
}
function cms_position_geodesy_utm_coefficients(): array {
    // Krueger fourth-order n-series (Karney 2011); bounded to UTM domains.
    $m=cms_position_geodesy_ellipsoid('WGS84');$n=$m['f']/(2-$m['f']);$n2=$n*$n;$n3=$n2*$n;$n4=$n3*$n;
    $A=$m['a']/(1+$n)*(1+$n2/4+$n4/64);
    $a=[$n/2-2*$n2/3+5*$n3/16+41*$n4/180,13*$n2/48-3*$n3/5+557*$n4/1440,
        61*$n3/240-103*$n4/140,49561*$n4/161280];
    $b=[$n/2-2*$n2/3+37*$n3/96-$n4/360,$n2/48+$n3/15-437*$n4/1440,
        17*$n3/480-37*$n4/840,4397*$n4/161280];
    return [0.9996*$A,sqrt($m['e2']),$a,$b];
}
function cms_position_geodesy_utm_forward(array $spec,float $lat,float $lon): array {
    [$zone,$north,$central]=$spec;
    if(!cms_position_geodesy_utm_domain($zone,$north,$lat,$lon)) throw new InvalidArgumentException('position_projection_domain');
    [$scale,$e,$alpha,]=cms_position_geodesy_utm_coefficients();
    $l=deg2rad(cms_position_geodesy_angle($lon-$central));$tau=sinh(cms_position_geodesy_mercator_y(deg2rad($lat),1.0,$e));
    $xi=atan2($tau,cos($l));$eta=asinh(sin($l)/hypot($tau,cos($l)));$X=$xi;$Y=$eta;
    foreach($alpha as $i=>$v) {$j=2*($i+1);$X+=$v*sin($j*$xi)*cosh($j*$eta);$Y+=$v*cos($j*$xi)*sinh($j*$eta);}
    return ['easting_m'=>cms_position_geodesy_text(500000+$scale*$Y),
        'northing_m'=>cms_position_geodesy_text(($north?0:10000000)+$scale*$X)];
}
function cms_position_geodesy_utm_inverse(array $spec,float $x,float $y): array {
    [$zone,$north,$central]=$spec;
    if($x<0||$x>1000000||$y<0||$y>10000000) throw new InvalidArgumentException('position_projection_domain');
    [$scale,$e,,$beta]=cms_position_geodesy_utm_coefficients();
    $X=($y-($north?0:10000000))/$scale;$Y=($x-500000)/$scale;$xi=$X;$eta=$Y;
    foreach($beta as $i=>$v) {$j=2*($i+1);$xi-=$v*sin($j*$X)*cosh($j*$Y);$eta-=$v*cos($j*$X)*sinh($j*$Y);}
    $t=asinh(sin($xi)/hypot(sinh($eta),cos($xi)));
    $lat=rad2deg(cms_position_geodesy_isometric_inverse($t,$e));
    $lon=cms_position_geodesy_angle($central+rad2deg(atan2(sinh($eta),cos($xi))));
    if(!cms_position_geodesy_utm_domain($zone,$north,$lat,$lon,1e-10)) throw new InvalidArgumentException('position_projection_domain');
    $lat=max($north?0.0:-80.0,min($north?84.0:0.0,$lat));
    return ['latitude'=>cms_position_geodesy_text($lat),'longitude'=>cms_position_geodesy_text($lon)];
}
function cms_position_geodesy_ups_scale(): array {
    $m=cms_position_geodesy_ellipsoid('WGS84');$e=sqrt($m['e2']);
    return [2*$m['a']*0.994/sqrt((1+$e)**(1+$e)*(1-$e)**(1-$e)),$e];
}
function cms_position_geodesy_ups_forward(bool $north,float $lat,float $lon): array {
    $p=$north?$lat:-$lat;if($p<60||$p>90) throw new InvalidArgumentException('position_projection_domain');
    [$k,$e]=cms_position_geodesy_ups_scale();
    $rho=$p===90.0?0.0:$k*exp(-cms_position_geodesy_mercator_y(deg2rad($p),1.0,$e));$l=deg2rad($lon);
    return ['easting_m'=>cms_position_geodesy_text(2000000+$rho*sin($l)),
        'northing_m'=>cms_position_geodesy_text(2000000+($north?-1:1)*$rho*cos($l))];
}
function cms_position_geodesy_ups_inverse(bool $north,float $x,float $y): array {
    $x-=2000000;$y-=2000000;$rho=hypot($x,$y);
    if($rho==0.0) return ['latitude'=>$north?'90':'-90','longitude'=>null];
    [$k,$e]=cms_position_geodesy_ups_scale();
    $max=$k*exp(-cms_position_geodesy_mercator_y(deg2rad(60),1.0,$e));
    if($rho>$max+1e-7) throw new InvalidArgumentException('position_projection_domain');
    $lat=max(60.0,rad2deg(cms_position_geodesy_isometric_inverse(log($k/min($max,$rho)),$e)));
    $lon=cms_position_geodesy_angle(rad2deg(atan2($x,($north?-1:1)*$y)));
    return ['latitude'=>cms_position_geodesy_text($north?$lat:-$lat),'longitude'=>cms_position_geodesy_text($lon)];
}
