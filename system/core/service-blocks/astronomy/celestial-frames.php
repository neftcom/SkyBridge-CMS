<?php
// SPDX-License-Identifier: MIT


// Coordinate-axis transforms, not apparent/astrometric state conversion.
// Fixed matrix constants: Gaia/Hipparcos ICRS -> Galactic and IAU 2000
// frame bias (GCRS axes -> mean J2000 axes, ERFA bp00 reference).
function cms_astronomy_fixed_frame_matrices(): array {
    return [
        'icrs'=>[['1','0','0'],['0','1','0'],['0','0','1']],
        'galactic'=>[
            ['-0.0548755604162154','-0.8734370902348850','-0.4838350155487132'],
            ['0.4941094278755837','-0.4448296299600112','0.7469822444972189'],
            ['-0.8676661490190047','-0.1980763734312015','0.4559837761750669']],
        'mean-equatorial-j2000'=>[
            ['0.9999999999999942498','-0.7078279744199196626e-7','0.8056217146976134152e-7'],
            ['0.7078279477857337206e-7','0.9999999999999969484','0.3306041454222136517e-7'],
            ['-0.8056217380986972157e-7','-0.3306040883980552500e-7','0.9999999999999962084']]];
}
function cms_astronomy_frame_names(): array {
    return ['icrs','galactic','mean-equatorial-j2000','mean-ecliptic-j2000',
        'mean-ecliptic-of-date','mean-equatorial-of-date','true-ecliptic-of-date',
        'true-equatorial-of-date','earth-rotating-equatorial'];
}
function cms_astronomy_frame_multiply(array $a,array $b): array {
    return cms_core_api_call('block.geometry.matrix_product',['a'=>$a,'b'=>$b],null,1)['matrix'];
}
// These matrices describe the physical axis conventions. All products,
// inverses and vector transformations use the shared Geometry kernels.
function cms_astronomy_frame_rotation(string $axis,float $angle): array {
    $c=cms_astronomy_decimal(cos($angle));$s=cms_astronomy_decimal(sin($angle));$n=cms_astronomy_decimal(-sin($angle));
    return match($axis) {
        'x'=>[['1','0','0'],['0',$c,$n],['0',$s,$c]],
        'z'=>[[$c,$n,'0'],[$s,$c,'0'],['0','0','1']],
        default=>throw new LogicException('celestial_rotation_axis')};
}
function cms_astronomy_frame_matrices(array $wanted,?array $orientation): array {
    $matrices=cms_astronomy_fixed_frame_matrices();
    $frame=static function(string $name)use(&$frame,&$matrices,$orientation):array {
        if(isset($matrices[$name])) return $matrices[$name];
        if($orientation===null) throw new CmsAstronomyInput('celestial_frame_epoch');
        $m=match($name) {
            'mean-ecliptic-j2000'=>cms_astronomy_frame_multiply(
                cms_astronomy_frame_rotation('x',-deg2rad((float)$orientation['mean_obliquity_j2000_degrees'])),
                $frame('mean-equatorial-j2000')),
            'mean-ecliptic-of-date'=>cms_astronomy_frame_multiply($orientation['mean_ecliptic_j2000_to_date'],$frame('mean-ecliptic-j2000')),
            'mean-equatorial-of-date'=>cms_astronomy_frame_multiply(
                cms_astronomy_frame_rotation('x',deg2rad((float)$orientation['mean_obliquity_degrees'])),$frame('mean-ecliptic-of-date')),
            'true-ecliptic-of-date'=>cms_astronomy_frame_multiply(
                cms_astronomy_frame_rotation('z',deg2rad((float)$orientation['nutation_longitude_arcsec']/3600)),$frame('mean-ecliptic-of-date')),
            'true-equatorial-of-date'=>cms_astronomy_frame_multiply(
                cms_astronomy_frame_rotation('x',deg2rad((float)$orientation['true_obliquity_degrees'])),$frame('true-ecliptic-of-date')),
            'earth-rotating-equatorial'=>cms_astronomy_frame_multiply(
                cms_astronomy_frame_rotation('z',-deg2rad((float)$orientation['gast_degrees'])),$frame('true-equatorial-of-date')),
            default=>throw new CmsAstronomyInput('celestial_frame')};
        return $matrices[$name]=$m;
    };
    foreach($wanted as $name) $frame($name);
    return $matrices;
}
function cms_astronomy_celestial_transform(array $in): array {
    $source=$in['source_frame'];$target=$in['target_frame'];$utc=$in['utc'];$rows=$in['directions'];
    $names=cms_astronomy_frame_names();
    if(!in_array($source,$names,true)||!in_array($target,$names,true)||!$rows||count($rows)>512)
        throw new CmsAstronomyInput('celestial_frame_or_batch');
    if($utc!==null) cms_astronomy_utc($utc);
    $fixed=cms_astronomy_fixed_frame_matrices();
    $needsDate=!isset($fixed[$source],$fixed[$target]);
    if($needsDate&&$utc===null) throw new CmsAstronomyInput('celestial_frame_epoch');
    $seen=[];$requests=[];
    foreach($rows as $row) {
        cms_astronomy_direction_id($row['id'],$seen);
        $lat=cms_astronomy_threshold_text($row['latitude_degrees']);$lon=$row['longitude_degrees'];
        if($lon===null) {
            if(abs($lat)<90.0-1e-10) throw new CmsAstronomyInput('celestial_direction_longitude');
            $lat=$lat>0?90.0:-90.0;
        }
        $lon=$lon===null?0.0:cms_astronomy_window_angle($lon);
        $requests[]=['longitude'=>cms_astronomy_decimal($lon),'latitude'=>cms_astronomy_decimal($lat),'radius'=>'1'];
    }
    // Static frames work even if the optional ephemeris data is absent.
    $o=$needsDate?(new CmsAstronomyCandidate())->earthOrientation($utc):null;
    $mat=cms_astronomy_frame_matrices([$source,$target],$o);
    $matrix=$source===$target?$fixed['icrs']:cms_astronomy_frame_multiply($mat[$target],array_map(null,...$mat[$source]));
    $vectors=array_column(cms_core_api_read_many('block.geometry.spherical_to_cartesian',$requests),'vector');
    $vectors=cms_core_api_call('block.geometry.affine_transform',[
        'matrix'=>$matrix,'offset'=>['0','0','0'],'points'=>$vectors,'mode'=>'forward'],null,1)['points'];
    $angles=cms_core_api_read_many('block.geometry.cartesian_to_spherical',array_map(static fn($v)=>['vector'=>$v],$vectors));
    $out=[];
    foreach($angles as $i=>$p) {
        if($p['latitude']===null||abs((float)$p['radius']-1.0)>1e-12)
            throw new CmsAstronomyUnavailable('celestial_frame_conditioning');
        $axial=abs((float)$p['latitude'])>=90.0-1e-10||$p['longitude']===null;
        $out[]=['id'=>$rows[$i]['id'],'state'=>$axial?'axial':'ok','longitude_degrees'=>$axial?null:$p['longitude'],
            'latitude_degrees'=>$p['latitude'],'vector'=>$vectors[$i]];
    }
    return ['algorithm'=>'celestial-axis-rotation-v1','source_frame'=>$source,'target_frame'=>$target,'utc'=>$utc,
        'model'=>$needsDate?'IAU2000-bias-provider-ELP-Laskar-2000B':'ICRS-Hipparcos-IAU2000-bias',
        'orientation'=>$o===null?[]:[$o],'matrix'=>$matrix,'directions'=>$out];
}
function cms_astronomy_local_to_equatorial(array $in): array {
    [$mode,$gast,$obs,$origin,$observerRadius]=cms_astronomy_local_context($in);
    $rows=$in['directions'];$seen=[];$directions=[];$requests=[];
    foreach($rows as $row) {
        cms_astronomy_direction_id($row['id'],$seen);
        $alt=cms_astronomy_threshold_text($row['altitude_degrees']);
        $az=$row['azimuth_degrees'];
        if($az===null&&abs($alt)<90.0-1e-10) throw new CmsAstronomyInput('local_direction_azimuth');
        if($az!==null) $az=cms_astronomy_window_angle($az);
        else {$az=0.0;$alt=$alt>0?90.0:-90.0;}
        $d=cms_astronomy_cartography_distance($row['distance_km']);
        if($mode==='topocentric-geometric'&&($d===null||$d<1e-6))
            throw new CmsAstronomyInput('invalid_local_direction_distance');
        $directions[]=['id'=>$row['id'],'distance'=>$d];
        $requests[]=['longitude'=>cms_astronomy_decimal(90.0-$az),'latitude'=>cms_astronomy_decimal($alt),'radius'=>'1'];
    }
    $vectors=array_column(cms_core_api_read_many('block.geometry.spherical_to_cartesian',$requests),'vector');
    $vectors=cms_astronomy_local_rotate($vectors,$obs,'enu_to_ecef');
    if($mode==='topocentric-geometric') $vectors=cms_astronomy_local_shift($vectors,$directions,$origin,'forward');
    $angles=cms_core_api_read_many('block.geometry.cartesian_to_spherical',array_map(static fn($v)=>['vector'=>$v],$vectors));
    $out=[];$rightAscensions=[];
    foreach($angles as $i=>$p) {
        if($p['latitude']===null) throw new CmsAstronomyInput('invalid_local_direction_distance');
        $d=$directions[$i]['distance'];
        if($d!==null&&$mode==='topocentric-geometric') {
            $d*=(float)$p['radius'];
            if($d*1000.0<=$observerRadius||$d>1e12) throw new CmsAstronomyInput('invalid_local_direction_distance');
        }
        $axial=$p['longitude']===null||abs((float)$p['latitude'])>=90.0-1e-10;
        if(!$axial) $rightAscensions[$i]=(float)$p['longitude']+$gast;
        $out[]=['id'=>$directions[$i]['id'],'state'=>$axial?'axial':'ok',
            'right_ascension_degrees'=>null,
            'declination_degrees'=>$p['latitude'],'distance_km'=>$d===null?null:cms_astronomy_decimal($d)];
    }
    foreach(cms_astronomy_unsigned_many($rightAscensions) as $i=>$ra) $out[$i]['right_ascension_degrees']=$ra;
    return ['algorithm'=>'local-enu-to-equatorial-v1','equatorial_frame'=>'geocentric-true-equator-of-date',
        'mode'=>$mode,'observer'=>$obs,'directions'=>$out];
}
