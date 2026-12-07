<?php
// SPDX-License-Identifier: MIT
// Deployment-owned adapter: no DB, actor, network, arbitrary PHP or HTML.
$number=static function(string $value): float {
    if(strlen($value)>32||!preg_match('/^[+-]?(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,15})?$/D',$value))
        throw new InvalidArgumentException('Invalid geometry decimal.');
    $v=(float)$value;
    if(!is_finite($v)) throw new InvalidArgumentException('Invalid geometry decimal.');
    return $v;
};
$text=static function(float $v): string {
    if(!is_finite($v)) throw new InvalidArgumentException('Invalid geometry result.');
    return number_format($v===0.0?0.0:$v,10,'.','');
};
return [
    'normalize'=>static function(array $in)use($number,$text):array {
        $v=$number($in['degrees']);
        // Keep the output inside the advertised half-open ranges after rounding.
        $unsigned=cms_geometry_angle(round(cms_geometry_angle($v),10));
        $signed=cms_geometry_signed_angle($unsigned);
        return ['unsigned'=>$text($unsigned),'signed'=>$text($signed)];
    },
    'normalize_exact'=>static function(array $in):array {
        // Unlike the display operation, do not round or normalize the rounded
        // unsigned result again before computing the signed convention.
        $v=cms_geometry_number_exact($in['degrees']);
        return ['unsigned'=>cms_geometry_exact_text(cms_geometry_angle($v)),
            'signed'=>cms_geometry_exact_text(cms_geometry_signed_angle($v))];
    },
    'separation'=>static function(array $in)use($number,$text):array {
        return ['degrees'=>$text(cms_geometry_spherical_separation(
            $number($in['longitude_a']),$number($in['latitude_a']),$number($in['longitude_b']),$number($in['latitude_b'])))];
    },
    'circle_points'=>static function(array $in)use($number,$text):array {
        if(count($in['angles'])>4096) throw new InvalidArgumentException('Geometry operation batch too large.');
        $radius=$number($in['radius']);$cx=$number($in['center_x']);$cy=$number($in['center_y']);$out=[];
        if($radius<0.0) throw new InvalidArgumentException('Invalid circle radius.');
        foreach($in['angles'] as $angle) {
            [$x,$y]=cms_geometry_circle_point($number($angle),$radius,$cx,$cy,10);
            $out[]=['x'=>$text($x),'y'=>$text($y)];
        }
        return ['points'=>$out];
    },
    'circular_partition'=>static function(array $in):array {
        if(count($in['starts'])>128||count($in['angles'])>4096) throw new InvalidArgumentException('geometry_partition');
        return cms_geometry_circular_partition(array_map('cms_geometry_number_exact',$in['starts']),
            array_map('cms_geometry_number_exact',$in['angles']),cms_geometry_number_exact($in['minimum_width']));
    },
    'vector_metrics'=>static function(array $in):array {
        $n=count($in['a']);return cms_geometry_vector_metrics(cms_geometry_vector($in['a'],$n),cms_geometry_vector($in['b'],$n));
    },
    'matrix_product'=>static function(array $in):array {
        $n=count($in['a']);
        if(!in_array($n,[2,3],true)) throw new InvalidArgumentException('geometry_dimension');
        return ['matrix'=>cms_geometry_matrix_text(cms_geometry_matmul(cms_geometry_matrix($in['a'],$n),cms_geometry_matrix($in['b'],$n)))];
    },
    'affine_transform'=>static function(array $in):array {
        $n=count($in['offset']);
        if(!in_array($n,[2,3],true)||count($in['points'])>4096) throw new InvalidArgumentException('geometry_dimension');
        return cms_geometry_affine(cms_geometry_matrix($in['matrix'],$n),cms_geometry_vector($in['offset'],$n),
            array_map(static fn($p)=>cms_geometry_vector($p,$n),$in['points']),$in['mode']);
    },
    'spherical_to_cartesian'=>static fn(array $in):array=>['vector'=>cms_geometry_vector_text(cms_geometry_spherical_to_cartesian(
        cms_geometry_spatial_number($in['longitude']),cms_geometry_spatial_number($in['latitude']),cms_geometry_spatial_number($in['radius'])))],
    'cartesian_to_spherical'=>static fn(array $in):array=>cms_geometry_cartesian_to_spherical(cms_geometry_vector($in['vector'],3)),
    'line_line_2d'=>static fn(array $in):array=>cms_geometry_line_line_2d(
        cms_geometry_vector($in['point_a'],2),cms_geometry_vector($in['direction_a'],2),
        cms_geometry_vector($in['point_b'],2),cms_geometry_vector($in['direction_b'],2)),
    'line_plane'=>static fn(array $in):array=>cms_geometry_line_plane(
        cms_geometry_vector($in['point'],3),cms_geometry_vector($in['direction'],3),
        cms_geometry_vector($in['plane_point'],3),cms_geometry_vector($in['normal'],3)),
    'plane_plane'=>static fn(array $in):array=>cms_geometry_plane_plane(
        cms_geometry_vector($in['point_a'],3),cms_geometry_vector($in['normal_a'],3),
        cms_geometry_vector($in['point_b'],3),cms_geometry_vector($in['normal_b'],3)),
    'line_sphere'=>static fn(array $in):array=>cms_geometry_line_sphere(
        cms_geometry_vector($in['point'],3),cms_geometry_vector($in['direction'],3),
        cms_geometry_vector($in['center'],3),cms_geometry_spatial_number($in['radius'])),
    'plane_sphere'=>static fn(array $in):array=>cms_geometry_plane_sphere(
        cms_geometry_vector($in['plane_point'],3),cms_geometry_vector($in['normal'],3),
        cms_geometry_vector($in['center'],3),cms_geometry_spatial_number($in['radius'])),
    'polygon_topology'=>static fn(array $in):array=>cms_geometry_polygon_topology($in),
    'polygon_clip_slab'=>static fn(array $in):array=>cms_geometry_polygon_clip_slab($in),
    'spherical_polygon_topology'=>static fn(array $in):array=>cms_geometry_spherical_polygon_topology($in),
    'line_ellipsoid'=>static fn(array $in):array=>cms_geometry_line_ellipsoid(
        cms_geometry_vector($in['point'],3),cms_geometry_vector($in['direction'],3),cms_geometry_vector($in['semi_axes'],3)),
    'sphere_tangent_cones'=>static fn(array $in):array=>cms_geometry_sphere_tangent_cones(
        cms_geometry_vector($in['source_center'],3),cms_geometry_vector($in['target_center'],3),
        cms_geometry_spatial_number($in['source_radius']),cms_geometry_spatial_number($in['occluder_radius']),
        cms_geometry_spatial_number($in['target_radius'])),
    'sampled_extrema'=>static fn(array $in):array=>cms_geometry_sampled_extrema($in['values']),
    'tangent_cone_contours'=>static fn(array $in):array=>cms_geometry_tangent_cone_contours(
        cms_geometry_vector($in['source_center'],3),cms_geometry_vector($in['occluder_center'],3),
        cms_geometry_spatial_number($in['source_radius']),cms_geometry_spatial_number($in['occluder_radius']),
        cms_geometry_vector($in['semi_axes'],3),$in['samples_per_cone']),
    'tangent_cone_contours_refined'=>static fn(array $in):array=>cms_geometry_tangent_cone_contours(
        cms_geometry_vector($in['source_center'],3),cms_geometry_vector($in['occluder_center'],3),
        cms_geometry_spatial_number($in['source_radius']),cms_geometry_spatial_number($in['occluder_radius']),
        cms_geometry_vector($in['semi_axes'],3),$in['samples_per_cone'],$in['refinement_depth']),
    'disc_overlap'=>static fn(array $in):array=>cms_geometry_disc_overlap(
        cms_geometry_spatial_number($in['radius_a']),cms_geometry_spatial_number($in['radius_b']),
        cms_geometry_spatial_number($in['center_distance'])),
    'mesh_camera'=>static fn(array $in):array=>cms_geometry_mesh_camera($in),
    'polar_points'=>static function(array $in):array {
        if(count($in['points'])>4096) throw new InvalidArgumentException('geometry_polar_budget');
        $cx=cms_geometry_spatial_number($in['center_x']);$cy=cms_geometry_spatial_number($in['center_y']);
        if(abs($cx)>1e6||abs($cy)>1e6) throw new InvalidArgumentException('geometry_polar_extent');
        $out=[];
        foreach($in['points'] as $point) {
            $a=cms_geometry_number_exact($point['angle_degrees']);$r=cms_geometry_spatial_number($point['radius']);
            if(abs($a)>3600||$r<0.0||$r>1e6) throw new InvalidArgumentException('geometry_polar_range');
            [$x,$y]=cms_geometry_circle_point(cms_geometry_angle($a),$r,$cx,$cy,8);
            $out[]=['x'=>cms_geometry_exact_text($x),'y'=>cms_geometry_exact_text($y)];
        }
        return ['points'=>$out];
    }
];
