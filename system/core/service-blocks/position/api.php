<?php
// SPDX-License-Identifier: MIT
return [
    'relief_overview'=>static fn(array $in):array=>['format'=>1,'id'=>'gebco-2025-10m-land',
        'columns'=>2160,'rows'=>1080,'bytes'=>1177604,
        'sha256'=>'708aa14591680af1c0eb030610c5665beddb933744ede37e1a934e78a902c532'],
    'instant'=>static fn(array $in):array=>cms_position_instant($in),
    'coordinate'=>static function(array $in):array {
        $max=cms_position_coordinate_limit($in['kind']);
        return ['value'=>number_format(cms_position_coordinate($in['value'],$max),8,'.','')];
    },
    'civil_day'=>static fn(array $in):array=>cms_position_civil_day($in['date'],$in['zone']),
    'utc'=>static fn(array $in):array=>['timestamp'=>cms_position_timestamp($in['utc'])],
    'zone'=>static fn(array $in):array=>['zone'=>cms_position_zone($in['zone'])->getName()],
    'local'=>static fn(array $in):array=>cms_position_local($in['utc'],cms_position_zone($in['zone'])),
    'coordinate_exact'=>static fn(array $in):array=>['value'=>cms_position_coordinate_exact($in['kind'],$in['value'],$in['encoding'])],
    'ellipsoid'=>static function(array $in):array {
        $m=cms_position_geodesy_ellipsoid($in['ellipsoid']);
        return ['semi_major_m'=>cms_position_geodesy_text($m['a']),'semi_minor_m'=>cms_position_geodesy_text($m['b']),
            'inverse_flattening'=>cms_position_geodesy_text($m['rf']),'eccentricity_squared'=>cms_position_geodesy_text($m['e2'])];
    },
    'geodetic_to_ecef'=>static function(array $in):array {
        [$lat,$lon]=cms_position_geodesy_latlon($in);
        return ['vector_m'=>cms_position_geodesy_vector_text(cms_position_geodesy_geodetic_xyz(cms_position_geodesy_ellipsoid($in['ellipsoid']),
            $lat,$lon,cms_position_geodesy_height($in['height_m'])))];
    },
    'ecef_to_geodetic'=>static fn(array $in):array=>cms_position_geodesy_xyz_geodetic(
        cms_position_geodesy_ellipsoid($in['ellipsoid']),cms_position_geodesy_xyz($in['vector_m'])),
    'ecef_to_geocentric'=>static function(array $in):array {
        $r=cms_position_geodesy_spherical(cms_position_geodesy_xyz($in['vector_m']));
        return ['radius_m'=>$r['radius'],'latitude'=>$r['latitude'],
            'longitude'=>$r['longitude']===null?null:cms_position_geodesy_text(cms_position_geodesy_angle((float)$r['longitude']))];
    },
    'geocentric_to_ecef'=>static function(array $in):array {
        [$lat,$lon]=cms_position_geodesy_latlon($in);$r=cms_position_geodesy_number($in['radius_m'],2e8);
        if($r<0.0) throw new InvalidArgumentException('position_radius');
        return ['vector_m'=>cms_core_api_call('block.geometry.spherical_to_cartesian',
            ['latitude'=>cms_position_geodesy_text($lat),'longitude'=>cms_position_geodesy_text($lon),'radius'=>cms_position_geodesy_text($r)],null,1)['vector']];
    },
    'local_frame'=>static fn(array $in):array=>cms_position_geodesy_local_frame($in),
    'local_frame_points'=>static fn(array $in):array=>cms_position_geodesy_local_frame_points($in),
    'geodesic_inverse'=>static fn(array $in):array=>cms_position_geodesy_geodesic_inverse($in),
    'geodesic_direct'=>static fn(array $in):array=>cms_position_geodesy_geodesic_direct($in),
    'project'=>static fn(array $in):array=>cms_position_geodesy_project($in),
    'unproject'=>static fn(array $in):array=>cms_position_geodesy_unproject($in),
    'standard_grid'=>static fn(array $in):array=>cms_position_geodesy_grid($in),
    'split_antimeridian'=>static fn(array $in):array=>cms_position_geodesy_split_antimeridian($in),
    'helmert'=>static fn(array $in):array=>cms_position_geodesy_helmert($in),
    'propagate_ecef'=>static fn(array $in):array=>cms_position_geodesy_propagate($in),
    'geoid_heights'=>static fn(array $in):array=>cms_position_geodesy_geoid_heights($in),
    'geographic_bounds'=>static fn(array $in):array=>cms_position_geodesy_bounds($in),
    'split_geodesic_antimeridian'=>static fn(array $in):array=>cms_position_geodesy_split_antimeridian($in,$in['ellipsoid']),
    'polygon_metrics'=>static fn(array $in):array=>cms_position_geodesy_polygon_metrics($in),
    'reference_catalog'=>static fn(array $in):array=>cms_position_geodesy_reference_catalog(),
    'registered_frame_transform'=>static fn(array $in):array=>cms_position_geodesy_registered_transform($in),
    'polygon_topology'=>static fn(array $in):array=>cms_position_geodesy_polygon_topology($in),
    'split_polygon_antimeridian'=>static fn(array $in):array=>cms_position_geodesy_split_polygon($in),
    'great_circle_polygon_topology'=>static fn(array $in):array=>cms_position_geodesy_great_circle_polygon($in),
    'geodesic_polygon_preview'=>static fn(array $in):array=>cms_position_geodesy_geodesic_polygon_preview($in),
    'local_vectors'=>static fn(array $in):array=>cms_position_geodesy_local_vectors($in),
    'time_scales'=>static fn(array $in):array=>cms_position_time_scales($in),
    'ellipsoid_line'=>static fn(array $in):array=>cms_position_geodesy_ellipsoid_line($in),
    'tangent_cone_contours'=>static fn(array $in):array=>cms_position_geodesy_tangent_cone_contours($in),
    'tangent_cone_contours_refined'=>static fn(array $in):array=>cms_position_geodesy_tangent_cone_contours($in),
    'terrain_heights'=>static fn(array $in):array=>cms_position_terrain_heights($in),
    'terrain_horizon'=>static fn(array $in):array=>cms_position_terrain_horizon($in),
    'terrain_mosaic'=>static fn(array $in):array=>cms_position_terrain_mosaic($in),
    'terrain_region_plan'=>static fn(array $in):array=>cms_position_terrain_region_plan($in),
    'terrain_region_mesh'=>static fn(array $in):array=>cms_position_terrain_region_mesh($in),
    'terrain_region_view_mesh'=>static fn(array $in):array=>cms_position_terrain_region_view_mesh($in),
    'terrain_region_route_section'=>static fn(array $in):array=>cms_position_terrain_region_route_section($in),
    'terrain_region_cross_sections'=>static fn(array $in):array=>cms_position_terrain_region_cross_sections($in),
    'terrain_normalize'=>static fn(array $in):array=>cms_position_terrain_normalize($in),
    'terrain_section'=>static fn(array $in):array=>cms_position_terrain_section($in),
    'terrain_mesh'=>static fn(array $in):array=>cms_position_terrain_mesh($in),
    'terrain_route_section'=>static fn(array $in):array=>cms_position_terrain_route_section($in),
    'terrain_contours'=>static fn(array $in):array=>cms_position_terrain_contours($in),
    'web_map_tiles'=>static fn(array $in):array=>cms_position_web_map_tiles($in),
    'terrain_cross_sections'=>static fn(array $in):array=>cms_position_terrain_cross_sections($in),
    'terrain_local_mesh'=>static fn(array $in):array=>cms_position_terrain_local_mesh($in),
    'terrain_local_points'=>static fn(array $in):array=>cms_position_terrain_local_points($in),
    'web_map_project_points'=>static fn(array $in):array=>cms_position_web_map_project_points($in),
    'terrain_region_ray_checks'=>static fn(array $in):array=>cms_position_terrain_region_ray_checks($in),
    'terrain_region_horizon'=>static fn(array $in):array=>cms_position_terrain_region_horizon($in),
    'terrain_region_surface_metrics'=>static fn(array $in):array=>cms_position_terrain_region_surface_metrics($in),
];
