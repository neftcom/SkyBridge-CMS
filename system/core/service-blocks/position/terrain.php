<?php
// SPDX-License-Identifier: MIT

// Prepared terrain point-grid evidence; source metadata is not an
// authenticity proof. Core-managed dataset receipts bind actual bytes.
function cms_position_terrain_prepare(array $tile): array {
    foreach(['model_id','revision','vertical_datum'] as $key) cms_position_geodesy_id($tile[$key]);
    if($tile['horizontal_frame']!=='WGS84'||$tile['grid_registration']!=='point'||
        !in_array($tile['source_kind'],['dtm','dsm'],true)||
        !in_array($tile['vertical_reference'],['ellipsoidal','orthometric'],true)||
        !preg_match('/^[a-f0-9]{64}$/D',$tile['source_sha256']))
        throw new InvalidArgumentException('position_terrain_reference');
    $ellipsoidal=$tile['vertical_reference']==='ellipsoidal';
    if(($tile['vertical_datum']==='WGS84-ellipsoid')!==$ellipsoidal)
        throw new InvalidArgumentException('position_terrain_vertical_reference');
    if($tile['vertical_accuracy_m']!==null&&cms_position_geodesy_number($tile['vertical_accuracy_m'],12000.0)<0.0)
        throw new InvalidArgumentException('position_terrain_accuracy');
    $grid=cms_position_geodesy_regular_grid($tile['grid'],12000.0,'terrain',$ellipsoidal?-10000.0:null);
    unset($tile['grid']);
    return [$tile,$grid];
}
function cms_position_terrain_heights(array $in): array {
    [$reference,$grid]=cms_position_terrain_prepare($in['terrain']);
    if(!$in['points']||count($in['points'])>512) throw new InvalidArgumentException('position_terrain_batch');
    $samples=[];
    foreach($in['points'] as $point) {
        [$lat,$lon]=cms_position_geodesy_latlon($point);
        [$state,$height]=cms_position_geodesy_regular_grid_sample($grid,$lat,$lon);
        $samples[]=['state'=>$state,'height_m'=>$height===null?null:cms_position_geodesy_text($height)];
    }
    return ['algorithm'=>'regular-geographic-point-grid-bilinear-v1','reference'=>$reference,'samples'=>$samples];
}
// A sampled radial profile on one prepared ellipsoidal-height terrain
// tile. Geodesic distances and ECEF/ENU use the existing kernels.
function cms_position_terrain_horizon(array $in): array {
    [$reference,$grid]=cms_position_terrain_prepare($in['terrain']);
    if($reference['vertical_reference']!=='ellipsoidal')
        throw new InvalidArgumentException('position_terrain_ellipsoidal_required');
    $sample=static function(array $point,float $distance)use($grid):array {
        [$lat,$lon]=cms_position_geodesy_latlon($point);
        [$state,$height]=cms_position_geodesy_regular_grid_sample($grid,$lat,$lon);
        return ['state'=>$state,'height_m'=>$height===null?null:cms_position_geodesy_text($height)];
    };
    return cms_position_terrain_horizon_kernel($in,$sample,['reference'=>$reference],false);
}

// Prepare the aligned regional windows once per request. The physical
// sampler never reads a display mesh or skips over an absent window.
function cms_position_terrain_region_horizon(array $in): array {
    $prepared=cms_position_terrain_region_prepare($in);
    return cms_position_terrain_horizon_kernel($in,
        static fn(array $point,float $distance):array=>cms_position_terrain_region_sample($prepared,$point,$distance),
        ['references'=>cms_position_terrain_region_references($prepared)],true);
}

function cms_position_terrain_horizon_kernel(array $in,callable $sample,array $provenance,bool $regional): array {
    $observer=$in['observer'];[$lat,$lon]=cms_position_geodesy_latlon($observer);
    if(abs($lat)===90.0) throw new InvalidArgumentException('position_terrain_polar_origin');
    $h=cms_position_geodesy_height($observer['height_m']);
    $azimuths=[];$distances=[];$last=-1.0;
    foreach($in['azimuths_degrees'] as $raw) {
        $v=cms_position_geodesy_number($raw,360.0);
        if($v<0.0||$v>=360.0||$v<=$last) throw new InvalidArgumentException('position_terrain_azimuths');
        $azimuths[]=$v;$last=$v;
    }
    $last=0.0;
    foreach($in['distances_m'] as $raw) {
        $v=cms_position_geodesy_number($raw,500000.0);
        if($v<1.0||$v<=$last) throw new InvalidArgumentException('position_terrain_distances');
        $distances[]=$v;$last=$v;
    }
    if(!$azimuths||!$distances||count($azimuths)>180||count($distances)>512||
        count($azimuths)*count($distances)>2048) throw new InvalidArgumentException('position_terrain_horizon_budget');
    $originSample=$sample($observer,0.0);$originState=$originSample['state'];
    $surface=$originSample['height_m']===null?null:(float)$originSample['height_m'];
    $above=$surface===null?null:cms_position_geodesy_text($h-$surface);
    $out=['algorithm'=>$regional?'sampled-aligned-regional-geodesic-ecef-enu-horizon-v1':'sampled-geodesic-ecef-enu-horizon-v1',
        'coverage'=>'sampled-terrain-points-only','azimuth_reference'=>'geodetic-north-clockwise']+
        $provenance+['observer'=>$observer,
        'observer_surface_state'=>$originState,'observer_surface_height_m'=>$surface===null?null:cms_position_geodesy_text($surface),
        'observer_height_above_surface_m'=>$above,'maximum_distance_m'=>cms_position_geodesy_text(end($distances)),
        'requested_samples'=>count($azimuths)*count($distances),'available_samples'=>0,'state'=>'unavailable','rays'=>[]];
    if($regional) $out['observer_window_indices']=$originSample['window_indices'];
    if($surface!==null&&$h<$surface) {$out['state']='observer-below-sampled-surface';return $out;}
    $m=cms_position_geodesy_ellipsoid('WGS84');$origin=cms_position_geodesy_geodetic_xyz($m,$lat,$lon,$h);
    $pending=[];$rays=[];
    foreach($azimuths as $i=>$azimuth) {
        $rays[$i]=['azimuth_degrees'=>cms_position_geodesy_text($azimuth),'state'=>'unavailable',
            'available_samples'=>0,'maximum_sampled_altitude_degrees'=>null,'peak_index'=>null,'samples'=>[]];
        // The validated binary64 origin and azimuth were previously round-
        // tripped through canonical decimal strings for every distance.
        // Preserve canonical zero, prepare one ray, and project just the
        // destination. The unused arrival azimuth cannot affect DEM samples.
        $ray=cms_position_geodesy_geodesic_prepare($m,$lat==0.0?0.0:$lat,$azimuth==0.0?0.0:$azimuth);
        foreach($distances as $j=>$distance) {
            $point=cms_position_geodesy_geodesic_destination(cms_position_geodesy_geodesic_trace_at($ray,$distance),$lon);
            $read=$sample($point,$distance);$state=$read['state'];
            $height=$read['height_m']===null?null:(float)$read['height_m'];
            $rays[$i]['samples'][$j]=['distance_m'=>cms_position_geodesy_text($distance),'latitude'=>$point['latitude'],
                'longitude'=>$point['longitude'],'state'=>$state,'height_m'=>$height===null?null:cms_position_geodesy_text($height),
                'elevation_degrees'=>null,'bearing_degrees'=>null];
            if($regional) {
                $rays[$i]['samples'][$j]['window_indices']=$read['window_indices'];
                $rays[$i]['samples'][$j]['sampled_line_state']='unknown';
            }
            if($state==='ok') $pending[]=['i'=>$i,'j'=>$j,'height'=>$height,
                'direction'=>['latitude'=>$point['latitude'],'longitude'=>$point['longitude'],'radius'=>'1']];
        }
    }
    foreach(array_chunk($pending,64) as $chunk) {
        $units=cms_core_api_read_many('block.geometry.spherical_to_cartesian',array_column($chunk,'direction'));
        $vectors=[];
        foreach($chunk as $k=>$row) $vectors[]=cms_position_geodesy_vector_text(cms_position_geodesy_xyz_from_unit(
            $m,array_map('floatval',$units[$k]['vector']),$row['height']));
        $enu=cms_position_geodesy_enu_apply($lat,$lon,$origin,$vectors,'ecef_to_enu');
        $angles=cms_core_api_read_many('block.geometry.cartesian_to_spherical',
            array_map(static fn(array $v):array=>['vector'=>$v],$enu));
        foreach($chunk as $k=>$row) {
            $i=$row['i'];$j=$row['j'];$a=$angles[$k];
            if($a['latitude']===null||$a['longitude']===null) {
                $rays[$i]['samples'][$j]['state']='indeterminate-direction';continue;
            }
            $bearing=cms_position_geodesy_angle(90.0-(float)$a['longitude'],false);
            $rays[$i]['samples'][$j]['elevation_degrees']=$a['latitude'];
            $rays[$i]['samples'][$j]['bearing_degrees']=cms_position_geodesy_text($bearing);
            ++$rays[$i]['available_samples'];++$out['available_samples'];
            $peak=$rays[$i]['maximum_sampled_altitude_degrees'];
            if($peak===null||(float)$a['latitude']>(float)$peak) {
                $rays[$i]['maximum_sampled_altitude_degrees']=$a['latitude'];
                $rays[$i]['peak_index']=$j;
            }
        }
    }
    foreach($rays as &$ray) {
        $ray['state']=$ray['available_samples']===0?'unavailable':
            ($ray['available_samples']===count($distances)?'sampled-complete':'sampled-partial');
        if($regional) cms_position_terrain_sampled_line_states($ray,$originState);
    }
    unset($ray);
    $out['rays']=$rays;
    $out['state']=$out['available_samples']===0?'unavailable':
        ($originState==='ok'&&$out['available_samples']===$out['requested_samples']?'sampled-complete':'sampled-partial');
    return $out;
}

// Compare ordered angles on one sampled geodesic radial profile, not a
// continuous 3D ray intersection. A gap cannot prove clearance. Even a
// complete sampled profile can miss an intervening ridge.
function cms_position_terrain_sampled_line_states(array &$ray,string $originState): void {
    $complete=$originState==='ok';$peak=null;
    foreach($ray['samples'] as &$row) {
        if($row['state']!=='ok'||$row['elevation_degrees']===null) {$complete=false;continue;}
        $angle=(float)$row['elevation_degrees'];
        if($originState==='ok'&&$peak!==null&&$angle<$peak-1e-10)
            $row['sampled_line_state']='below-earlier-sampled-angle';
        elseif($complete)
            $row['sampled_line_state']=$peak!==null&&abs($angle-$peak)<=1e-10?
                'equal-within-angle-tolerance':'above-earlier-sampled-angles';
        $peak=$peak===null?$angle:max($peak,$angle);
    }
    unset($row);
}
