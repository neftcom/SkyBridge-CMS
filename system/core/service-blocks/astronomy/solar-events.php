<?php
// SPDX-License-Identifier: MIT

// Validate the full sampled UTC range before constructing the provider.
function cms_astronomy_solar_bounds(int $start,int $end,float $threshold): void {
    if ($start===PHP_INT_MIN||$end<=$start||$end-$start>172800||!is_finite($threshold)||abs($threshold)>90.0)
        throw new CmsAstronomyInput('invalid_event_window');
    cms_astronomy_utc($start-1);cms_astronomy_utc($end);
}
function cms_astronomy_threshold_text(string $v): float {
    if(strlen($v)>40||!preg_match('/^[+-]?(?:0|[1-9][0-9]{0,2})(?:\.[0-9]{1,24})?(?:[eE][+-]?[0-9]{1,3})?$/D',$v))
        throw new CmsAstronomyInput('invalid_event_window');
    $n=(float)$v;
    if(!is_finite($n)||abs($n)>90.0) throw new CmsAstronomyInput('invalid_event_window');
    return $n;
}
// In-process numerical kernel: trusted caller supplies the altitude sampler.
// Typed API never accepts code, callbacks, a path or a user-selected provider.
// Same time scale and position engine as the chart. The horizon threshold
// is a fixed engineering convention, not a local weather forecast.
// Sampled sign changes only: a grazing touch or two crossings inside a
// five-minute interval may be missed. Never invent sunrise or sunset.
function cms_astronomy_solar_scan(callable $altitude,int $start,int $end,float $threshold,bool $epochEvents=false): array {
    cms_astronomy_solar_bounds($start,$end,$threshold);
    $cache=[];
    $read=static function(int $t)use($altitude,$threshold,&$cache): float {
        if (!array_key_exists($t,$cache)) {
            if(count($cache)>=2048) throw new CmsAstronomyUnavailable('event_budget');
            $v=$altitude($t);
            if ((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v< -90||$v>90)
                throw new CmsAstronomyUnavailable('invalid_ephemeris');
            $v=(float)$v;
            $cache[$t]=$v-$threshold;
        }
        return $cache[$t];
    };
    $events=[];$left=$start-1;$a=$read($left);$initial=$read($start)>=0.0?'above':'below';
    // The integer second with altitude >= threshold is the above side.
    // End exclusive: a bracket ending exactly at midnight belongs to the
    // preceding day if it starts inside it; exact midnight belongs to next.
    while($left<$end) {
        $right=$left<$start?$start:min($end,$left+300);$b=$read($right);
        if (($a>=0.0)!==($b>=0.0)) {
            $side=$a>=0.0;
            [$lo,$hi]=cms_astronomy_state_bracket($left,$right,$side,static fn(int $t):bool=>$read($t)>=0.0);
            // An exact hit at start is assigned to this date; an exact
            // hit at end is assigned to next. Do not truncate brackets.
            if ($read($lo)===0.0) $hi=$lo;
            elseif ($read($hi)===0.0) $lo=$hi;
            if ($lo>=$start&&$lo<$end) {
                $event=['kind'=>$side?'sunset':'sunrise'];
                $events[]=$event+($epochEvents?['from_epoch'=>$lo,'to_epoch'=>$hi]:
                    ['from_utc'=>gmdate('Y-m-d\TH:i:s\Z',$lo),'to_utc'=>gmdate('Y-m-d\TH:i:s\Z',$hi)]);
            }
            elseif ($lo<$start&&$hi===$start&&$read($start)!==0.0) {
                // A fractional event before the start belongs to the prior day.
            }
        }
        $left=$right;$a=$b;
    }
    // A downward exact-zero at the last second of yesterday can be
    // observed twice only when sampling includes its zero plateau.
    $rises=count(array_filter($events,static fn($e)=>$e['kind']==='sunrise'));
    $sets=count($events)-$rises;
    $state=match(true) {
        $rises===1&&$sets===1&&$events[0]['kind']==='sunrise'=>'rise-then-set',
        $rises===0&&$sets===0=>$initial==='above'?'sampled-above':'sampled-below',
        default=>'irregular-crossings'
    };
    return ['state'=>$state,'initial_side'=>$initial,'events'=>$events,'samples'=>count($cache)];
}
