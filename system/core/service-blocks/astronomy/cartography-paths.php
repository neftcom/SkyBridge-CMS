<?php
// SPDX-License-Identifier: MIT
// Exact intersections of the horizon plane with the antimeridian plane.
// Keep only x<0 roots and the selected half arc. The latitude band is
// clipped before sampling; t is the original circle parameter, not latitude.
function cms_astronomy_cartography_seams(array $model,array $opts,array $frame,float $start,float $end): array {
    $roots=cms_astronomy_cartography_plane_roots($model['horizon'],['point'=>['0','0','0'],'normal'=>['0','1','0']]);
    $state=$roots['state'];
    $out=['state'=>'exact','rise'=>[],'set'=>[]];
    if($state==='coincident') {$out['state']='coincident';return $out;}
    if(in_array($state,['parallel','disjoint'],true)) return $out;
    if(!in_array($state,['two-points','tangent'],true)) {$out['state']='indeterminate';return $out;}
    $selected=[];$params=[];
    foreach($roots['points'] as $q) {
        [$x,$y,$z]=array_map('floatval',$q);
        if($x>=0.0||abs($z)>$frame['cap_z']+1e-12) continue;
        $lx=$model['cl']*$x+$model['sl']*$y;$ly=-$model['sl']*$x+$model['cl']*$y;
        $cosComponent=-$model['nz']*($lx-$model['ox'])+$model['nx']*($z-$model['oz']);
        $t=atan2(abs($ly),$cosComponent);
        if($t<$start-1e-10||$t>$end+1e-10) continue;
        $t=max($start,min($end,$t));
        $selected[]=cms_astronomy_cartography_vector([$x,0.0,$z]);
        $params[]=['t'=>$t,'ly'=>$ly];
    }
    $rows=cms_astronomy_cartography_geographic($selected,$opts,$frame);
    foreach($rows as $i=>$p) {
        $p['longitude']='-180';$t=$params[$i]['t'];$ly=$params[$i]['ly'];
        if($ly<=1e-10) $out['rise'][]=['t'=>$t,'point'=>$p];
        if($ly>=-1e-10) $out['set'][]=['t'=>$t,'point'=>$p];
    }
    return $out;
}
function cms_astronomy_cartography_line(string $kind,string $state,array $vertices=[],?array $sampling=null,
    array $params=[],array $seams=[],string $seamState='exact'): array {
    $parts=[];
    if(count($vertices)>=2&&$seamState!=='indeterminate') {
        $nodes=[];
        foreach($vertices as $i=>$v) $nodes[]=['t'=>$params[$i]??(float)$i,'point'=>$v];
        foreach($seams as $root) {
            $found=false;
            foreach($nodes as &$node) if(abs($node['t']-$root['t'])<=1e-12) {
                $node=$root;$found=true;break;
            }
            unset($node);
            if(!$found) $nodes[]=$root;
        }
        usort($nodes,static fn($a,$b)=>$a['t']<=>$b['t']);
        $draw=array_column($nodes,'point');$exactLat=[];
        foreach($draw as &$v) {
            // If the complete constraint lies on the seam, numerical
            // longitude residue cannot define a different branch.
            if($seamState==='coincident'&&abs(abs((float)$v['longitude'])-180.0)<1e-8) $v['longitude']='-180';
            if(abs((float)$v['longitude'])===180.0) $exactLat[]=(float)$v['latitude'];
        }
        unset($v);
        try {$parts=cms_core_api_call('block.position.split_antimeridian',['points'=>$draw],null,1)['parts'];}
        catch(InvalidArgumentException|DomainException $e) {$seamState='indeterminate';}
        // Never accept an interpolated seam point as a physical root.
        foreach($parts as $part) foreach($part as $v) if(abs((float)$v['longitude'])===180.0) {
            $ok=false;foreach($exactLat as $lat) if(abs($lat-(float)$v['latitude'])<=1e-9) {$ok=true;break;}
            if(!$ok) $seamState='indeterminate';
        }
        if($seamState==='indeterminate') $parts=[];
    }
    return ['kind'=>$kind,'state'=>$state,'vertices'=>$vertices,'parts'=>$parts,
        'sample_intervals'=>$sampling['intervals']??0,'sampling_state'=>$sampling['state']??'not-applicable',
        'max_arc_step_bound_m'=>$sampling===null?null:cms_astronomy_decimal($sampling['bound']),
        'seam_state'=>$vertices?$seamState:'not-applicable'];
}
function cms_astronomy_cartography_map(array $in,array $opts,array $frame): array {
    $m=cms_astronomy_cartography_model($in,$opts,$frame);
    $limit=$opts['limit'];$cap=$frame['cap_z'];
    $result=['algorithm'=>'fixed-instant-angular-loci-v2','mode'=>$opts['mode'],
        'coordinate_frame'=>'WGS84-geodetic','latitude_limit_degrees'=>cms_astronomy_decimal($limit),
        'samples_per_arc'=>$opts['samples'],'requested_max_arc_step_m'=>$opts['step']===null?null:cms_astronomy_decimal($opts['step']),
        'submeridian_longitude'=>$m['longitude'],'seam_policy'=>'analytic-physical-seam-v1','lines'=>[]];
    if($m['axial']) {
        foreach(['rise','set','upper_meridian','lower_meridian'] as $kind)
            $result['lines'][]=cms_astronomy_cartography_line($kind,'indeterminate-axis');
        return $result;
    }
    if(!isset($m['horizon'])) {
        foreach(['rise','set'] as $kind) $result['lines'][]=cms_astronomy_cartography_line($kind,'indeterminate-section');
    } else {
        $nx=$m['nx'];$nz=$m['nz'];$ox=$m['ox'];$oz=$m['oz'];$r=$m['r'];$cl=$m['cl'];$sl=$m['sl'];
        $amp=$r*$nx;$hi=$oz+$amp;$lo=$oz-$amp;
        if($lo>=$cap||$hi<=-$cap) {
            foreach(['rise','set'] as $kind) $result['lines'][]=cms_astronomy_cartography_line($kind,'outside-latitude-band');
        } else {
            $start=$hi<=$cap?0.0:acos(max(-1.0,min(1.0,($cap-$oz)/$amp)));
            $end=$lo>=-$cap?M_PI:acos(max(-1.0,min(1.0,(-$cap-$oz)/$amp)));
            if($end-$start<=1e-12) {
                foreach(['rise','set'] as $kind) $result['lines'][]=cms_astronomy_cartography_line($kind,'indeterminate-band-contact');
            } else {
                // For a small circle |dq/dt|=r. The affine ellipsoid has
                // operator norm a; the inverse normal map is bounded by
                // the maximum principal radius. This bounds surface step,
                // not error of a particular display projection.
                $sampling=cms_astronomy_cartography_sampling($opts,$frame['ground_radius_m']*$r*($end-$start));
                $n=$sampling['intervals'];$points=[];$params=[];
                foreach([-1,1] as $side) for($i=0;$i<=$n;$i++) {
                    $t=$i===0?$start:($i===$n?$end:$start+($end-$start)*$i/$n);
                    $s=$t===0.0||$t===M_PI?0.0:sin($t);
                    $points[]=cms_astronomy_cartography_vector([cos($t),$side*$s,0.0]);
                    if($side===-1) $params[]=$t;
                }
                $matrix=[[-$r*$nz*$cl,-$r*$sl,$nx*$cl],[-$r*$nz*$sl,$r*$cl,$nx*$sl],[$r*$nx,0.0,$nz]];
                $vectors=cms_core_api_call('block.geometry.affine_transform',[
                    'matrix'=>array_map('cms_astronomy_cartography_vector',$matrix),
                    'offset'=>cms_astronomy_cartography_vector([$ox*$cl,$ox*$sl,$oz]),
                    'points'=>$points,'mode'=>'forward'],null,1)['points'];
                $vertices=cms_astronomy_cartography_geographic($vectors,$opts,$frame);
                $seams=cms_astronomy_cartography_seams($m,$opts,$frame,$start,$end);
                $state=$start===0.0&&$end===M_PI?'sampled':'latitude-clipped';
                $result['lines'][]=cms_astronomy_cartography_line('rise',$state,array_slice($vertices,0,$n+1),$sampling,$params,$seams['rise'],$seams['state']);
                $result['lines'][]=cms_astronomy_cartography_line('set',$state,array_slice($vertices,$n+1,$n+1),$sampling,$params,$seams['set'],$seams['state']);
            }
        }
    }
    // A meridian step is bounded by the maximum meridional curvature
    // radius. For both conventions use the WGS84 maximum (a^2/b).
    $sampling=cms_astronomy_cartography_sampling($opts,$frame['meridian_radius_m']*deg2rad(2*$limit));
    $n=$sampling['intervals'];$lon=$m['longitude'];
    foreach(['upper_meridian'=>$lon,'lower_meridian'=>cms_astronomy_cartography_longitude((float)$lon+180.0)] as $kind=>$meridian) {
        $vertices=[];
        for($i=0;$i<=$n;$i++) {
            $lat=$i===$n?$limit:-$limit+2*$limit*$i/$n;
            $vertices[]=['latitude'=>cms_astronomy_decimal($lat),'longitude'=>$meridian];
        }
        $result['lines'][]=cms_astronomy_cartography_line($kind,'latitude-clipped',$vertices,$sampling);
    }
    return $result;
}
function cms_astronomy_angular_loci(array $in): array {
    $opts=cms_astronomy_cartography_options($in);
    return cms_astronomy_cartography_map($in,$opts,cms_astronomy_cartography_frame($opts));
}
function cms_astronomy_astrocartography(array $in): array {
    cms_astronomy_utc($in['utc']);cms_astronomy_targets($in['bodies']);
    $opts=cms_astronomy_cartography_options($in);$frame=cms_astronomy_cartography_frame($opts);
    $sample=(new CmsAstronomyCandidate())->equatorialSample($in['utc'],$in['bodies']);
    $maps=[];
    foreach($sample['positions'] as $p) {
        $maps[]=['body'=>$p['body'],'map'=>cms_astronomy_cartography_map($p+['gast_degrees'=>$sample['gast_degrees']],$opts,$frame)];
    }
    return $sample+['maps'=>$maps];
}
