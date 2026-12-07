<?php
// SPDX-License-Identifier: MIT

// Axis-aligned abstract ellipsoid at the coordinate origin. Reduce to the
// existing unit sphere solver, then restore units and signed distances.
function cms_geometry_line_ellipsoid(array $p,array $u,array $axes): array {
    $small=min($axes);$large=max($axes);
    if($small<1e-6||$large/$small>1e6) throw new InvalidArgumentException('geometry_ellipsoid_axes');
    $u=cms_geometry_unit($u);
    $q=array_map(static fn($v,$a)=>$v/$a,$p,$axes);
    $w=array_map(static fn($v,$a)=>$v/$a,$u,$axes);
    $scale=cms_geometry_norm($w);$qnorm=cms_geometry_norm($q);
    if($qnorm>1e5) throw new InvalidArgumentException('geometry_ellipsoid_conditioning');
    $direction=cms_geometry_unit($w);
    $radial=cms_geometry_norm(cms_geometry_cross($q,$direction));
    $band=max(1e-12,32*PHP_FLOAT_EPSILON*max(1.0,$qnorm));
    $empty=static fn(string $state):array=>['state'=>$state,'points'=>[],'distances'=>[]];
    // Do not certify even a seemingly exact tangent.
    if(abs($radial-1.0)<=$band) return $empty('near-tangent');
    $hit=cms_geometry_line_sphere($q,$direction,[0.0,0.0,0.0],1.0);
    if($hit['state']==='disjoint'&&$radial>1.0) return $empty('disjoint');
    if($hit['state']!=='two-points'||$radial>=1.0) return $empty('indeterminate-conditioning');
    $points=[];$distances=[];
    foreach($hit['points'] as $i=>$v) {
        $x=array_map('floatval',$v);
        if(abs(cms_geometry_norm($x)-1.0)>max(1e-11,4*$band)) return $empty('indeterminate-conditioning');
        $points[]=cms_geometry_vector_text(array_map(static fn($c,$axis)=>$c*$axis,$x,$axes));
        $distances[]=cms_geometry_exact_text((float)$hit['distances'][$i]/$scale);
    }
    return ['state'=>'two-points','points'=>$points,'distances'=>$distances];
}

// Finite-sphere common tangent cones, centred on the smaller occluding
// sphere, in one Cartesian frame and one unit. No Earth or light-time model.
function cms_geometry_cone_sphere_state(float $margin,float $radius,float $eps): string {
    if(abs($margin-$radius)<=$eps||abs($margin+$radius)<=$eps) return 'near-contact';
    if($margin>$radius) return 'contained';
    if($margin< -$radius) return 'disjoint';
    return 'partial';
}
function cms_geometry_sphere_tangent_basis(array $source,float $rs,float $ro): array {
    $l=cms_geometry_norm($source);
    if($ro<=0.0||$rs<=$ro||$l<=$rs+$ro)
        throw new InvalidArgumentException('geometry_tangent_cones_domain');
    $si=($rs-$ro)/$l;$so=($rs+$ro)/$l;
    if($si<1e-12||$so>=1.0-1e-12) throw new InvalidArgumentException('geometry_tangent_cones_conditioning');
    $ci=sqrt((1.0-$si)*(1.0+$si));$co=sqrt((1.0-$so)*(1.0+$so));
    $axis=cms_geometry_scale(cms_geometry_unit($source),-1.0);
    return [$l,$si,$so,$ci,$co,$axis];
}
function cms_geometry_sphere_tangent_cones(array $source,array $target,float $rs,float $ro,float $rt): array {
    if($rt<0.0) throw new InvalidArgumentException('geometry_tangent_cones_domain');
    [$l,$si,$so,$ci,$co,$axis]=cms_geometry_sphere_tangent_basis($source,$rs,$ro);
    $range=cms_geometry_norm($target);
    $x=cms_geometry_dot($target,$axis);$rho=cms_geometry_norm(cms_geometry_cross($target,$axis));
    $apex=$ro/$si;
    // Engineering band, not a certified floating-point or model error bound.
    $eps=max(1e-12,64.0*PHP_FLOAT_EPSILON*max($l,$range,$rs,$ro,$rt));
    $out=['source_distance'=>cms_geometry_exact_text($l),'axial_distance'=>cms_geometry_exact_text($x),
        'radial_distance'=>cms_geometry_exact_text($rho),'inner_apex_distance'=>cms_geometry_exact_text($apex),
        'inner_half_angle_degrees'=>cms_geometry_exact_text(rad2deg(asin($si))),
        'outer_half_angle_degrees'=>cms_geometry_exact_text(rad2deg(asin($so))),
        'contact_band'=>cms_geometry_exact_text($eps),
        'domain'=>'outside-forward-domain','inner_region'=>'undetermined','inner_margin'=>null,'outer_margin'=>null,
        'inner_state'=>'not-evaluated','outer_state'=>'not-evaluated'];
    // Restrict to a target sphere wholly beyond the occluding sphere.
    // Avoid interpreting backward cone extensions or apex-spanning spheres.
    if($x-$rt<=$ro+$eps) return $out;
    $outer=$ro+$x*$so-$rho*$co;
    $out['domain']='forward';
    $out['outer_margin']=cms_geometry_exact_text($outer);
    $out['outer_state']=cms_geometry_cone_sphere_state($outer,$rt,$eps);
    if(abs($x-$apex)<=$rt+$eps) {$out['inner_region']='apex-spanning';return $out;}
    $inner=abs($ro-$x*$si)-$rho*$ci;
    $out['inner_region']=$x<$apex?'umbra':'antumbra';
    $out['inner_margin']=cms_geometry_exact_text($inner);
    $out['inner_state']=cms_geometry_cone_sphere_state($inner,$rt,$eps);
    return $out;
}
