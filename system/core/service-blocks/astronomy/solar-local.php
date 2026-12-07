<?php
// SPDX-License-Identifier: MIT

// Apparent common-epoch finite-sphere solar shadow boundary samples.
// Do not fill the Earth horizon or connect misses across a map seam.
function cms_astronomy_solar_shadow_contours_from_sample(array $sample,float $rs,float $rm,int $n,?int $depth=null): array {
    [$sun,$moon]=cms_astronomy_shadow_vectors($sample);
    $request=['ellipsoid'=>'WGS84','source_center_m'=>$sun,'occluder_center_m'=>$moon,
        'source_radius_m'=>cms_astronomy_decimal($rs),'occluder_radius_m'=>cms_astronomy_decimal($rm),
        'samples_per_cone'=>$n];
    $r=$depth===null?cms_core_api_call('block.position.tangent_cone_contours',$request,null,1):
        cms_core_api_call('block.position.tangent_cone_contours_refined',$request+['refinement_depth'=>$depth],null,1);
    return ['engine'=>$sample['engine'],'utc'=>$sample['utc'],'jd_tt'=>$sample['jd_tt'],
        'jd_ut1'=>$sample['jd_ut1'],'gast_degrees'=>$sample['gast_degrees'],
        'algorithm'=>$depth===null?'instantaneous-apparent-solar-shadow-contours-v1':'instantaneous-apparent-solar-shadow-refined-contours-v1',
        'coverage'=>'boundary-preview-only',
        'sun_ecef_m'=>$sun,'moon_ecef_m'=>$moon,'sun_radius_m'=>cms_astronomy_decimal($rs),
        'moon_radius_m'=>cms_astronomy_decimal($rm),'surface'=>$r];
}
function cms_astronomy_solar_shadow_contours(array $in): array {
    cms_astronomy_utc($in['utc']);$n=$in['samples_per_cone'];
    if($n<12||$n>180) throw new CmsAstronomyInput('invalid_contour_samples');
    $depth=$in['refinement_depth']??null;
    if($depth!==null&&($depth<1||$depth>6)) throw new CmsAstronomyInput('invalid_contour_depth');
    $sample=(new CmsAstronomyCandidate())->equatorialSample($in['utc'],['sun','moon']);
    return cms_astronomy_solar_shadow_contours_from_sample($sample,\Astronomy\Body::from('sun')->radiusKm()*1000.0,
        \Astronomy\Body::from('moon')->radiusKm()*1000.0,$n,$depth);
}

// Local solar circumstances use the same topocentric disc sampler as
// the generic body-pair operations. The geometric tangent horizon at the
// observer is a separate predicate, not a physical visibility guarantee.
function cms_astronomy_solar_local_request(array $in): array {
    return ['bodies'=>['sun','moon'],'mode'=>'topocentric-geometric','observer'=>$in['observer'],
        'pairs'=>[['id'=>'solar-disc','body_a'=>'sun','body_b'=>'moon','condition'=>'disc-overlap',
            'maximum_separation_degrees'=>null]]];
}
function cms_astronomy_solar_local_metrics(): array {
    return ['external'=>'external-limb-gap-degrees','total'=>'total-containment-gap-degrees',
        'annular'=>'annular-containment-gap-degrees','sun-upper-limb'=>'negative-solar-upper-limb-altitude-degrees',
        'external-above'=>'maximum-external-and-horizon-gap-degrees',
        'total-above'=>'maximum-total-and-horizon-gap-degrees',
        'annular-above'=>'maximum-annular-and-horizon-gap-degrees'];
}
function cms_astronomy_solar_local_geometry(array $sample): array {
    $discs=array_column($sample['discs'],null,'body');$pair=$sample['pairs'][0];
    if($pair['foreground_body']!=='moon') throw new CmsAstronomyUnavailable('solar_foreground_unavailable');
    $sr=(float)$discs['sun']['semidiameter_degrees'];$mr=(float)$discs['moon']['semidiameter_degrees'];
    $sep=(float)$pair['separation_degrees'];$alt=(float)$discs['sun']['altitude_degrees'];
    if(!is_finite($sr)||!is_finite($mr)||!is_finite($sep)||!is_finite($alt)||
        $sr<=0.0||$mr<=0.0||$sr>=90.0||$mr>=90.0||$sep<0.0||$sep>180.0||abs($alt)>90.0)
        throw new CmsAstronomyUnavailable('solar_local_geometry');
    $external=(float)$pair['limb_gap_degrees'];$internal=(float)$pair['internal_gap_degrees'];
    // Keep the existing raw signed gaps for the appropriate radius order.
    // The opposite containment is impossible (apart from equal coincidence,
    // where neither total nor annular classification is asserted).
    $total=$mr>$sr?$internal:$sep+abs($sr-$mr);
    $annular=$sr>$mr?$internal:$sep+abs($sr-$mr);
    $upper=$alt+$sr;$lower=$alt-$sr;$horizon=-$upper;
    $on=$external<=0.0;$full=$mr>$sr&&$internal<=0.0;$ring=$sr>$mr&&$internal<=0.0;$above=$upper>=0.0;
    $values=['external'=>$external,'total'=>$total,'annular'=>$annular,'sun-upper-limb'=>$horizon,
        'external-above'=>max($external,$horizon),'total-above'=>max($total,$horizon),
        'annular-above'=>max($annular,$horizon)];
    $states=['external'=>$on,'total'=>$full,'annular'=>$ring,'sun-upper-limb'=>$above,
        'external-above'=>$on&&$above,'total-above'=>$full&&$above,'annular-above'=>$ring&&$above];
    $phase=match(true) {
        in_array($pair['relation'],['near-external-contact','near-internal-contact','near-coincident'],true)=>'near-contact-or-coincident',
        !$on=>'none-in-model',
        $full=>'total-candidate',
        $ring=>'annular-candidate',
        default=>'partial-candidate'
    };
    $horizonState=match(true) {
        abs($upper)<=1e-8||abs($lower)<=1e-8=>'near-horizon',
        $upper<0.0=>'disc-below',
        $lower>0.0=>'disc-above',
        default=>'disc-straddles-horizon'
    };
    $rows=[];foreach(cms_astronomy_solar_local_metrics() as $id=>$metric)
        $rows[]=['id'=>$id,'metric'=>$metric,'margin_degrees'=>cms_astronomy_decimal($values[$id]),'active'=>$states[$id]];
    return ['phase'=>$phase,'solar_horizon_state'=>$horizonState,
        'solar_upper_limb_altitude_degrees'=>cms_astronomy_decimal($upper),
        'solar_lower_limb_altitude_degrees'=>cms_astronomy_decimal($lower),'predicates'=>$rows];
}
function cms_astronomy_solar_local_at(CmsAstronomyCandidate $provider,array $request,array $pairs,array $prepared,int $utc): array {
    $r=cms_astronomy_disc_pair_at($provider,$request+['utc'=>$utc],$pairs,$prepared);
    return ['engine'=>$r['engine'],'utc'=>$utc,'observer'=>$r['observer'],'mode'=>$r['mode'],
        'jd_tt'=>$r['jd_tt'],'jd_ut1'=>$r['jd_ut1'],'gast_degrees'=>$r['gast_degrees'],
        'algorithm'=>'topocentric-spherical-solar-disc-v1','coverage'=>'local-geometric-preview-only',
        'horizon_model'=>'observer-tangent-plane-no-refraction-or-terrain',
        'discs'=>$r['discs'],'pair'=>$r['pairs'][0]]+cms_astronomy_solar_local_geometry($r);
}
function cms_astronomy_solar_local_sample(array $in): array {
    cms_astronomy_utc($in['utc']);$request=cms_astronomy_solar_local_request($in);
    $pairs=cms_astronomy_disc_pair_options($request);$prepared=cms_astronomy_observer_request($request);
    return cms_astronomy_solar_local_at(new CmsAstronomyCandidate(),$request,$pairs,$prepared,$in['utc']);
}
function cms_astronomy_solar_local_scan(int $start,int $end,int $step,callable $sample): array {
    $metrics=cms_astronomy_solar_local_metrics();
    $r=cms_astronomy_extrema_contacts($start,$end,$step,array_keys($metrics),
        static function(int $utc)use($sample):array {
            $s=$sample($utc);return ['values'=>array_column($s['predicates'],'margin_degrees','id'),
                'states'=>array_column($s['predicates'],'active','id')];
        });
    foreach($r['extrema']['targets'] as &$target) $target['metric']=$metrics[$target['id']];
    unset($target);
    // Only physical disc transitions get candidate C1..C4 labels.
    // Horizon intersections and combined conditions are separate states.
    $labels=['external'=>['enter'=>'C1','leave'=>'C4'],
        'total'=>['enter'=>'C2','leave'=>'C3'],'annular'=>['enter'=>'C2','leave'=>'C3']];
    foreach($r['contacts']['targets'] as &$target) {
        foreach($target['events'] as &$event)
            $event['candidate_contact']=$labels[$target['id']][$event['kind']]??null;
        unset($event);
        foreach($target['intervals'] as &$interval)
            $interval['sampled_span_seconds']=$interval['to_utc_exclusive']-$interval['from_utc'];
        unset($interval);
    }
    unset($target);return $r;
}
function cms_astronomy_solar_local_window(array $in): array {
    $start=$in['start_utc'];$end=$in['end_utc'];$step=$in['step_seconds'];
    cms_astronomy_state_window_bounds($start,$end,$step);
    $request=cms_astronomy_solar_local_request($in);$pairs=cms_astronomy_disc_pair_options($request);
    $prepared=cms_astronomy_observer_request($request);$provider=new CmsAstronomyCandidate();
    $r=cms_astronomy_solar_local_scan($start,$end,$step,
        static fn(int $utc):array=>cms_astronomy_solar_local_at($provider,$request,$pairs,$prepared,$utc));
    return ['engine'=>$provider->angularIdentity(),'observer'=>$in['observer'],'mode'=>$request['mode'],
        'algorithm'=>'topocentric-spherical-solar-disc-v1','coverage'=>'adaptive-local-geometric-preview-only',
        'horizon_model'=>'observer-tangent-plane-no-refraction-or-terrain']+$r;
}

// Whole-disc planar angular approximation, distinct from a measured flux
// loss, physical solid-angle integral, or horizon-clipped visible area.
function cms_astronomy_solar_obscuration_from_sample(array $sample): array {
    $discs=array_column($sample['discs'],null,'body');$pair=$sample['pair'];
    if($pair['foreground_body']!=='moon') throw new CmsAstronomyUnavailable('solar_foreground_unavailable');
    $sr=(float)$discs['sun']['semidiameter_degrees'];$mr=(float)$discs['moon']['semidiameter_degrees'];
    $area=cms_core_api_call('block.geometry.disc_overlap',[
        'radius_a'=>$discs['sun']['semidiameter_degrees'],'radius_b'=>$discs['moon']['semidiameter_degrees'],
        'center_distance'=>$pair['separation_degrees']],null,1);
    // Fraction of the solar diameter covered along the centres' line,
    // clamped for containment. The diameter ratio is a different quantity.
    $ratio=$mr/$sr;
    $linear=max(0.0,min(1.0,$ratio,-(float)$pair['limb_gap_degrees']/(2.0*$sr)));
    return ['model'=>'planar-angular-disc-preview-v1','overlap'=>$area,
        'solar_obscured_area_fraction'=>$area['fraction_a'],
        'solar_covered_diameter_fraction'=>cms_astronomy_decimal($linear),
        'moon_to_sun_diameter_ratio'=>cms_astronomy_decimal($ratio),
        'horizon_clipping'=>'not-computed',
        'photometry'=>'not-computed'];
}
function cms_astronomy_solar_local_obscuration(array $in): array {
    $sample=cms_astronomy_solar_local_sample($in);
    return $sample+['obscuration'=>cms_astronomy_solar_obscuration_from_sample($sample)];
}
