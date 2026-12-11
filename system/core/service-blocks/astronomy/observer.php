<?php
// SPDX-License-Identifier: MIT

// Shared physical equatorial direction validation for maps and local sky.
function cms_astronomy_cartography_sky(array $in): array {
    return ['ra'=>cms_astronomy_window_angle($in['right_ascension_degrees']),
        'dec'=>cms_astronomy_threshold_text($in['declination_degrees']),
        'distance'=>cms_astronomy_cartography_distance($in['distance_km'])];
}
// Shared observer context for both directions of the same physical
// transformation. Local axes and observer position are Position-owned.
function cms_astronomy_observer_origins(array $observers): array {
    if(!$observers) return [];
    $requests=array_map(static fn(array $obs):array=>['ellipsoid'=>'WGS84']+$obs,$observers);
    $origins=array_column(cms_core_api_read_many('block.position.geodetic_to_ecef',$requests),'vector_m');
    $radial=cms_core_api_read_many('block.geometry.cartesian_to_spherical',
        array_map(static fn(array $v):array=>['vector'=>$v],$origins));
    $out=[];foreach($origins as $i=>$origin) $out[]=[$origin,(float)$radial[$i]['radius']];
    return $out;
}
function cms_astronomy_observer_origin(array $obs): array {
    return cms_astronomy_observer_origins([$obs])[0];
}
function cms_astronomy_local_context(array $in,?array $prepared=null): array {
    $mode=$in['mode'];
    if(!in_array($mode,['geocentric','topocentric-geometric'],true)||!$in['directions']||count($in['directions'])>10)
        throw new CmsAstronomyInput('invalid_local_directions');
    $gast=cms_astronomy_window_angle($in['gast_degrees']);$obs=$in['observer'];
    [$origin,$radius]=$prepared??cms_astronomy_observer_origin($obs);
    return [$mode,$gast,$obs,$origin,$radius];
}
function cms_astronomy_direction_id(string $id,array &$seen): void {
    if(!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D',$id)||isset($seen[$id]))
        throw new CmsAstronomyInput('invalid_local_direction_id');
    $seen[$id]=true;
}
function cms_astronomy_local_shift(array $vectors,array $directions,array $origin,string $mode): array {
    $requests=[];
    foreach($vectors as $i=>$v) {
        $d=$directions[$i]['distance']*1000.0;
        $requests[]=['matrix'=>[['1','0','0'],['0','1','0'],['0','0','1']],
            'offset'=>array_map(static fn($x)=>cms_astronomy_decimal((float)$x/$d),$origin),
            'points'=>[$v],'mode'=>$mode];
    }
    return array_map(static fn($r)=>$r['points'][0],cms_core_api_read_many('block.geometry.affine_transform',$requests));
}
function cms_astronomy_local_rotate(array $vectors,array $obs,string $direction): array {
    return cms_core_api_call('block.position.local_vectors',['latitude_origin'=>$obs['latitude'],
        'longitude_origin'=>$obs['longitude'],'direction'=>$direction,'vectors'=>$vectors],null,1)['vectors'];
}
// Preserve the original decimal transport and upper-circle correction.
// One Geometry batch for non-axial directions; retain their original indices.
function cms_astronomy_unsigned_many(array $angles): array {
    if(!$angles) return [];
    $requests=array_map(static fn(float $a):array=>['degrees'=>cms_astronomy_decimal($a)],array_values($angles));
    $rows=cms_core_api_read_many('block.geometry.normalize_exact',$requests);
    $out=[];
    foreach(array_keys($angles) as $i=>$key) {
        $v=$rows[$i]['unsigned'];$out[$key]=(float)$v>=360.0?'0':$v;
    }
    return $out;
}
// Equatorial vectors depend on epoch and bodies, not on the observer.
// Reuse this exact decimal transport when projecting onto many cells.
function cms_astronomy_local_equatorial(array $rows,float $gast,?float $minimumRadius=null): array {
    $seen=[];$directions=[];$requests=[];
    foreach($rows as $row) {
        $id=$row['id'];cms_astronomy_direction_id($id,$seen);
        $sky=cms_astronomy_cartography_sky($row);$d=$sky['distance'];
        if($minimumRadius!==null&&($d===null||$d*1000.0<=$minimumRadius))
            throw new CmsAstronomyInput('invalid_local_direction_distance');
        $directions[]=$sky+['id'=>$id];
        $requests[]=['longitude'=>cms_astronomy_decimal($sky['ra']-$gast),
            'latitude'=>cms_astronomy_decimal($sky['dec']),'radius'=>'1'];
    }
    return [$directions,array_column(cms_core_api_read_many('block.geometry.spherical_to_cartesian',$requests),'vector')];
}
function cms_astronomy_local_project(string $mode,array $obs,array $origin,float $observerRadius,array $directions,array $vectors): array {
    if($mode==='topocentric-geometric') {
        foreach($directions as $row) if($row['distance']===null||$row['distance']*1000.0<=$observerRadius)
            throw new CmsAstronomyInput('invalid_local_direction_distance');
        // Dimensionless vectors avoid huge solar-system coordinates.
        $vectors=cms_astronomy_local_shift($vectors,$directions,$origin,'inverse');
    }
    $enu=cms_astronomy_local_rotate($vectors,$obs,'ecef_to_enu');
    $norms=cms_core_api_read_many('block.geometry.vector_metrics',array_map(static fn($v)=>['a'=>$v,'b'=>['1','0','0']],$enu));
    $angles=cms_core_api_read_many('block.geometry.cartesian_to_spherical',array_map(static fn($v)=>['vector'=>$v],$enu));
    $out=[];$azimuths=[];
    foreach($angles as $i=>$p) {
        if($p['latitude']===null||!$norms[$i]['unit_a']) throw new CmsAstronomyUnavailable('local_direction_conditioning');
        $alt=(float)$p['latitude'];$vertical=abs($alt)>=90.0-1e-10||$p['longitude']===null;
        if(!$vertical) $azimuths[$i]=90.0-(float)$p['longitude'];
        $d=$directions[$i]['distance'];
        $out[]=['id'=>$directions[$i]['id'],'state'=>$vertical?'vertical':'ok','altitude_degrees'=>$p['latitude'],
            'azimuth_degrees'=>null,'distance_km'=>$d===null?null:cms_astronomy_decimal($d*($mode==='geocentric'?1.0:(float)$norms[$i]['norm_a'])),
            'enu_unit'=>$norms[$i]['unit_a']];
    }
    foreach(cms_astronomy_unsigned_many($azimuths) as $i=>$azimuth) $out[$i]['azimuth_degrees']=$azimuth;
    return ['algorithm'=>'equatorial-to-local-enu-v1','coordinate_frame'=>'WGS84-geodetic-ENU','mode'=>$mode,'observer'=>$obs,'directions'=>$out];
}
function cms_astronomy_local_directions(array $in,?array $prepared=null): array {
    [$mode,$gast,$obs,$origin,$radius]=cms_astronomy_local_context($in,$prepared);
    [$directions,$vectors]=cms_astronomy_local_equatorial($in['directions'],$gast,$mode==='topocentric-geometric'?$radius:null);
    return cms_astronomy_local_project($mode,$obs,$origin,$radius,$directions,$vectors);
}
function cms_astronomy_observer_request(array $in): array {
    cms_astronomy_targets($in['bodies']);
    if(!in_array($in['mode'],['geocentric','topocentric-geometric'],true))
        throw new CmsAstronomyInput('invalid_local_directions');
    return cms_astronomy_observer_origin($in['observer']);
}
function cms_astronomy_observer_directions(array $in): array {
    cms_astronomy_utc($in['utc']);
    $prepared=cms_astronomy_observer_request($in);
    return cms_astronomy_observer_sample(new CmsAstronomyCandidate(),$in,$prepared);
}
function cms_astronomy_observer_sample(CmsAstronomyCandidate $provider,array $in,array $prepared): array {
    $sample=$provider->equatorialSample($in['utc'],$in['bodies']);
    $directions=array_map(static fn($p)=>['id'=>$p['body'],'right_ascension_degrees'=>$p['right_ascension_degrees'],
        'declination_degrees'=>$p['declination_degrees'],'distance_km'=>$p['distance_km']],$sample['positions']);
    return $sample+['local'=>cms_astronomy_local_directions(['observer'=>$in['observer'],'mode'=>$in['mode'],
        'gast_degrees'=>$sample['gast_degrees'],'directions'=>$directions],$prepared)];
}
