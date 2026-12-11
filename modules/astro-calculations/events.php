<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/model.php';
// No houses, accounts, or network in this angular sampling interface.
interface VedaAstroAngularProvider {
    public function angularIdentity(): array;
    /** Apparent geocentric ecliptic of date, selected zodiac, deg and deg/day. */
    public function angularSample(int $utc,array $profile,array $bodies): array;
}
function mod_astro_calculations__event_time($value): int {
    if(!is_string($value)) throw new VedaAstroInput('invalid_event_time');
    try {return mod_astro_calculations__block_call('block.position.utc',['utc'=>$value])['timestamp'];}
    catch(VedaAstroInput $e) {throw new VedaAstroInput('invalid_event_time',0,$e);}
}
function mod_astro_calculations__event_stamp(int $time): string {return gmdate('Y-m-d\TH:i:s\Z',$time);}
function mod_astro_calculations__event_window($start,$end,int $days): array {
    $a=mod_astro_calculations__event_time($start);$b=mod_astro_calculations__event_time($end);
    if ($b<=$a||$b-$a>$days*86400) throw new VedaAstroInput('invalid_event_window');
    return [$a,$b];
}
function mod_astro_calculations__angular_identity(VedaAstroAngularProvider $provider): array {
    $id=$provider->angularIdentity();
    foreach(['provider','version','commit','data_sha256','frame'] as $k)
        if (!is_string($id[$k]??null)||$id[$k]==='') throw new VedaAstroUnavailable('invalid_ephemeris');
    if (!preg_match('/^[a-f0-9]{40}$/D',$id['commit'])||!preg_match('/^[a-f0-9]{64}$/D',$id['data_sha256'])||
        $id['frame']!=='apparent-geocentric-true-ecliptic-of-date') throw new VedaAstroUnavailable('invalid_ephemeris');
    return array_intersect_key($id,array_fill_keys(['provider','version','commit','data_sha256','frame'],true));
}
function mod_astro_calculations__angular_point(VedaAstroAngularProvider $provider,int $time,array $profile,array $bodies): array {
    $sample=$provider->angularSample($time,$profile,$bodies);$out=[];
    foreach($bodies as $body) {
        $r=$sample[$body]??null;
        if (!is_array($r)) throw new VedaAstroUnavailable('invalid_ephemeris');
        $out[$body]=['longitude'=>mod_astro_calculations__angle(mod_astro_calculations__number($r['longitude']??null,0,360)),
            'speed'=>mod_astro_calculations__number($r['speed']??null,-101,101)];
    }
    return $out;
}
// Preserve the application exception contract and the existing exact geometry
// path. The sampled crossing implementation belongs only to astronomy.
function mod_astro_calculations__angular_crossings(callable $phase,int $start,int $end,array $targets,int $step=10800): array {
    try {cms_core_service_block_load('astronomy');}
    catch(RuntimeException $e) {throw new VedaAstroUnavailable('engine_missing',0,$e);}
    try {return cms_astronomy_angular_crossings($phase,$start,$end,$targets,
        'mod_astro_calculations__angle','mod_astro_calculations__signed_angle',$step);}
    catch(CmsAstronomyInput $e) {throw new VedaAstroInput($e->getMessage(),0,$e);}
    catch(CmsAstronomyUnavailable $e) {throw new VedaAstroUnavailable($e->getMessage(),0,$e);}
}
function mod_astro_calculations__transit_window(array $chart,array $input,VedaAstroAngularProvider $provider): array {
    require_once __DIR__.'/facts.php';
    mod_astro_calculations__snapshot_verify($chart);
    if ($chart['profile']['id']!=='jyotish-natal') throw new VedaAstroInput('invalid_event_target');
    [$start,$end]=mod_astro_calculations__event_window($input['start_utc']??null,$input['end_utc']??null,31);
    if ($start<mod_astro_calculations__event_time($chart['input']['utc'])) throw new VedaAstroInput('invalid_event_window');
    $body=$input['body']??null;$natal=$input['natal_body']??null;$angle=$input['aspect']??null;
    $bodies=array_slice(mod_astro_calculations__bodies(),0,10);
    if (!in_array($body,$bodies,true)||!in_array($natal,$bodies,true)||!is_int($angle))
        throw new VedaAstroInput('invalid_event_target');
    $targets=[];
    foreach(mod_astro_calculations__traditional_call('aspect_directions',['profile'=>'major'])['targets'] as $row) {
        if($row['aspect']===$angle) $targets[$row['branch']]=(float)$row['degrees'];
    }
    if(!$targets) throw new VedaAstroInput('invalid_event_target');
    $id=mod_astro_calculations__angular_identity($provider);
    foreach($id as $k=>$v) if ($chart['engine'][$k]!==$v) throw new VedaAstroUnavailable('event_engine_mismatch');
    $positions=array_column($chart['positions'],null,'body');$fixed=(float)$positions[$natal]['longitude'];

    $profile=$chart['profile'];
    $scan=mod_astro_calculations__angular_crossings(static fn(int $time): float=>
        mod_astro_calculations__angle(mod_astro_calculations__angular_point($provider,$time,$profile,[$body])[$body]['longitude']-$fixed),
        $start,$end,$targets);
    return ['schema'=>1,'snapshot_sha256'=>$chart['sha256'],'start_utc'=>$input['start_utc'],'end_utc'=>$input['end_utc'],
        'body'=>$body,'natal_body'=>$natal,'aspect'=>$angle,'engine'=>$id,'profile'=>$profile['id'],
        'ayanamsa'=>$profile['ayanamsa'],'scan'=>$scan];
}
function mod_astro_calculations__lunar_angles(array $positions): array {
    $sun=$positions['sun']['longitude'];$moon=$positions['moon']['longitude'];
    return ['elongation'=>mod_astro_calculations__angle($moon-$sun),'nakshatra'=>$moon,'yoga'=>mod_astro_calculations__angle($sun+$moon)];
}
function mod_astro_calculations__lunar_indices(array $s): array {
    $half=min(60,(int)floor($s['elongation']/6.0)+1);
    return ['tithi'=>intdiv($half-1,2)+1,'karana_half'=>$half,
        'nakshatra'=>min(27,(int)floor($s['nakshatra']*27.0/360.0)+1),
        'yoga'=>min(27,(int)floor($s['yoga']*27.0/360.0)+1)];
}
// All four lunar quantities are derived from the SAME Sun/Moon samples.
// A local civil day, sunrise and named karana are a calendar-layer concern.
function mod_astro_calculations__lunar_window(array $input,VedaAstroAngularProvider $provider): array {
    [$start,$end]=mod_astro_calculations__event_window($input['start_utc']??null,$input['end_utc']??null,7);
    $p=mod_astro_calculations__profile(['profile'=>'jyotish-natal','ayanamsa'=>$input['ayanamsa']??null]);
    $cache=[];
    $get=static function(int $time)use(&$cache,$provider,$p): array {
        if (!isset($cache[$time])) {
            if(count($cache)>=4096) throw new VedaAstroUnavailable('event_budget');
            $cache[$time]=mod_astro_calculations__lunar_angles(mod_astro_calculations__angular_point($provider,$time,$p,['sun','moon']));
        }
        return $cache[$time];
    };
    // Tithi and half-tithi share one scan (30/60 thresholds). Each second
    // half-tithi boundary is also a tithi boundary.
    $all=[];
    foreach(['elongation'=>60,'nakshatra'=>27,'yoga'=>27] as $kind=>$n) {
        $targets=[];for($i=0;$i<$n;++$i) $targets['b'.($i+1)]=$i*360.0/$n;
        $scan=mod_astro_calculations__angular_crossings(static fn(int $t)=>$get($t)[$kind],$start,$end,$targets);
        foreach($scan['events'] as $r) {
            $index=(int)substr($r['target'],1);
            // Positive lunar motions for these quantities are expected;
            // reject an unexpected reverse transition rather than label it.
            if ($r['direction']!=='increasing') throw new VedaAstroUnavailable('event_unwrap');
            $entry=['kind'=>$kind==='elongation'?'karana-half':$kind,'index'=>$index,'from_utc'=>$r['from_utc'],'to_utc'=>$r['to_utc']];
            $all[]=$entry;
            if ($kind==='elongation'&&$index%2===1) $all[]=array_replace($entry,['kind'=>'tithi','index'=>intdiv($index-1,2)+1]);
        }
    }
    usort($all,static fn($a,$b)=>[$a['from_utc'],$a['kind']]<=>[$b['from_utc'],$b['kind']]);
    $initial=mod_astro_calculations__lunar_indices($get($start));
    return ['schema'=>1,'start_utc'=>$input['start_utc'],'end_utc'=>$input['end_utc'],'ayanamsa'=>$p['ayanamsa'],
        'engine'=>mod_astro_calculations__angular_identity($provider),'initial'=>$initial,'events'=>$all,'samples'=>count($cache),
        'algorithm'=>'sampled-lunar-boundaries-v1','coverage'=>'sampled-crossings-only'];
}
