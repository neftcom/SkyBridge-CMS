<?php
// SPDX-License-Identifier: MIT

// Terrestrial reference models. GRS80 is an ellipsoid, NOT an EPSG datum.
function cms_position_geodesy_ellipsoid(string $id): array {
    $rf=match($id) {'WGS84'=>298.257223563,'GRS80'=>298.257222101,
        default=>throw new InvalidArgumentException('position_ellipsoid')};
    $a=6378137.0;$f=1/$rf;
    return ['a'=>$a,'b'=>$a*(1-$f),'f'=>$f,'rf'=>$rf,'e2'=>$f*(2-$f)];
}
function cms_position_geodesy_text(float $v): string {
    if(!is_finite($v)) throw new DomainException('position_nonfinite');
    return sprintf('%.17H',$v==0.0?0.0:$v);
}
function cms_position_geodesy_number(string $v,float $max): float {
    return cms_position_coordinate_parse($v,$max,'binary64');
}
function cms_position_geodesy_angle(float $v,bool $signed=true): float {
    // Preserve already canonical small angles (avoid cancellation at +/-180).
    if($signed&&$v>=-180.0&&$v<180.0) return $v==0.0?0.0:$v;
    if(!$signed&&$v>=0.0&&$v<360.0) return $v==0.0?0.0:$v;
    $r=cms_core_api_call('block.geometry.normalize_exact',['degrees'=>cms_position_geodesy_text($v)],null,1);
    if($signed) return (float)$r['signed'];
    $a=(float)$r['unsigned'];return $a>=360.0?0.0:$a;
}
function cms_position_geodesy_latlon(array $in,string $suffix=''): array {
    return [cms_position_geodesy_number($in['latitude'.$suffix],90.0),
        cms_position_geodesy_angle(cms_position_geodesy_number($in['longitude'.$suffix],180.0))];
}
function cms_position_geodesy_height(string $raw): float {
    $h=cms_position_geodesy_number($raw,1e8);
    if($h< -10000.0) throw new InvalidArgumentException('position_height_range');
    return $h;
}
function cms_position_geodesy_xyz(array $raw): array {
    return cms_position_geodesy_bounded_vector($raw,2e8);
}
function cms_position_geodesy_vector_text(array $v): array {
    return array_map('cms_position_geodesy_text',$v);
}
function cms_position_geodesy_unit(float $lat,float $lon): array {
    // Abstract spherical direction is owned by geometry.
    return array_map('floatval',cms_core_api_call('block.geometry.spherical_to_cartesian',
        ['latitude'=>cms_position_geodesy_text($lat),'longitude'=>cms_position_geodesy_text($lon),'radius'=>'1'],null,1)['vector']);
}
function cms_position_geodesy_spherical(array $v): array {
    return cms_core_api_call('block.geometry.cartesian_to_spherical',
        ['vector'=>cms_position_geodesy_vector_text($v)],null,1);
}
function cms_position_geodesy_geodetic_xyz(array $m,float $lat,float $lon,float $h): array {
    return cms_position_geodesy_xyz_from_unit($m,cms_position_geodesy_unit($lat,$lon),$h);
}
function cms_position_geodesy_xyz_from_unit(array $m,array $unit,float $h): array {
    [$x,$y,$z]=$unit;
    $n=$m['a']/sqrt(1-$m['e2']*$z*$z);
    return [($n+$h)*$x,($n+$h)*$y,($n*(1-$m['e2'])+$h)*$z];
}
function cms_position_geodesy_xyz_geodetic(array $m,array $v): array {
    [$x,$y,$z]=$v;$s=cms_position_geodesy_spherical($v);
    if($s['latitude']===null) throw new InvalidArgumentException('position_earth_center');
    $lon=$s['longitude']===null?null:cms_position_geodesy_angle((float)$s['longitude']);
    $p=hypot($x,$y);
    if($p==0.0) {
        $lat=$z>0?90.0:-90.0;$h=abs($z)-$m['b'];
    } else {
        // Restrict to the near-surface/exterior domain, outside the evolute.
        if((float)$s['radius']<$m['b']-10000.0) throw new InvalidArgumentException('position_height_range');
        $phi=atan2($z,$p*(1-$m['e2']));$ok=false;
        for($i=0;$i<32;++$i) {
            $sin=sin($phi);$n=$m['a']/sqrt(1-$m['e2']*$sin*$sin);
            $next=atan2($z+$m['e2']*$n*$sin,$p);
            if(abs($next-$phi)<=1e-14) {$phi=$next;$ok=true;break;}
            $phi=$next;
        }
        if(!$ok) throw new DomainException('position_inverse_nonconvergent');
        $sin=sin($phi);$cos=cos($phi);
        // Dot with the ellipsoidal normal, avoiding division by cos at poles.
        $h=$p*$cos+$z*$sin-$m['a']*sqrt(1-$m['e2']*$sin*$sin);
        $lat=rad2deg($phi);
    }
    // Allow sub-micrometre roundoff at the explicitly bounded endpoints.
    if($h< -10000.000001||$h>100000000.000001) throw new InvalidArgumentException('position_height_range');
    return ['latitude'=>cms_position_geodesy_text($lat),'longitude'=>$lon===null?null:cms_position_geodesy_text($lon),
        'height_m'=>cms_position_geodesy_text(max(-10000.0,min(1e8,$h)))];
}
// One ENU basis for translated points and free vectors. The latter must
// never acquire an origin offset (e.g. a distant celestial direction).
function cms_position_geodesy_enu_matrix(float $lat,float $lon): array {
    $p=deg2rad($lat);$l=deg2rad($lon);
    $sp=sin($p);$cp=abs($lat)===90.0?0.0:cos($p);$sl=sin($l);$cl=cos($l);
    return [[-$sl,-$sp*$cl,$cp*$cl],[$cl,-$sp*$sl,$cp*$sl],[0.0,$cp,$sp]];
}
function cms_position_geodesy_enu_mode(string $direction): string {
    return match($direction) {'enu_to_ecef'=>'forward','ecef_to_enu'=>'inverse',
        default=>throw new InvalidArgumentException('position_frame_direction')};
}
function cms_position_geodesy_enu_apply(float $lat,float $lon,array $offset,array $vectors,string $direction): array {
    return cms_core_api_call('block.geometry.affine_transform',[
        'matrix'=>array_map('cms_position_geodesy_vector_text',cms_position_geodesy_enu_matrix($lat,$lon)),
        'offset'=>cms_position_geodesy_vector_text($offset),
        'points'=>array_map(static fn(array $v)=>cms_position_geodesy_vector_text(cms_position_geodesy_xyz($v)),$vectors),
        'mode'=>cms_position_geodesy_enu_mode($direction)],null,1)['points'];
}
function cms_position_geodesy_local_frame_points(array $in): array {
    $points=$in['points_m'];
    if(!$points||count($points)>512) throw new InvalidArgumentException('position_point_batch');
    $m=cms_position_geodesy_ellipsoid($in['ellipsoid']);[$lat,$lon]=cms_position_geodesy_latlon($in,'_origin');
    $origin=cms_position_geodesy_geodetic_xyz($m,$lat,$lon,cms_position_geodesy_height($in['height_origin_m']));
    return ['points_m'=>cms_position_geodesy_enu_apply($lat,$lon,$origin,$points,$in['direction'])];
}
function cms_position_geodesy_local_frame(array $in): array {
    // The existing scalar operation keeps its exact contract and arithmetic.
    return ['vector_m'=>cms_position_geodesy_local_frame_points($in+['points_m'=>[$in['vector_m']]])['points_m'][0]];
}
function cms_position_geodesy_local_vectors(array $in): array {
    [$lat,$lon]=cms_position_geodesy_latlon($in,'_origin');
    if(!$in['vectors']||count($in['vectors'])>512) throw new InvalidArgumentException('position_vector_batch');
    return ['vectors'=>cms_position_geodesy_enu_apply($lat,$lon,[0.0,0.0,0.0],$in['vectors'],$in['direction'])];
}
