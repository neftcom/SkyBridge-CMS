<?php
// SPDX-License-Identifier: MIT

// Common-epoch apparent Sun/Moon centre-line preview. Not a retarded-light
// shadow cone, a certification of totality, or a visibility boundary.
function cms_astronomy_shadow_vectors(array $sample,?array $earth=null): array {
    $earth??=cms_core_api_call('block.position.ellipsoid',['ellipsoid'=>'WGS84'],null,1);
    $byBody=array_column($sample['positions'],null,'body');$requests=[];
    foreach(['sun','moon'] as $id) {
        $sky=$byBody[$id]??null;$d=$sky['distance_km']??null;
        if($d===null||!is_finite((float)$d)||(float)$d<=(float)$earth['semi_major_m']/1000.0||(float)$d>1e9)
            throw new CmsAstronomyUnavailable('shadow_axis_distance');
        $requests[]=['longitude'=>cms_astronomy_decimal((float)$sky['right_ascension_degrees']-(float)$sample['gast_degrees']),
            'latitude'=>$sky['declination_degrees'],'radius'=>cms_astronomy_decimal((float)$d*1000.0)];
    }
    [$sun,$moon]=array_column(cms_core_api_read_many('block.geometry.spherical_to_cartesian',$requests),'vector');
    return [$sun,$moon,$earth];
}
function cms_astronomy_solar_shadow_axis_from_sample(array $sample): array {
    [$sun,$moon]=cms_astronomy_shadow_vectors($sample);
    $metrics=cms_core_api_call('block.geometry.vector_metrics',['a'=>$moon,'b'=>$sun],null,1);
    $direction=$metrics['difference'];
    if((float)$metrics['distance']===0.0) throw new CmsAstronomyUnavailable('shadow_axis_direction');
    $surface=cms_core_api_call('block.position.ellipsoid_line',[
        'ellipsoid'=>'WGS84','point_m'=>$moon,'direction'=>$direction],null,1);
    $forward=[];
    if($surface['state']==='two-points') {
        foreach($surface['points'] as $point) if((float)$point['distance_m']>=0.0) $forward[]=$point;
        $state=$forward?'axis-intersects':'axis-behind';
    } else $state=$surface['state']==='disjoint'?'axis-misses':'indeterminate';
    return ['engine'=>$sample['engine'],'utc'=>$sample['utc'],'jd_tt'=>$sample['jd_tt'],
        'jd_ut1'=>$sample['jd_ut1'],'gast_degrees'=>$sample['gast_degrees'],
        'algorithm'=>'instantaneous-apparent-sun-moon-axis-v1','coverage'=>'axis-preview-only',
        'sun_ecef_m'=>$sun,'moon_ecef_m'=>$moon,'direction'=>$direction,
        'state'=>$state,'surface'=>$surface,'entry'=>array_slice($forward,0,1)];
}
function cms_astronomy_solar_shadow_axis_sample(array $in): array {
    cms_astronomy_utc($in['utc']);
    return cms_astronomy_solar_shadow_axis_from_sample((new CmsAstronomyCandidate())->equatorialSample($in['utc'],['sun','moon']));
}

// Spherical WGS84 semi-major-axis Earth convention, no atmospheric
// enlargement, limb topography or retarded light. One apparent sample.
function cms_astronomy_lunar_shadow_from_sample(array $sample,float $sunRadiusM,float $moonRadiusM,?array $earth=null): array {
    [$sun,$moon,$earth]=cms_astronomy_shadow_vectors($sample,$earth);
    $cone=cms_core_api_call('block.geometry.sphere_tangent_cones',[
        'source_center'=>$sun,'target_center'=>$moon,'source_radius'=>cms_astronomy_decimal($sunRadiusM),
        'occluder_radius'=>$earth['semi_major_m'],'target_radius'=>cms_astronomy_decimal($moonRadiusM)],null,1);
    $outer=$cone['outer_state'];$inner=$cone['inner_state'];
    $state=match(true) {
        $cone['domain']!=='forward'=>'outside-model-domain',
        $outer==='disjoint'=>'none-in-model',
        $outer==='near-contact'||$inner==='near-contact'||$cone['inner_region']!=='umbra'=>'indeterminate',
        $inner==='contained'=>'total-umbral-candidate',
        $inner==='partial'=>'partial-umbral-candidate',
        $inner==='disjoint'&&in_array($outer,['partial','contained'],true)=>'penumbral-candidate',
        default=>'indeterminate'
    };
    return ['engine'=>$sample['engine'],'utc'=>$sample['utc'],'jd_tt'=>$sample['jd_tt'],
        'jd_ut1'=>$sample['jd_ut1'],'gast_degrees'=>$sample['gast_degrees'],
        'algorithm'=>'instantaneous-spherical-earth-shadow-v1','coverage'=>'geometric-preview-only',
        'earth_model'=>'WGS84-semi-major-sphere-no-atmosphere','earth_radius_m'=>$earth['semi_major_m'],
        'sun_radius_m'=>cms_astronomy_decimal($sunRadiusM),'moon_radius_m'=>cms_astronomy_decimal($moonRadiusM),
        'state'=>$state,'cones'=>$cone];
}
function cms_astronomy_lunar_shadow_sample(array $in): array {
    cms_astronomy_utc($in['utc']);$provider=new CmsAstronomyCandidate();
    $sample=$provider->equatorialSample($in['utc'],['sun','moon']);
    return cms_astronomy_lunar_shadow_from_sample($sample,\Astronomy\Body::from('sun')->radiusKm()*1000.0,
        \Astronomy\Body::from('moon')->radiusKm()*1000.0);
}

// Model membership is distinct from numerical near-contact labels.
// Use transported, unrounded signed margins to bracket transitions.
// An outside-forward-domain sample is false for these model predicates,
// not proof of absence of an observed astronomical phenomenon.
function cms_astronomy_lunar_shadow_predicates(array $sample): array {
    $cone=$sample['cones'];$r=(float)$sample['moon_radius_m'];
    $out=['penumbral-overlap'=>false,'umbral-overlap'=>false,'total-umbra'=>false];
    if(!is_finite($r)||$r<=0.0) throw new CmsAstronomyUnavailable('lunar_shadow_domain');
    if($cone['domain']!=='forward') return $out;
    if($cone['outer_margin']===null) throw new CmsAstronomyUnavailable('lunar_shadow_domain');
    $out['penumbral-overlap']=(float)$cone['outer_margin']>=-$r;
    if($cone['inner_region']!=='umbra'||$cone['inner_margin']===null) {
        if($out['penumbral-overlap']) throw new CmsAstronomyUnavailable('lunar_shadow_domain');
        return $out;
    }
    $margin=(float)$cone['inner_margin'];
    $out['umbral-overlap']=$margin>=-$r;
    $out['total-umbra']=$margin>=$r;
    if($out['umbral-overlap']&&!$out['penumbral-overlap'])
        throw new CmsAstronomyUnavailable('lunar_shadow_conditioning');
    return $out;
}
function cms_astronomy_lunar_shadow_scan(int $start,int $end,int $step,callable $sample): array {
    $scan=cms_astronomy_state_windows($start,$end,$step,['penumbral-overlap','umbral-overlap','total-umbra'],
        static fn(int $utc):array=>cms_astronomy_lunar_shadow_predicates($sample($utc)));
    $names=['penumbral-overlap'=>['enter'=>'P1','leave'=>'P4'],
        'umbral-overlap'=>['enter'=>'U1','leave'=>'U4'],'total-umbra'=>['enter'=>'U2','leave'=>'U3']];
    foreach($scan['targets'] as &$target) {
        foreach($target['events'] as &$event) $event['candidate_contact']=$names[$target['id']][$event['kind']];
        unset($event);
        foreach($target['intervals'] as &$interval)
            $interval['sampled_span_seconds']=$interval['to_utc_exclusive']-$interval['from_utc'];
        unset($interval);
    }
    unset($target);
    return $scan;
}
function cms_astronomy_lunar_shadow_window(array $in): array {
    $start=$in['start_utc'];$end=$in['end_utc'];$step=$in['step_seconds'];
    cms_astronomy_state_window_bounds($start,$end,$step);
    $provider=new CmsAstronomyCandidate();
    $earth=cms_core_api_call('block.position.ellipsoid',['ellipsoid'=>'WGS84'],null,1);
    $rs=\Astronomy\Body::from('sun')->radiusKm()*1000.0;$rm=\Astronomy\Body::from('moon')->radiusKm()*1000.0;
    $scan=cms_astronomy_lunar_shadow_scan($start,$end,$step,
        static fn(int $utc):array=>cms_astronomy_lunar_shadow_from_sample($provider->equatorialSample($utc,['sun','moon']),$rs,$rm,$earth));
    return ['engine'=>$provider->angularIdentity(),'model'=>'instantaneous-spherical-earth-shadow-v1',
        'coverage'=>'geometric-preview-only','earth_model'=>'WGS84-semi-major-sphere-no-atmosphere',
        'earth_radius_m'=>$earth['semi_major_m'],'sun_radius_m'=>cms_astronomy_decimal($rs),'moon_radius_m'=>cms_astronomy_decimal($rm),
        'contact_policy'=>'raw-margin-crossing-brackets-not-physical-accuracy','scan'=>$scan];
}
