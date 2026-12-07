<?php
// SPDX-License-Identifier: MIT


// Fixed-instant physical angular loci, not astrological interpretations.
// Earth dimensions and geographic coordinates belong to Position; generic
// plane/sphere intersection and affine transformations belong to Geometry.
function cms_astronomy_cartography_options(array $in): array {
    $mode=$in['mode'];$n=$in['samples_per_arc'];
    if(!in_array($mode,['geocentric','topocentric-geometric'],true)||$n<12||$n>180)
        throw new CmsAstronomyInput('invalid_angular_loci_options');
    $r=cms_core_api_call('block.position.coordinate_exact',
        ['kind'=>'latitude','value'=>$in['latitude_limit_degrees'],'encoding'=>'binary64'],null,1);
    $limit=(float)$r['value'];
    if($limit<1.0||$limit>89.999) throw new CmsAstronomyInput('invalid_angular_loci_latitude_band');
    $step=cms_astronomy_cartography_distance($in['max_arc_step_m']??null);
    if($step!==null&&($step<1.0||$step>2e7)) throw new CmsAstronomyInput('invalid_angular_loci_step');
    return ['mode'=>$mode,'limit'=>$limit,'samples'=>$n,'step'=>$step];
}
function cms_astronomy_cartography_distance(?string $raw): ?float {
    if($raw===null) return null;
    if(strlen($raw)>40||!preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,24})?(?:[eE][+-]?[0-9]{1,3})?$/D',$raw))
        throw new CmsAstronomyInput('invalid_angular_loci_distance');
    $d=(float)$raw;
    if(!is_finite($d)||$d<=0.0||$d>1e12) throw new CmsAstronomyInput('invalid_angular_loci_distance');
    return $d;
}
function cms_astronomy_cartography_frame(array $opts): array {
    $m=cms_core_api_call('block.position.ellipsoid',['ellipsoid'=>'WGS84'],null,1);
    $a=(float)$m['semi_major_m'];$b=(float)$m['semi_minor_m'];
    $ground=$a*$a/$b; // largest WGS84 principal radius of curvature
    if($opts['mode']==='geocentric') {
        return ['a'=>1.0,'b'=>1.0,'cap_z'=>sin(deg2rad($opts['limit'])),'ground_radius_m'=>$ground,'meridian_radius_m'=>$ground];
    }
    $v=cms_core_api_call('block.position.geodetic_to_ecef',['ellipsoid'=>'WGS84',
        'latitude'=>cms_astronomy_decimal($opts['limit']),'longitude'=>'0','height_m'=>'0'],null,1);
    return ['a'=>$a,'b'=>$b,'cap_z'=>(float)$v['vector_m'][2]/$b,'ground_radius_m'=>$a,'meridian_radius_m'=>$ground];
}
function cms_astronomy_cartography_vector(array $v): array {
    return array_map('cms_astronomy_decimal',$v);
}
function cms_astronomy_cartography_longitude(float $value): string {
    $r=cms_core_api_call('block.geometry.normalize_exact',['degrees'=>cms_astronomy_decimal($value)],null,1);
    return $r['signed'];
}
// Each direction defines one horizon plane and one meridian plane on the
// normalized sphere. Map vertices, exact seam roots and pairwise crossings
// all use these same constraints. Position owns the ellipsoid mapping.
function cms_astronomy_cartography_model(array $in,array $opts,array $frame): array {
    $sky=cms_astronomy_cartography_sky($in);$gast=cms_astronomy_window_angle($in['gast_degrees']);
    $a=$frame['a'];$b=$frame['b'];$d=$sky['distance'];
    $topo=$opts['mode']==='topocentric-geometric';
    if($topo&&($d===null||$d*1000.0<=$a)) throw new CmsAstronomyInput('invalid_angular_loci_distance');
    $decl=deg2rad($sky['dec']);$cx=cos($decl);$sz=sin($decl);
    if(abs($cx)<=1e-12) return ['axial'=>true,'longitude'=>null];
    $lon=cms_astronomy_cartography_longitude($sky['ra']-$gast);
    $lambda=deg2rad((float)$lon);$cl=cos($lambda);$sl=sin($lambda);
    // r=diag(a,a,b)q, |q|=1; tangent visibility reduces to
    // p dot q=a/D, p=(cos(dec),0,a/b*sin(dec)), D metres.
    // In the geocentric convention q is a unit surface normal, level zero.
    $normal=[$cx,0.0,$a/$b*$sz];$level=$topo?$a/($d*1000.0):0.0;
    $plane=abs($normal[0])>=abs($normal[2])?[$level/$normal[0],0.0,0.0]:[0.0,0.0,$level/$normal[2]];
    $section=cms_core_api_call('block.geometry.plane_sphere',[
        'plane_point'=>cms_astronomy_cartography_vector($plane),
        'normal'=>cms_astronomy_cartography_vector($normal),'center'=>['0','0','0'],'radius'=>'1'],null,1);
    $out=['axial'=>false,'longitude'=>$lon,'cl'=>$cl,'sl'=>$sl,'section'=>$section,
        'meridian'=>['point'=>['0','0','0'],'normal'=>cms_astronomy_cartography_vector([-$sl,$cl,0.0])]];
    if($section['state']==='circle') {
        [$nx,,$nz]=array_map('floatval',$section['normal']);
        [$ox,,$oz]=array_map('floatval',$section['center']);
        $out['nx']=$nx;$out['nz']=$nz;$out['ox']=$ox;$out['oz']=$oz;$out['r']=(float)$section['radius'];
        $out['horizon']=['point'=>cms_astronomy_cartography_vector([$ox*$cl,$ox*$sl,$oz]),
            'normal'=>cms_astronomy_cartography_vector([$nx*$cl,$nx*$sl,$nz])];
    }
    return $out;
}
function cms_astronomy_cartography_plane_roots(array $a,array $b): array {
    $line=cms_core_api_call('block.geometry.plane_plane',[
        'point_a'=>$a['point'],'normal_a'=>$a['normal'],'point_b'=>$b['point'],'normal_b'=>$b['normal']],null,1);
    if($line['state']!=='line') return ['state'=>$line['state'],'points'=>[]];
    try {
        $r=cms_core_api_call('block.geometry.line_sphere',[
            'point'=>$line['point'],'direction'=>$line['direction'],'center'=>['0','0','0'],'radius'=>'1'],null,1);
    } catch(InvalidArgumentException $e) {return ['state'=>'indeterminate-conditioning','points'=>[]];}
    return ['state'=>$r['state'],'points'=>$r['points']];
}
function cms_astronomy_cartography_geographic(array $vectors,array $opts,array $frame): array {
    if(!$vectors) return [];
    $topo=$opts['mode']==='topocentric-geometric';
    // Vectors are on the normalized sphere; scale once through Geometry.
    if($topo) $vectors=cms_core_api_call('block.geometry.affine_transform',[
        'matrix'=>[[cms_astronomy_decimal($frame['a']),'0','0'],['0',cms_astronomy_decimal($frame['a']),'0'],
            ['0','0',cms_astronomy_decimal($frame['b'])]],
        'offset'=>['0','0','0'],'points'=>$vectors,'mode'=>'forward'],null,1)['points'];
    $rows=array_map(static fn(array $v):array=>$topo?['ellipsoid'=>'WGS84','vector_m'=>$v]:['vector_m'=>$v],$vectors);
    $geographic=cms_core_api_read_many($topo?'block.position.ecef_to_geodetic':'block.position.ecef_to_geocentric',$rows);
    $out=[];
    foreach($geographic as $p) {
        if($p['latitude']===null||$p['longitude']===null||abs((float)$p['latitude'])>$opts['limit']+1e-7||
            ($topo&&abs((float)$p['height_m'])>1e-5)) throw new CmsAstronomyUnavailable('angular_loci_conditioning');
        $out[]=['latitude'=>$p['latitude'],'longitude'=>$p['longitude']];
    }
    return $out;
}
function cms_astronomy_cartography_branch(array $m,array $q,string $kind): bool {
    [$x,$y,]=array_map('floatval',$q);
    $localX=$m['cl']*$x+$m['sl']*$y;$localY=-$m['sl']*$x+$m['cl']*$y;
    $eps=1e-10;
    return match($kind) {'rise'=>$localY<= $eps,'set'=>$localY>=-$eps,
        'upper_meridian'=>$localX>=-$eps,'lower_meridian'=>$localX<=$eps,
        default=>throw new CmsAstronomyInput('invalid_angular_locus_kind')};
}
function cms_astronomy_cartography_sampling(array $opts,float $lengthBound): array {
    $target=$opts['step'];$n=$opts['samples'];
    if($target!==null) $n=min($n,max(1,(int)ceil($lengthBound/$target)));
    $bound=$lengthBound/$n;
    return ['intervals'=>$n,'state'=>$target===null?'fixed':($bound<=$target*(1+1e-12)?'target-met':'budget-limited'),
        'bound'=>$bound];
}
