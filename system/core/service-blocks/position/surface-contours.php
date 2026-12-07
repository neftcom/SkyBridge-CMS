<?php
// SPDX-License-Identifier: MIT

// Position owns the Earth model and geodetic coordinates; Geometry solves
// the intersection. No duplicate ellipsoid root algorithm.
function cms_position_geodesy_ellipsoid_line(array $in): array {
    $m=cms_position_geodesy_ellipsoid($in['ellipsoid']);
    $a=cms_position_geodesy_text($m['a']);$b=cms_position_geodesy_text($m['b']);
    $r=cms_core_api_call('block.geometry.line_ellipsoid',[
        'point'=>$in['point_m'],'direction'=>$in['direction'],'semi_axes'=>[$a,$a,$b]],null,1);
    $points=[];
    foreach($r['points'] as $i=>$xyz) {
        $geo=cms_position_geodesy_surface_point($m,$xyz,$r['distances'][$i]);
        if($geo===null) return ['ellipsoid'=>$in['ellipsoid'],'state'=>'indeterminate-conditioning','points'=>[]];
        $points[]=$geo;
    }
    return ['ellipsoid'=>$in['ellipsoid'],'state'=>$r['state'],'points'=>$points];
}
// Shared inverse surface check for line hits and sampled contour rays.
function cms_position_geodesy_surface_point(array $m,array $xyz,string $distance): ?array {
    $geo=cms_position_geodesy_xyz_geodetic($m,array_map('floatval',$xyz));
    if(abs((float)$geo['height_m'])>0.001) return null;
    return ['vector_m'=>$xyz,'distance_m'=>$distance]+$geo;
}
function cms_position_geodesy_tangent_cone_contours(array $in): array {
    $m=cms_position_geodesy_ellipsoid($in['ellipsoid']);
    $a=cms_position_geodesy_text($m['a']);$b=cms_position_geodesy_text($m['b']);
    $request=['source_center'=>$in['source_center_m'],'occluder_center'=>$in['occluder_center_m'],
        'source_radius'=>$in['source_radius_m'],'occluder_radius'=>$in['occluder_radius_m'],
        'semi_axes'=>[$a,$a,$b],'samples_per_cone'=>$in['samples_per_cone']];
    $refined=isset($in['refinement_depth']);
    $r=$refined?cms_core_api_call('block.geometry.tangent_cone_contours_refined',
        $request+['refinement_depth'=>$in['refinement_depth']],null,1):
        cms_core_api_call('block.geometry.tangent_cone_contours',$request,null,1);
    $contours=[];
    foreach($r['contours'] as $cone) {
        $rays=[];
        foreach($cone['rays'] as $ray) {
            $state=$ray['state'];$branch=$ray['branch'];$points=[];
            if($state==='hit') {
                $geo=cms_position_geodesy_surface_point($m,$ray['point'],$ray['distance']);
                if($geo===null) {$state='indeterminate-conditioning';$branch=null;}
                else $points[]=$geo;
            }
            $rays[]=['azimuth_degrees'=>$ray['azimuth_degrees'],'state'=>$state,'branch'=>$branch,'points'=>$points];
        }
        $out=['kind'=>$cone['kind'],'slope_degrees'=>$cone['slope_degrees'],
            'reference_radius_m'=>$cone['reference_radius'],'rays'=>$rays];
        if($refined) $out+=['evaluations'=>$cone['evaluations'],'transition_brackets'=>$cone['transition_brackets'],
            'paths'=>cms_position_geodesy_contour_paths($rays)];
        $contours[]=$out;
    }
    $out=['ellipsoid'=>$in['ellipsoid'],'coverage'=>$r['coverage'],'samples_per_cone'=>$r['samples_per_cone'],
        'axis'=>$r['axis'],'basis_u'=>$r['basis_u'],'basis_v'=>$r['basis_v'],'contours'=>$contours];
    if($refined) $out+=['refinement_depth'=>$r['refinement_depth'],'transition_step_degrees'=>$r['transition_step_degrees'],
        'path_model'=>'sampled-linear-lonlat-preview'];
    return $out;
}
// Display paths use the existing geographic seam splitter. They are NOT
// additional physical cone hits. Break at missing rays, branch changes,
// poles and ambiguous longitude spans; retain the raw rays separately.
function cms_position_geodesy_contour_paths(array $rays): array {
    $points=[];
    foreach($rays as $ray) {
        $q=$ray['points'][0]??null;
        $points[]=($ray['state']==='hit'&&$ray['branch']!==null&&$q!==null&&$q['longitude']!==null&&
            abs((float)$q['latitude'])<90.0)?['branch'=>$ray['branch'],
                'coordinate'=>['latitude'=>$q['latitude'],'longitude'=>$q['longitude']]]:null;
    }
    $n=count($points);if(!$n) return [];
    $connect=static fn(?array $a,?array $b):bool=>$a!==null&&$b!==null&&$a['branch']===$b['branch']&&
        abs((float)$a['coordinate']['longitude']-(float)$b['coordinate']['longitude'])!==180.0;
    // Prefer original azimuth order when the final-to-first edge is cut.
    $cut=$connect($points[$n-1],$points[0])?null:$n-1;
    if($cut===null) for($i=0;$i<$n-1;++$i)
        if(!$connect($points[$i],$points[$i+1])) {$cut=$i;break;}
    $paths=[];$run=[];$previous=null;
    $emit=static function(array $run)use(&$paths):void {
        if(!$run) return;
        $branch=$run[0]['branch'];$coordinates=[];
        foreach($run as $q) {
            $v=$q['coordinate'];
            if(!$coordinates||end($coordinates)!==$v) $coordinates[]=$v;
        }
        $parts=count($coordinates)===1?[$coordinates]:
            cms_position_geodesy_split_antimeridian(['points'=>$coordinates])['parts'];
        foreach($parts as $part) $paths[]=['branch'=>$branch,'points'=>$part];
    };
    // A fully connected cyclic sample can retain the last-to-first display
    // segment; it is still a polyline preview, never a certified region.
    $count=$cut===null?$n+1:$n;$start=$cut===null?0:($cut+1)%$n;
    for($i=0;$i<$count;++$i) {
        $q=$points[($start+$i)%$n];
        if(!$connect($previous,$q)) {$emit($run);$run=[];}
        if($q!==null) $run[]=$q;
        $previous=$q;
    }
    $emit($run);return $paths;
}
