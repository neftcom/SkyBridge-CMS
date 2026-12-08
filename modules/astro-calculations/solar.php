<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/events.php';
interface VedaAstroSolarProvider extends VedaAstroAngularProvider {
    /** Geometric topocentric solar centre altitude in degrees, at sea level. */
    public function solarAltitude(int $utc,float $latitude,float $longitude): float;
}
// A real provider can execute an entire bounded window through the core API.
// Fixture providers retain their minimal sample-only interface.
interface VedaAstroSolarWindowProvider extends VedaAstroSolarProvider {
    public function solarWindow(int $start,int $end,float $latitude,float $longitude,float $threshold): array;
}
// Civil-day rules belong to the shared position block.
function mod_astro_calculations__civil_day($date,$zone): array {
    return mod_astro_calculations__block_call('block.position.civil_day',[
        'date'=>is_string($date)?$date:'','zone'=>is_string($zone)?$zone:'']);
}
function mod_astro_calculations__solar_threshold($convention): float {
    return match($convention) {
        'standard-upper-limb'=>-50.0/60.0,
        'geometric-centre'=>0.0,
        default=>throw new VedaAstroInput('invalid_sunrise_convention')
    };
}
// Thin adapter for deterministic fixture providers and the CLI candidate.
function mod_astro_calculations__solar_scan(callable $altitude,int $start,int $end,float $threshold): array {
    try {cms_core_service_block_load('astronomy');}
    catch(RuntimeException $e) {throw new VedaAstroUnavailable('engine_missing',0,$e);}
    try {return cms_astronomy_solar_scan($altitude,$start,$end,$threshold);}
    catch(CmsAstronomyInput $e) {throw new VedaAstroInput($e->getMessage(),0,$e);}
    catch(CmsAstronomyUnavailable $e) {throw new VedaAstroUnavailable($e->getMessage(),0,$e);}
}
function mod_astro_calculations__local_solar_day(array $civil,float $lat,float $lon,float $threshold,VedaAstroSolarProvider $provider): array {
    $a=mod_astro_calculations__event_time($civil['start_utc']);$b=mod_astro_calculations__event_time($civil['end_utc']);
    $scan=$provider instanceof VedaAstroSolarWindowProvider?$provider->solarWindow($a,$b,$lat,$lon,$threshold):
        mod_astro_calculations__solar_scan(static fn(int $utc): float=>$provider->solarAltitude($utc,$lat,$lon),$a,$b,$threshold);
    return $civil+$scan;
}
function mod_astro_calculations__panchang_window(array $input,VedaAstroSolarProvider $provider): array {
    $lat=mod_astro_calculations__coordinate($input['latitude']??null,90.0);
    $lon=mod_astro_calculations__coordinate($input['longitude']??null,180.0);
    if (abs($lat)===90.0) throw new VedaAstroInput('polar_unsupported');
    $convention=$input['sunrise_convention']??null;$threshold=mod_astro_calculations__solar_threshold($convention);
    $zone=$input['zone']??null;$civil=mod_astro_calculations__civil_day($input['date']??null,$zone);
    if ((int)substr($civil['date'],0,4)>2399) throw new VedaAstroInput('invalid_civil_date');
    $next=mod_astro_calculations__civil_day($civil['next_date'],$zone);
    if ($civil['end_utc']!==$next['start_utc']) throw new VedaAstroInput('civil_date_discontinuous');
    $profile=mod_astro_calculations__profile(['profile'=>'jyotish-natal','ayanamsa'=>$input['ayanamsa']??null]);
    $day=mod_astro_calculations__local_solar_day($civil,$lat,$lon,$threshold,$provider);
    $following=mod_astro_calculations__local_solar_day($next,$lat,$lon,$threshold,$provider);
    $lunar=mod_astro_calculations__lunar_window(['start_utc'=>$civil['start_utc'],'end_utc'=>$next['end_utc'],
        'ayanamsa'=>$profile['ayanamsa']],$provider);
    $rises=array_values(array_filter($day['events'],static fn($r)=>$r['kind']==='sunrise'));
    $atRise=[];
    if (count($rises)===1) {
        $rise=$rises[0];$indices=static fn(string $utc)=>mod_astro_calculations__lunar_indices(
            mod_astro_calculations__lunar_angles(mod_astro_calculations__angular_point($provider,mod_astro_calculations__event_time($utc),$profile,['sun','moon'])));
        $atRise[]=['from_utc'=>$rise['from_utc'],'to_utc'=>$rise['to_utc'],
            'from_indices'=>$indices($rise['from_utc']),'to_indices'=>$indices($rise['to_utc'])];
    }
    return ['schema'=>1,'algorithm'=>'local-solar-lunar-window-v1','coverage'=>'sampled-crossings-only',
        'date'=>$civil['date'],'zone'=>$zone,'tzdb'=>timezone_version_get(),
        'latitude'=>mod_astro_calculations__decimal($lat,8),'longitude'=>mod_astro_calculations__decimal($lon,8),
        'sunrise_convention'=>$convention,'threshold_degrees'=>mod_astro_calculations__decimal($threshold,10),
        'solar_step_seconds'=>300,'day'=>$day,'next_day'=>$following,'at_sunrise'=>$atRise,'lunar'=>$lunar];
}
