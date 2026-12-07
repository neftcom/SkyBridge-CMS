<?php
// SPDX-License-Identifier: MIT
// Disc geometry uses the physical radius convention of the verified
// provider. The supplied range is the same origin as the local direction.
function cms_astronomy_disc_pair_options(array $in): array {
    cms_astronomy_targets($in['bodies']);
    if(count($in['bodies'])<2||!$in['pairs']||count($in['pairs'])>16)
        throw new CmsAstronomyInput('invalid_disc_pairs');
    $known=array_fill_keys($in['bodies'],true);$seen=[];$pairs=[];
    foreach($in['pairs'] as $p) {
        $id=$p['id'];cms_astronomy_direction_id($id,$seen);
        if(!isset($known[$p['body_a']],$known[$p['body_b']])||$p['body_a']===$p['body_b'])
            throw new CmsAstronomyInput('invalid_disc_pair');
        $kind=$p['condition'];$raw=$p['maximum_separation_degrees'];
        if(in_array($kind,['disc-overlap','disc-containment'],true)&&$raw===null) $threshold=null;
        elseif($kind==='angular-separation'&&$raw!==null) {
            $threshold=cms_astronomy_window_angle($raw);
            if($threshold>180.0) throw new CmsAstronomyInput('invalid_disc_separation');
        } else throw new CmsAstronomyInput('invalid_disc_condition');
        $pairs[]=['id'=>$id,'body_a'=>$p['body_a'],'body_b'=>$p['body_b'],'condition'=>$kind,
            'maximum_separation_degrees'=>$threshold===null?null:cms_astronomy_decimal($threshold)];
    }
    return $pairs;
}
function cms_astronomy_disc_relation(float $sep,float $ra,float $rb): array {
    if(!is_finite($sep)||!is_finite($ra)||!is_finite($rb)||$sep<0.0||$sep>180.0||
        $ra<=0.0||$rb<=0.0||$ra>=90.0||$rb>=90.0)
        throw new CmsAstronomyInput('invalid_disc_geometry');
    $gap=$sep-$ra-$rb;$inner=$sep-abs($ra-$rb);
    // This is a numerical classification band, not ephemeris uncertainty.
    $eps=1e-8;
    $state=match(true) {
        abs($gap)<=$eps=>'near-external-contact',
        $gap>0.0=>'disjoint',
        $sep<=$eps&&abs($ra-$rb)<=$eps=>'near-coincident',
        abs($inner)<=$eps=>'near-internal-contact',
        $inner<0.0=>'contained',
        default=>'partial-overlap'};
    return ['relation'=>$state,'overlap'=>$gap<=0.0,'limb_gap_degrees'=>cms_astronomy_decimal($gap),
        'internal_gap_degrees'=>cms_astronomy_decimal($inner)];
}
function cms_astronomy_disc_pair_at(CmsAstronomyCandidate $provider,array $in,array $pairs,array $prepared): array {
    $sample=cms_astronomy_observer_sample($provider,$in,$prepared);
    $local=array_column($sample['local']['directions'],null,'id');$discs=[];
    foreach($local as $id=>$row) {
        $range=$row['distance_km']===null?null:(float)$row['distance_km'];
        $radius=\Astronomy\Body::from($id)->radiusKm();
        if($range===null||!is_finite($range)||!is_finite($radius)||$radius<=0.0||$range<=$radius)
            throw new CmsAstronomyUnavailable('disc_range_unavailable');
        $sd=\Astronomy\Horizon::semidiameter(new \Astronomy\Equatorial(0.0,0.0,$range),$radius);
        $discs[$id]=['body'=>$id,'range_km'=>cms_astronomy_decimal($range),
            'physical_radius_km'=>cms_astronomy_decimal($radius),'semidiameter_degrees'=>cms_astronomy_decimal($sd),
            'altitude_degrees'=>$row['altitude_degrees']];
    }
    $metrics=cms_core_api_read_many('block.geometry.vector_metrics',array_map(
        static fn($p)=>['a'=>$local[$p['body_a']]['enu_unit'],'b'=>$local[$p['body_b']]['enu_unit']],$pairs));
    $out=[];
    foreach($pairs as $i=>$pair) {
        $a=$discs[$pair['body_a']];$b=$discs[$pair['body_b']];$angle=$metrics[$i]['angle_degrees'];
        if($angle===null) throw new CmsAstronomyUnavailable('disc_direction_unavailable');
        $sep=(float)$angle;$ra=(float)$a['semidiameter_degrees'];$rb=(float)$b['semidiameter_degrees'];
        $relation=cms_astronomy_disc_relation($sep,$ra,$rb);
        $da=(float)$a['range_km'];$db=(float)$b['range_km'];$pa=(float)$a['physical_radius_km'];$pb=(float)$b['physical_radius_km'];
        // A foreground identity is reported only for separated radial
        // intervals. Overlapping angular discs alone do not prove an
        // observed occultation or model the silhouette of a real body.
        $foreground=$da+$pa<$db-$pb?$a['body']:($db+$pb<$da-$pa?$b['body']:null);
        $active=match($pair['condition']) {
            'disc-overlap'=>$relation['overlap'],
            // Exact binary64 gap, not the numerical contact label/band.
            'disc-containment'=>(float)$relation['internal_gap_degrees']<=0.0,
            'angular-separation'=>$sep<=(float)$pair['maximum_separation_degrees'],
        };
        $out[]=$pair+['separation_degrees'=>$angle,'foreground_body'=>$foreground,'active'=>$active]+$relation;
    }
    return ['engine'=>$sample['engine'],'utc'=>$in['utc'],'mode'=>$in['mode'],'observer'=>$in['observer'],
        'jd_tt'=>$sample['jd_tt'],'jd_ut1'=>$sample['jd_ut1'],'gast_degrees'=>$sample['gast_degrees'],
        'algorithm'=>'spherical-apparent-disc-geometry-v1','discs'=>array_values($discs),'pairs'=>$out];
}
function cms_astronomy_body_pair_sample(array $in): array {
    cms_astronomy_utc($in['utc']);$pairs=cms_astronomy_disc_pair_options($in);
    $prepared=cms_astronomy_observer_request($in);
    return cms_astronomy_disc_pair_at(new CmsAstronomyCandidate(),$in,$pairs,$prepared);
}
function cms_astronomy_body_pair_window(array $in): array {
    $start=$in['start_utc'];$end=$in['end_utc'];$step=$in['step_seconds'];
    cms_astronomy_state_window_bounds($start,$end,$step);
    $pairs=cms_astronomy_disc_pair_options($in);$prepared=cms_astronomy_observer_request($in);
    $provider=new CmsAstronomyCandidate();
    $scan=cms_astronomy_state_windows($start,$end,$step,array_column($pairs,'id'),
        static function(int $utc)use($provider,$in,$pairs,$prepared):array {
            $r=cms_astronomy_disc_pair_at($provider,$in+['utc'=>$utc],$pairs,$prepared);
            return array_column($r['pairs'],'active','id');
        });
    return ['engine'=>$provider->angularIdentity(),'mode'=>$in['mode'],'observer'=>$in['observer'],
        'pairs'=>$pairs,'scan'=>$scan];
}
