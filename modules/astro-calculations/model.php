<?php
// SPDX-License-Identifier: MIT
// Pure calculation and normalization; no HTTP, database, storage or AI.
interface VedaAstroEphemeris {
    // All coordinates and speeds are apparent geocentric ecliptic of date;
    // angles in degrees, speeds degrees/day; houses use UT1.
    public function sample(array $instant,array $profile): array;
}
final class VedaAstroInput extends InvalidArgumentException {}
final class VedaAstroUnavailable extends RuntimeException {}
require_once dirname(__DIR__,2).'/system/core/service-blocks.php';
function mod_astro_calculations__geometry(): void {
    static $loaded=false;
    if($loaded) return;
    try {cms_core_service_block_load('geometry');}
    catch(RuntimeException $e) {throw new VedaAstroUnavailable('engine_missing',0,$e);}
    $loaded=true;
}

function mod_astro_calculations__angle(float $v): float {
    if (!is_finite($v)) throw new VedaAstroUnavailable('invalid_ephemeris');
    mod_astro_calculations__geometry();
    return cms_geometry_angle($v);
}
function mod_astro_calculations__signed_angle(float $v): float {
    if (!is_finite($v+180.0)) throw new VedaAstroUnavailable('invalid_ephemeris');
    mod_astro_calculations__geometry();
    return cms_geometry_signed_angle($v);
}
function mod_astro_calculations__decimal(float $v,int $places=10): string {
    if (!is_finite($v)) throw new VedaAstroUnavailable('invalid_ephemeris');
    if ($v==0.0) $v=0.0;
    return number_format($v,$places,'.','');
}
function mod_astro_calculations__angle_text(float $v): string {
    $v=round(mod_astro_calculations__angle($v),10);
    return mod_astro_calculations__decimal($v>=360.0?0.0:$v);
}
// Only input adaptation and chart-specific constraints remain here.
require_once dirname(__DIR__,2).'/system/core/api.php';
function mod_astro_calculations__block_call(string $operation,array $input): array {
    return mod_astro_calculations__adapt_call(static fn()=>cms_core_api_call($operation,$input,null,1));
}
function mod_astro_calculations__traditional_call(string $operation,array $input): array {
    return mod_astro_calculations__block_call('block.astrology.'.$operation,$input);
}
function mod_astro_calculations__adapt_call(callable $run): array {
    try {return $run();}
    catch(InvalidArgumentException $e) {
        if (in_array($e->getMessage(),['invalid_snapshot','invalid_koota_tables'],true)) throw new VedaAstroUnavailable($e->getMessage(),0,$e);
        throw new VedaAstroInput($e->getMessage(),0,$e);
    }
    catch(UnexpectedValueException $e) {
        throw new VedaAstroUnavailable($e->getMessage()==='event_unwrap'?'event_unwrap':'engine_missing',0,$e);
    }
    catch(DomainException|RuntimeException $e) {throw new VedaAstroUnavailable('engine_missing',0,$e);}
}
function mod_astro_calculations__coordinate($v,float $max): float {
    if (!is_string($v)||!in_array($max,[90.0,180.0],true)) throw new VedaAstroInput('invalid_coordinates');
    return (float)mod_astro_calculations__block_call('block.position.coordinate',['kind'=>$max===90.0?'latitude':'longitude','value'=>$v])['value'];
}
function mod_astro_calculations__instant(array $in): array {
    $args=[];
    foreach(['local_time','zone','offset','latitude','longitude'] as $key) {
        $value=$in[$key]??'';
        $args[$key]=is_string($value)?$value:($key==='offset'?'invalid':'');
    }
    $instant=mod_astro_calculations__block_call('block.position.instant',$args);
    if (abs((float)$instant['latitude'])===90.0) throw new VedaAstroInput('polar_unsupported');
    return $instant;
}
function mod_astro_calculations__profiles(): array {
    return [
        'jyotish-natal'=>['zodiac'=>'sidereal','ayanamsa'=>'lahiri','houses'=>'whole-sign','nodes'=>'mean'],
        'prashna'=>['zodiac'=>'sidereal','ayanamsa'=>'lahiri','houses'=>'whole-sign','nodes'=>'mean'],
        'western-natal'=>['zodiac'=>'tropical','ayanamsa'=>'none','houses'=>'placidus','nodes'=>'mean'],
        'western-horary'=>['zodiac'=>'tropical','ayanamsa'=>'none','houses'=>'regiomontanus','nodes'=>'mean']
    ];
}
function mod_astro_calculations__profile(array $in): array {
    $id=$in['profile']??null;$p=mod_astro_calculations__profiles();
    if (!is_string($id)||!isset($p[$id])) throw new VedaAstroInput('invalid_profile');
    $p=$p[$id];
    foreach(['ayanamsa','houses','nodes'] as $key) {
        $choice=$in[$key]??'profile';
        if (!is_string($choice)) throw new VedaAstroInput('invalid_profile');
        if ($choice!=='profile') $p[$key]=$choice;
    }
    if (!in_array($p['nodes'],['mean','true'],true)
        ||($p['zodiac']==='sidereal'&&(!in_array($p['ayanamsa'],['lahiri','raman','krishnamurti'],true)
            ||!in_array($p['houses'],['whole-sign','equal'],true)))
        ||($p['zodiac']==='tropical'&&($p['ayanamsa']!=='none'
            ||!in_array($p['houses'],['regiomontanus','placidus','whole-sign','equal'],true))))
        throw new VedaAstroInput('invalid_profile');
    return ['id'=>$id,'version'=>1]+$p;
}
function mod_astro_calculations__number($v,float $min,float $max): float {
    if ((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<$min||$v>$max)
        throw new VedaAstroUnavailable('invalid_ephemeris');
    return (float)$v;
}
function mod_astro_calculations__bodies(): array {
    return ['sun','moon','mercury','venus','mars','jupiter','saturn','uranus','neptune','pluto','north-node','south-node'];
}
function mod_astro_calculations__cusps(array $p,float $asc,array $raw,float $offset): array {
    $out=[];
    if ($p['houses']==='whole-sign'||$p['houses']==='equal') {
        $starts=mod_astro_calculations__traditional_call('uniform_cusps',['system'=>$p['houses'],'ascendant'=>sprintf('%.17H',$asc)])['cusps'];
        $out=array_combine(range(1,12),array_map('floatval',$starts));
    } else {
        for($i=1;$i<=12;++$i) $out[$i]=mod_astro_calculations__angle(mod_astro_calculations__number($raw[$i]??null,0,360)-$offset);
    }
    mod_astro_calculations__house_sectors($out,[],1e-8);
    return $out;
}
// No circle/partition mathematics here. Preserve chart-specific minimum
// width and application error, with exact transport for pre-rounded cusps.
function mod_astro_calculations__house_sectors(array $cusps,array $longitudes,float $minimum=0.0): array {
    $encode=static fn($v):string=>sprintf('%.17H',(float)$v);
    try {
        $r=mod_astro_calculations__block_call('block.geometry.circular_partition',[
            'starts'=>array_map($encode,array_values($cusps)),
            'angles'=>array_map($encode,array_values($longitudes)),'minimum_width'=>$encode($minimum)]);
    } catch(VedaAstroInput $e) {throw new VedaAstroUnavailable('houses_unavailable',0,$e);}
    return $r['sectors'];
}
function mod_astro_calculations__sectors(float $longitude): array {
    return mod_astro_calculations__traditional_call('zodiac_sectors',[
        'longitude'=>sprintf('%.17H',mod_astro_calculations__angle($longitude))]);
}
function mod_astro_calculations__sign(float $longitude): int {
    return mod_astro_calculations__sectors($longitude)['sign'];
}
function mod_astro_calculations__mansions(float $longitude): array {
    $sectors=mod_astro_calculations__sectors($longitude);
    unset($sectors['sign']);
    return $sectors;
}
function mod_astro_calculations__chart(array $input,VedaAstroEphemeris $provider): array {
    $instant=mod_astro_calculations__instant($input);
    $p=mod_astro_calculations__profile($input);
    $raw=$provider->sample($instant,$p);
    foreach(['provider','version','commit','data_sha256','frame'] as $k)
        if (!is_string($raw[$k]??null)||$raw[$k]==='') throw new VedaAstroUnavailable('invalid_ephemeris');
    if (!preg_match('/^[a-f0-9]{40}$/D',$raw['commit'])||!preg_match('/^[a-f0-9]{64}$/D',$raw['data_sha256'])
        ||$raw['frame']!=='apparent-geocentric-true-ecliptic-of-date')
        throw new VedaAstroUnavailable('invalid_ephemeris');
    $tt=mod_astro_calculations__number($raw['jd_tt']??null,2000000,2700000);
    $ut=mod_astro_calculations__number($raw['jd_ut1']??null,2000000,2700000);
    if (abs($tt-$ut)>1.0) throw new VedaAstroUnavailable('invalid_ephemeris');
    $sidereal=$p['zodiac']==='sidereal';
    $offset=mod_astro_calculations__number($raw['ayanamsa']??null,-180,180);
    $rate=mod_astro_calculations__number($raw['ayanamsa_rate']??null,-1,1);
    if (!$sidereal&&($offset!==0.0||$rate!==0.0)) throw new VedaAstroUnavailable('invalid_ephemeris');
    $asc=mod_astro_calculations__angle(mod_astro_calculations__number($raw['ascendant']??null,0,360)-$offset);
    $mc=mod_astro_calculations__angle(mod_astro_calculations__number($raw['midheaven']??null,0,360)-$offset);
    $cusps=mod_astro_calculations__cusps($p,$asc,$raw['cusps']??[],$offset);
    $positions=[];$longitudes=[];
    foreach(mod_astro_calculations__bodies() as $body) {
        $r=$raw['positions'][$body]??null;
        if (!is_array($r)) throw new VedaAstroUnavailable('invalid_ephemeris');
        $longitude=mod_astro_calculations__angle(mod_astro_calculations__number($r['longitude']??null,0,360)-$offset);
        $latitude=mod_astro_calculations__number($r['latitude']??null,-90,90);
        $speed=mod_astro_calculations__number($r['speed']??null,-100,100)-$rate;
        $role=in_array($body,['uranus','neptune','pluto'],true)?'supplemental':'traditional';
        $sectors=mod_astro_calculations__sectors($longitude);
        $m=$sidereal?array_diff_key($sectors,['sign'=>true]):['nakshatra'=>null,'pada'=>null,'navamsa'=>null];
        $longitudes[$body]=$longitude;
        $positions[]=['body'=>$body,'role'=>$role,'longitude'=>mod_astro_calculations__angle_text($longitude),
            'latitude'=>mod_astro_calculations__decimal($latitude),'speed'=>mod_astro_calculations__decimal($speed),
            'retrograde'=>$speed<0.0,'sign'=>$sectors['sign'],
            'degree_in_sign'=>mod_astro_calculations__decimal(fmod($longitude,30.0)),
            'house'=>null]+$m;
    }
    $sectors=mod_astro_calculations__house_sectors($cusps,$longitudes,1e-8);
    foreach($positions as $i=>&$position) $position['house']=$sectors[$i];
    unset($position);
    if (abs(abs(mod_astro_calculations__signed_angle($longitudes['north-node']-$longitudes['south-node']))-180.0)>1e-7)
        throw new VedaAstroUnavailable('invalid_ephemeris');
    $phase=mod_astro_calculations__angle($longitudes['moon']-$longitudes['sun']);
    $indices=$sidereal?mod_astro_calculations__traditional_call('panchang_indices',[
        'elongation'=>sprintf('%.17H',$phase),'nakshatra'=>sprintf('%.17H',$longitudes['moon']),
        'yoga'=>sprintf('%.17H',mod_astro_calculations__angle($longitudes['sun']+$longitudes['moon']))]):[];
    $lunar=['elongation'=>mod_astro_calculations__angle_text($phase),'tithi'=>$indices['tithi']??null,
        'karana_half'=>$indices['karana_half']??null,'yoga'=>$indices['yoga']??null];
    $warnings=['candidate_not_qualified','traditional_not_prediction','house_assignment_by_longitude'];
    if ($p['zodiac']==='sidereal') $warnings[]='lunar_indices_only';
    if ((int)substr($instant['utc'],0,4)<1970) $warnings[]='historical_clock_uncertain';
    if (abs((float)$instant['latitude'])>=66) $warnings[]='polar_geometry_review';
    $out=['schema'=>1,'input'=>$instant,'profile'=>$p,
        'engine'=>['provider'=>$raw['provider'],'version'=>$raw['version'],'commit'=>$raw['commit'],'data_sha256'=>$raw['data_sha256'],
            'frame'=>$raw['frame'],'jd_tt'=>mod_astro_calculations__decimal($tt),'jd_ut1'=>mod_astro_calculations__decimal($ut)],
        'ayanamsa_degrees'=>mod_astro_calculations__decimal($offset),'ascendant'=>mod_astro_calculations__angle_text($asc),
        'midheaven'=>mod_astro_calculations__angle_text($mc),'cusps'=>[],'positions'=>$positions,'lunar'=>$lunar,'warnings'=>$warnings];
    foreach($cusps as $house=>$v) $out['cusps'][]=['house'=>$house,'longitude'=>mod_astro_calculations__angle_text($v)];
    $out['sha256']=hash('sha256',json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    return $out;
}
