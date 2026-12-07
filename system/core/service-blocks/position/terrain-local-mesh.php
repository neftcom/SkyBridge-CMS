<?php
// SPDX-License-Identifier: MIT
// One metric ENU projection for compact vertices of all local terrain
// meshes. Subject heights are never scaled or resampled by this adapter.
function cms_position_terrain_local_project(array $vertices,array $sourceOrigin,bool $allowOutside=false): array {
    [$lat,$lon]=cms_position_geodesy_latlon($sourceOrigin);
    if(abs($lat)===90.0) throw new InvalidArgumentException('position_terrain_polar_origin');
    $h=cms_position_geodesy_height($sourceOrigin['height_m']);
    $m=cms_position_geodesy_ellipsoid('WGS84');
    $origin=cms_position_geodesy_geodetic_xyz($m,$lat,$lon,$h);
    $localVertices=[];$values=[];
    foreach(array_chunk($vertices,64) as $chunk) {
        $directions=[];$heights=[];
        foreach($chunk as $v) {
            $heights[]=(float)$v['height_m'];
            $directions[]=['latitude'=>$v['latitude'],
                'longitude'=>cms_position_geodesy_text(cms_position_geodesy_angle((float)$v['longitude'])),'radius'=>'1'];
        }
        $units=cms_core_api_read_many('block.geometry.spherical_to_cartesian',$directions);
        $xyz=[];
        foreach($units as $i=>$unit) $xyz[]=cms_position_geodesy_vector_text(
            cms_position_geodesy_xyz_from_unit($m,array_map('floatval',$unit['vector']),$heights[$i]));
        $local=cms_position_geodesy_enu_apply($lat,$lon,$origin,$xyz,'ecef_to_enu');
        foreach($local as $i=>$p) {
            if(hypot(hypot((float)$p[0],(float)$p[1]),(float)$p[2])>500000.0) {
                if(!$allowOutside) throw new InvalidArgumentException('position_terrain_local_mesh_range');
                $p=null;
            }
            $localVertices[]=$p;$values[]=$chunk[$i]['height_m'];
        }
    }
    return ['origin'=>['latitude'=>cms_position_geodesy_text($lat),'longitude'=>cms_position_geodesy_text($lon),
        'height_m'=>cms_position_geodesy_text($h)],'vertices'=>$localVertices,'values'=>$values];
}
// Known ellipsoidal profile samples use the same local projection as
// mesh vertices. Outside-range points are reported, not clamped.
function cms_position_terrain_local_points(array $in): array {
    $points=$in['points'];
    if(count($points)>512) throw new InvalidArgumentException('position_terrain_local_points_budget');
    $vertices=[];
    foreach($points as $p) {
        [$lat,$lon]=cms_position_geodesy_latlon($p);
        $h=cms_position_geodesy_number($p['height_m'],12000.0);
        if($h< -10000.0) throw new InvalidArgumentException('position_terrain_height_range');
        $vertices[]=['latitude'=>cms_position_geodesy_text($lat),'longitude'=>cms_position_geodesy_text($lon),
            'height_m'=>cms_position_geodesy_text($h)];
    }
    $r=cms_position_terrain_local_project($vertices,$in['origin'],true);
    $out=[];
    foreach($r['vertices'] as $v) $out[]=['state'=>$v===null?'outside-range':'ok','vector_m'=>$v??[]];
    return ['origin'=>$r['origin'],'points'=>$out];
}
// Regional metric mesh in a real local ENU frame, not flat lat/lon degrees.
// Only faces with complete data survive; compact their referenced vertices.
function cms_position_terrain_local_mesh(array $in): array {
    $mesh=cms_position_terrain_mesh(['terrain'=>$in['terrain']]);
    if($mesh['reference']['vertical_reference']!=='ellipsoidal')
        throw new InvalidArgumentException('position_terrain_ellipsoidal_required');
    if(count($mesh['faces'])>1024) throw new InvalidArgumentException('position_terrain_local_mesh_budget');
    $used=[];foreach($mesh['faces'] as $face) foreach($face as $id) $used[$id]=true;
    $indices=array_keys($used);sort($indices,SORT_NUMERIC);$mapping=[];$vertices=[];
    foreach($indices as $id) {$mapping[$id]=count($vertices);$vertices[]=$mesh['vertices'][$id];}
    $projected=cms_position_terrain_local_project($vertices,$in['origin']);
    $faces=[];foreach($mesh['faces'] as $f) $faces[]=['a'=>$mapping[$f['a']],'b'=>$mapping[$f['b']],'c'=>$mapping[$f['c']]];
    return ['algorithm'=>'wgs84-geodetic-ecef-enu-mesh-v1','reference'=>$mesh['reference'],'state'=>$mesh['state']]+
        $projected+['faces'=>$faces,'source_indices'=>$indices,'missing_cells'=>$mesh['missing_cells']];
}
