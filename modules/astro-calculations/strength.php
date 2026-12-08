<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/traditional.php';
require_once __DIR__.'/solar.php';

// Profile, immutable snapshot adaptation and presentation stay here.
// All Shadbala formulas and scoring live in the optional astrology block.
function mod_astro_calculations__strength_input(array $chart,array $vargas,?array $rules=null): ?array {
    if($chart['profile']['id']!=='jyotish-natal'||$chart['profile']['zodiac']!=='sidereal') return null;
    $rules??=mod_astro_calculations__classical_rules();$all=[];$positions=[];
    foreach($vargas['rows'] as $r) $all[$r['body']]=array_column($r['signs'],'sign','division');
    foreach($chart['positions'] as $r) {
        $body=$r['body'];$signs=[];
        if(isset($rules['planets'][$body])) {
            foreach([1,2,3,7,9,12,30] as $division)
                $signs[]=$all[$body][$division]??throw new VedaAstroUnavailable('invalid_snapshot');
            if($signs[0]!==$r['sign']||$signs[4]!==$r['navamsa']) throw new VedaAstroUnavailable('invalid_snapshot');
        } elseif(!in_array($body,['north-node','south-node'],true)) continue;
        $positions[]=['body'=>$body,'longitude'=>$r['longitude'],'sign'=>$r['sign'],'vargas'=>$signs];
    }
    return ['ascendant'=>$chart['ascendant'],'midheaven'=>$chart['midheaven'],'jd_ut1'=>$chart['engine']['jd_ut1'],
        'geographic_longitude'=>$chart['input']['longitude'],'positions'=>$positions,
        'rounded_boundary_disagreement'=>$vargas['rounded_boundary_disagreement']];
}
function mod_astro_calculations__strength(array $chart,array $vargas,?array $rules=null): ?array {
    $in=mod_astro_calculations__strength_input($chart,$vargas,$rules);
    return $in===null?null:mod_astro_calculations__traditional_call('shadbala_partial',$in);
}
// Use the pinned provider's original tropical longitudes, never the
// rounded sidereal longitude plus a rounded ayanamsa. All seven saved
// positions must agree with the original chart's serialization.
function mod_astro_calculations__strength_tropical(array $chart,array $identity,int $birth,array $rules): array {
    $bodies=array_keys($rules['planets']);
    $sample=mod_astro_calculations__block_call('block.astronomy.angular_sample',[
        'utc'=>$birth,'ayanamsa'=>$chart['profile']['ayanamsa'],'bodies'=>$bodies]);
    $offset=(float)$sample['ayanamsa'];$rate=mod_astro_calculations__signed_angle((float)$sample['ayanamsa_delta']);
    if(mod_astro_calculations__decimal($offset)!==$chart['ayanamsa_degrees']||
        array_column($sample['positions'],'body')!==$bodies)
        throw new VedaAstroUnavailable('engine_mismatch');
    $saved=array_column($chart['positions'],null,'body');$positions=[];
    foreach($sample['positions'] as $r) {
        $body=$r['body'];$old=$saved[$body]??throw new VedaAstroUnavailable('invalid_snapshot');
        $lon=mod_astro_calculations__number((float)$r['longitude'],0,360);
        $lat=mod_astro_calculations__number((float)$r['latitude'],-90,90);
        $speed=mod_astro_calculations__number((float)$r['speed'],-100,100)-$rate;
        if(mod_astro_calculations__angle_text($lon-$offset)!==$old['longitude']||
            mod_astro_calculations__decimal($lat)!==$old['latitude']||
            mod_astro_calculations__decimal($speed)!==$old['speed']||($speed<0.0)!==$old['retrograde'])
            throw new VedaAstroUnavailable('engine_mismatch');
        $positions[]=['body'=>$body,'longitude'=>$r['longitude']];
    }
    // A provider identity or source mismatch must not generate a
    // mixed-epoch or mixed-engine strength report.
    if(mod_astro_calculations__block_call('block.astronomy.identity',[])!==$identity)
        throw new VedaAstroUnavailable('engine_mismatch');
    return ['algorithm'=>'pinned-tropical-resample-v1','engine'=>$identity,'utc'=>$birth,
        'ayanamsa'=>$sample['ayanamsa'],'positions'=>$positions];
}

// Explicit additional calculation for an immutable sidereal natal chart.
// Do not use the current device location or mutate the saved snapshot.
function mod_astro_calculations__solar_strength(array $chart,string $convention): array {
    mod_astro_calculations__snapshot_verify($chart);
    if($chart['profile']['id']!=='jyotish-natal'||$chart['profile']['zodiac']!=='sidereal')
        throw new VedaAstroInput('comparison_incompatible');
    $threshold=mod_astro_calculations__solar_threshold($convention);
    $identity=mod_astro_calculations__block_call('block.astronomy.identity',[]);
    $saved=array_intersect_key($chart['engine'],$identity);
    if($saved!==$identity) throw new VedaAstroUnavailable('engine_mismatch');
    $birth=mod_astro_calculations__event_time($chart['input']['utc']);
    $period=mod_astro_calculations__block_call('block.astronomy.solar_period',[
        'utc'=>$birth,'latitude'=>$chart['input']['latitude'],'longitude'=>$chart['input']['longitude'],
        'threshold_degrees'=>sprintf('%.17H',$threshold)]);
    if($period['engine']!==$identity||$period['utc']!==$birth||
        $period['latitude']!==$chart['input']['latitude']||$period['longitude']!==$chart['input']['longitude'])
        throw new VedaAstroUnavailable('engine_mismatch');
    $vargas=mod_astro_calculations__vargas($chart);
    if($vargas===null) throw new VedaAstroUnavailable('invalid_snapshot');
    $rules=mod_astro_calculations__classical_rules();
    $in=mod_astro_calculations__strength_input($chart,$vargas,$rules);
    if($in===null) throw new VedaAstroUnavailable('invalid_snapshot');
    $tropical=mod_astro_calculations__strength_tropical($chart,$identity,$birth,$rules);
    // Neither the pinned apparent ephemeris nor the current chart
    // provides the traditional mean/sighrochcha or Ahargana evidence.
    // Unknown terms remain null; an actual non-encounter may score zero.
    $strength=mod_astro_calculations__traditional_call('shadbala_kala',$in+[
        'birth_epoch'=>$birth,'solar_intervals'=>$period['intervals'],
        'tropical_positions'=>$tropical['positions'],'motion_positions'=>[],
        'calendar_lords'=>['varsha'=>null,'masa'=>null,'dina'=>null,'hora'=>null]]);
    return ['snapshot_sha256'=>$chart['sha256'],'sunrise_convention'=>$convention,
        'solar_period'=>$period,'tropical_evidence'=>$tropical,'strength'=>$strength];
}
