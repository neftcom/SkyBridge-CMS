<?php
// SPDX-License-Identifier: MIT

// Find the sampled solar period containing an anchor instant. Use the
// existing crossing kernel, with numeric brackets for downstream calls.
// The search is deliberately bounded and does not invent polar boundaries.
function cms_astronomy_solar_period_scan(callable $altitude,int $utc,float $threshold): array {
    cms_astronomy_utc($utc);$start=$utc-86400;$end=$utc+86400;
    cms_astronomy_solar_bounds($start,$end,$threshold);
    $cache=[];
    $read=static function(int $time)use(&$cache,$altitude):float {
        if(!array_key_exists($time,$cache)) {
            if(count($cache)>=2048) throw new CmsAstronomyUnavailable('event_budget');
            $v=$altitude($time);
            if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v< -90||$v>90)
                throw new CmsAstronomyUnavailable('invalid_ephemeris');
            $cache[$time]=(float)$v;
        }
        return $cache[$time];
    };
    $scan=cms_astronomy_solar_scan($read,$start,$end,$threshold,true);
    $at=$read($utc);$before=null;$after=null;$onBoundary=false;
    foreach($scan['events'] as $event) {
        if($event['to_epoch']<$utc) $before=$event;
        elseif($event['from_epoch']>$utc) {$after=$event;break;}
        else $onBoundary=true;
    }
    $out=['algorithm'=>'sampled-solar-period-v1','coverage'=>'sampled-crossings-only','utc'=>$utc,
        'start_utc'=>$start,'end_utc_exclusive'=>$end,'step_seconds'=>300,'threshold_degrees'=>cms_astronomy_decimal($threshold),
        'altitude_degrees'=>cms_astronomy_decimal($at),'evaluations'=>count($cache),'state'=>'unbounded','intervals'=>[]];
    if($onBoundary||$at===$threshold) {$out['state']='boundary-indeterminate';return $out;}
    if($before===null||$after===null) return $out;
    $day=$before['kind']==='sunrise';
    if($before['kind']===$after['kind']||($at>$threshold)!==$day) {
        $out['state']='irregular';return $out;
    }
    $out['state']='bounded';
    $out['intervals'][]=['period'=>$day?'day':'night',
        'start_bracket'=>['from_epoch'=>$before['from_epoch'],'to_epoch'=>$before['to_epoch']],
        'end_bracket'=>['from_epoch'=>$after['from_epoch'],'to_epoch'=>$after['to_epoch']]];
    return $out;
}
function cms_astronomy_solar_period(array $in): array {
    $utc=$in['utc'];cms_astronomy_utc($utc);
    $threshold=cms_astronomy_threshold_text($in['threshold_degrees']);
    cms_astronomy_solar_bounds($utc-86400,$utc+86400,$threshold);
    $observer=CmsAstronomyObserver::fromText($in['latitude'],$in['longitude']);
    $provider=new CmsAstronomyCandidate();
    $r=cms_astronomy_solar_period_scan(
        static fn(int $time):float=>$provider->solarAltitudeAt($time,$observer),$utc,$threshold);
    return ['engine'=>$provider->angularIdentity(),'latitude'=>$in['latitude'],'longitude'=>$in['longitude']]+$r;
}
