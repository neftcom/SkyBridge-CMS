<?php
// SPDX-License-Identifier: MIT
// Only the fixed, verified provider root is used by this typed internal API.
$encodePositions=static function(array $positions):array {
    $out=[];foreach($positions as $body=>$p) $out[]=['body'=>$body,'longitude'=>cms_astronomy_decimal($p['longitude']),
        'latitude'=>cms_astronomy_decimal($p['latitude']),'speed'=>cms_astronomy_decimal($p['speed'])];
    return $out;
};
return [
    'sky_overview'=>static fn(array $in):array=>cms_astronomy_sky_overview($in),
    'ecliptic_bases'=>static fn(array $in):array=>cms_astronomy_ecliptic_bases($in),
    'celestial_observer_vectors'=>static fn(array $in):array=>cms_astronomy_celestial_observer_vectors($in),
    'identity'=>static fn(array $in):array=>(new CmsAstronomyCandidate())->angularIdentity(),
    'ephemeris_sample'=>static function(array $in)use($encodePositions):array {
        cms_astronomy_utc($in['utc']);cms_astronomy_ayanamsa($in['ayanamsa']);cms_astronomy_houses($in['houses'],$in['nodes']);
        $observer=CmsAstronomyObserver::fromText($in['latitude'],$in['longitude']);
        $r=(new CmsAstronomyCandidate())->sampleAt($in['utc'],$observer,$in['ayanamsa'],$in['houses'],$in['nodes']);
        foreach(['jd_tt','jd_ut1','ayanamsa','ayanamsa_delta','ascendant','midheaven'] as $k) $r[$k]=cms_astronomy_decimal($r[$k]);
        $cusps=[];foreach($r['cusps'] as $house=>$v) $cusps[]=['house'=>$house,'longitude'=>cms_astronomy_decimal($v)];
        $r['cusps']=$cusps;$r['positions']=$encodePositions($r['positions']);return $r;
    },
    'angular_sample'=>static function(array $in)use($encodePositions):array {
        cms_astronomy_utc($in['utc']);cms_astronomy_ayanamsa($in['ayanamsa']);cms_astronomy_targets($in['bodies']);
        $r=(new CmsAstronomyCandidate())->angularSample($in['utc'],$in['ayanamsa'],$in['bodies']);
        return ['ayanamsa'=>cms_astronomy_decimal($r['ayanamsa']),'ayanamsa_delta'=>cms_astronomy_decimal($r['ayanamsa_delta']),
            'positions'=>$encodePositions($r['positions'])];
    },
    'solar_altitude'=>static function(array $in):array {
        cms_astronomy_utc($in['utc']);$observer=CmsAstronomyObserver::fromText($in['latitude'],$in['longitude']);
        return ['altitude'=>cms_astronomy_decimal((new CmsAstronomyCandidate())->solarAltitudeAt($in['utc'],$observer))];
    },
    'solar_window'=>static function(array $in):array {
        $start=$in['start_utc'];$end=$in['end_utc'];$threshold=cms_astronomy_threshold_text($in['threshold_degrees']);
        cms_astronomy_solar_bounds($start,$end,$threshold);
        $observer=CmsAstronomyObserver::fromText($in['latitude'],$in['longitude']);
        $provider=new CmsAstronomyCandidate();
        $scan=$provider->solarWindowAt($start,$end,$observer,$threshold);
        return ['engine'=>$provider->angularIdentity(),'algorithm'=>'sampled-solar-crossings-v1',
            'coverage'=>'sampled-crossings-only','step_seconds'=>300,'scan'=>$scan];
    },
    'angular_window'=>static function(array $in):array {
        $request=cms_astronomy_angular_window_input($in);
        $provider=new CmsAstronomyCandidate();
        // Cache repeated binary64 normalizations only within this bounded call.
        // Every miss uses the existing versioned core dependency dispatcher.
        $cache=[];
        $pair=static function(float $value)use(&$cache):array {
            $degrees=cms_astronomy_decimal($value);
            if(isset($cache[$degrees])) return $cache[$degrees];
            $r=cms_core_api_call('block.geometry.normalize_exact',['degrees'=>$degrees],null,1);
            if(count($cache)<32768) $cache[$degrees]=$r;
            return $r;
        };
        $scan=cms_astronomy_angular_window_scan($request,
            static fn(int $utc,string $aya,array $bodies):array=>$provider->angularSample($utc,$aya,$bodies),
            static fn(float $v):float=>(float)$pair($v)['unsigned'],
            static fn(float $v):float=>(float)$pair($v)['signed']);
        return ['engine'=>$provider->angularIdentity(),'scan'=>$scan];
    },
    'equatorial_sample'=>static function(array $in):array {
        cms_astronomy_utc($in['utc']);cms_astronomy_targets($in['bodies']);
        return (new CmsAstronomyCandidate())->equatorialSample($in['utc'],$in['bodies']);
    },
    'angular_loci'=>static fn(array $in):array=>cms_astronomy_angular_loci($in),
    'astrocartography'=>static fn(array $in):array=>cms_astronomy_astrocartography($in),
    'local_directions'=>static fn(array $in):array=>cms_astronomy_local_directions($in),
    'observer_directions'=>static fn(array $in):array=>cms_astronomy_observer_directions($in),
    'angular_intersections'=>static fn(array $in):array=>cms_astronomy_angular_intersections($in),
    'body_line_intersections'=>static fn(array $in):array=>cms_astronomy_body_line_intersections($in),
    'angular_locus_distances'=>static fn(array $in):array=>cms_astronomy_angular_locus_distances($in),
    'earth_orientation'=>static function(array $in):array {
        cms_astronomy_utc($in['utc']);return (new CmsAstronomyCandidate())->earthOrientation($in['utc']);
    },
    'celestial_transform'=>static fn(array $in):array=>cms_astronomy_celestial_transform($in),
    'local_to_equatorial'=>static fn(array $in):array=>cms_astronomy_local_to_equatorial($in),
    'terrain_solar_window'=>static fn(array $in):array=>cms_astronomy_terrain_solar_window($in),
    'terrain_visibility_sample'=>static fn(array $in):array=>cms_astronomy_terrain_visibility_sample($in),
    'visibility_sample'=>static fn(array $in):array=>cms_astronomy_visibility_sample($in),
    'visibility_window'=>static fn(array $in):array=>cms_astronomy_visibility_window($in),
    'body_pair_sample'=>static fn(array $in):array=>cms_astronomy_body_pair_sample($in),
    'body_pair_window'=>static fn(array $in):array=>cms_astronomy_body_pair_window($in),
    'solar_shadow_axis_sample'=>static fn(array $in):array=>cms_astronomy_solar_shadow_axis_sample($in),
    'lunar_shadow_sample'=>static fn(array $in):array=>cms_astronomy_lunar_shadow_sample($in),
    'lunar_shadow_window'=>static fn(array $in):array=>cms_astronomy_lunar_shadow_window($in),
    'body_pair_extrema'=>static fn(array $in):array=>cms_astronomy_body_pair_extrema($in),
    'body_pair_contact_window'=>static fn(array $in):array=>cms_astronomy_body_pair_contact_window($in),
    'solar_period'=>static fn(array $in):array=>cms_astronomy_solar_period($in),
    'solar_shadow_contours'=>static fn(array $in):array=>cms_astronomy_solar_shadow_contours($in),
    'solar_shadow_contours_refined'=>static fn(array $in):array=>cms_astronomy_solar_shadow_contours($in),
    'solar_local_sample'=>static fn(array $in):array=>cms_astronomy_solar_local_sample($in),
    'solar_local_window'=>static fn(array $in):array=>cms_astronomy_solar_local_window($in),
    'solar_local_obscuration'=>static fn(array $in):array=>cms_astronomy_solar_local_obscuration($in),
    'terrain_region_visibility_sample'=>static fn(array $in):array=>cms_astronomy_terrain_visibility_sample($in),
    'terrain_region_solar_window'=>static fn(array $in):array=>cms_astronomy_terrain_solar_window($in),
    'terrain_region_solar_duration'=>static fn(array $in):array=>cms_astronomy_terrain_region_solar_duration($in),
    'terrain_region_solar_shadows'=>static fn(array $in):array=>cms_astronomy_terrain_region_solar_shadows($in),
    'terrain_region_solar_incidence'=>static fn(array $in):array=>cms_astronomy_terrain_region_solar_incidence($in),
    'observer_track'=>static fn(array $in):array=>cms_astronomy_observer_track($in),
];
