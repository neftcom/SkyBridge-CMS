<?php
// SPDX-License-Identifier: MIT
function cms_astronomy_cartography_constraint(array $m,string $kind): ?array {
    if(!in_array($kind,['rise','set','upper_meridian','lower_meridian'],true))
        throw new CmsAstronomyInput('invalid_angular_locus_kind');
    if($m['axial']) return null;
    return in_array($kind,['rise','set'],true)?($m['horizon']??null):$m['meridian'];
}
function cms_astronomy_cartography_crossing(array $a,array $b,string $kindA,string $kindB,array $opts,array $frame): array {
    $pa=cms_astronomy_cartography_constraint($a,$kindA);$pb=cms_astronomy_cartography_constraint($b,$kindB);
    if($pa===null||$pb===null) return ['state'=>'indeterminate-constraint','points'=>[]];
    $r=cms_astronomy_cartography_plane_roots($pa,$pb);
    if($r['state']==='coincident') return ['state'=>'coincident-constraint','points'=>[]];
    if(in_array($r['state'],['parallel','disjoint'],true)) return ['state'=>'disjoint','points'=>[]];
    if(!in_array($r['state'],['two-points','tangent'],true)) return ['state'=>'indeterminate-'.$r['state'],'points'=>[]];
    $points=[];
    foreach($r['points'] as $q) {
        if(abs((float)$q[2])>$frame['cap_z']+1e-12||!cms_astronomy_cartography_branch($a,$q,$kindA)||
            !cms_astronomy_cartography_branch($b,$q,$kindB)) continue;
        $points[]=$q;
    }
    return ['state'=>$points?($r['state']==='tangent'?'tangent':'ok'):'disjoint',
        'points'=>cms_astronomy_cartography_geographic($points,$opts,$frame)];
}
function cms_astronomy_angular_intersections(array $in): array {
    $opts=cms_astronomy_cartography_options($in+['samples_per_arc'=>12]);$frame=cms_astronomy_cartography_frame($opts);
    $a=cms_astronomy_cartography_model($in['a']+['gast_degrees'=>$in['gast_degrees']],$opts,$frame);
    $b=cms_astronomy_cartography_model($in['b']+['gast_degrees'=>$in['gast_degrees']],$opts,$frame);
    return ['algorithm'=>'physical-plane-intersection-v1','mode'=>$opts['mode']]+
        cms_astronomy_cartography_crossing($a,$b,$in['a']['kind'],$in['b']['kind'],$opts,$frame);
}
function cms_astronomy_body_line_intersections(array $in): array {
    cms_astronomy_utc($in['utc']);cms_astronomy_targets($in['bodies']);
    if(!$in['pairs']||count($in['pairs'])>64) throw new CmsAstronomyInput('invalid_angular_locus_pairs');
    $opts=cms_astronomy_cartography_options($in+['samples_per_arc'=>12]);$frame=cms_astronomy_cartography_frame($opts);
    $known=array_fill_keys($in['bodies'],true);$seen=[];
    foreach($in['pairs'] as $pair) {
        foreach(['a','b'] as $suffix) {
            if(!isset($known[$pair['body_'.$suffix]])||!in_array($pair['kind_'.$suffix],['rise','set','upper_meridian','lower_meridian'],true))
                throw new CmsAstronomyInput('invalid_angular_locus_pair');
        }
        $keys=[$pair['body_a'].':'.$pair['kind_a'],$pair['body_b'].':'.$pair['kind_b']];sort($keys,SORT_STRING);
        $key=implode('|',$keys);if(isset($seen[$key])) throw new CmsAstronomyInput('duplicate_angular_locus_pair');$seen[$key]=true;
    }
    $sample=(new CmsAstronomyCandidate())->equatorialSample($in['utc'],$in['bodies']);$models=[];
    foreach($sample['positions'] as $p) $models[$p['body']]=cms_astronomy_cartography_model($p+['gast_degrees'=>$sample['gast_degrees']],$opts,$frame);
    $out=[];
    foreach($in['pairs'] as $pair) $out[]=$pair+cms_astronomy_cartography_crossing($models[$pair['body_a']],$models[$pair['body_b']],
        $pair['kind_a'],$pair['kind_b'],$opts,$frame);
    return $sample+['algorithm'=>'physical-plane-intersection-v1','mode'=>$opts['mode'],'intersections'=>$out];
}
// The nearest sampled vertex gives an upper estimate of distance to the
// latitude-clipped physical locus. The path-step bound and triangle
// inequality bound the sampling gap; inverse geodesy has its own accuracy.
function cms_astronomy_angular_locus_distances(array $in): array {
    $opts=cms_astronomy_cartography_options($in);$frame=cms_astronomy_cartography_frame($opts);
    $o=$in['observer'];
    cms_core_api_read_many('block.position.coordinate_exact',[
        ['kind'=>'latitude','value'=>$o['latitude'],'encoding'=>'binary64'],
        ['kind'=>'longitude','value'=>$o['longitude'],'encoding'=>'binary64']]);
    $map=cms_astronomy_cartography_map($in,$opts,$frame);$out=[];
    foreach($map['lines'] as $line) {
        $row=['kind'=>$line['kind'],'state'=>$line['state'],'nearest_vertex'=>[],'distance_m'=>null,
            'lower_estimate_m'=>null,'sampling_gap_bound_m'=>null];
        if($line['vertices']) {
            $requests=array_map(static fn($v)=>['ellipsoid'=>'WGS84','latitude_a'=>$o['latitude'],'longitude_a'=>$o['longitude'],
                'latitude_b'=>$v['latitude'],'longitude_b'=>$v['longitude']],$line['vertices']);
            $distances=cms_core_api_read_many('block.position.geodesic_inverse',$requests);
            $best=INF;$index=null;$ok=true;
            foreach($distances as $i=>$d) {
                if($d['distance_m']===null) {$ok=false;break;}
                $v=(float)$d['distance_m'];if($v<$best) {$best=$v;$index=$i;}
            }
            if($ok&&$index!==null) {
                $gap=(float)$line['max_arc_step_bound_m']/2;
                $row=['kind'=>$line['kind'],'state'=>'sampled-estimate','nearest_vertex'=>[$line['vertices'][$index]],
                    'distance_m'=>cms_astronomy_decimal($best),'lower_estimate_m'=>cms_astronomy_decimal(max(0.0,$best-$gap)),
                    'sampling_gap_bound_m'=>cms_astronomy_decimal($gap)];
            } else $row['state']='indeterminate-geodesic';
        }
        $out[]=$row;
    }
    return ['algorithm'=>'sampled-vertex-WGS84-v1','mode'=>$opts['mode'],'observer'=>$o,
        'latitude_limit_degrees'=>$map['latitude_limit_degrees'],'distances'=>$out];
}
