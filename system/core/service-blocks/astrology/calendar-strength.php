<?php
// SPDX-License-Identifier: MIT

// Shared closed-second evidence validation; the caller identifies which
// astronomical boundaries its chosen tradition treats as the solar interval.
function cms_astrology_solar_bracket_bounds(array $start,array $end,int $birth): array {
    $s0=$start['from_epoch'];$s1=$start['to_epoch'];$e0=$end['from_epoch'];$e1=$end['to_epoch'];
    if($s0< -20000000000||$e1>20000000000||$s1<$s0||$e1<$e0||
        $s1>20000000000||$e0< -20000000000||$s1-$s0>1||$e1-$e0>1||
        $e0<=$s1||$e1-$s0>172800||$birth< -20000000000||$birth>20000000000)
        throw new InvalidArgumentException('invalid_solar_interval');
    return [$s0,$s1,$e0,$e1];
}
// B.V. Raman, Graha and Bhava Balas, Arts. 60-70: explicitly supplied
// condensed Ahargana (Article 64), 360/30 day counts, Wednesday-first
// one-based remainders. Do not derive the historical epoch from UTC here.
function cms_astrology_bala_calendar(array $in): array {
    $days=$in['condensed_ahargana'];$weekday=$in['sunrise_weekday'];$birth=$in['birth_epoch'];
    if($days<1||$days>1000000000||$weekday<1||$weekday>7) throw new InvalidArgumentException('invalid_calendar_evidence');
    $cycle=['mercury','jupiter','venus','saturn','sun','moon','mars'];
    $lord=static fn(int $n):string=>$cycle[($n%7+6)%7];
    $civil=['moon','mars','mercury','jupiter','venus','saturn','sun'];
    $dina=$lord($days);
    if($dina!==$civil[$weekday-1]) throw new InvalidArgumentException('calendar_weekday_disagreement');
    [$s0,$s1,$e0,$e1]=cms_astrology_solar_bracket_bounds($in['sunrise_bracket'],$in['next_sunrise_bracket'],$birth);
    $out=['convention'=>'raman-condensed-ahargana-normalized-solar-day-v1','state'=>'boundary-indeterminate',
        'condensed_ahargana'=>$days,'sunrise_weekday'=>$weekday,'birth_epoch'=>$birth,
        'sunrise_bracket'=>$in['sunrise_bracket'],'next_sunrise_bracket'=>$in['next_sunrise_bracket'],
        'possible_hours'=>[],'lords'=>['varsha'=>null,'masa'=>null,'dina'=>null,'hora'=>null]];
    if($birth<$s0||$birth>=$e1) $out['state']='outside-period';
    elseif($birth>=$s1&&$birth<$e0) {
        $out['lords']['varsha']=$lord(intdiv($days,360)*3+1);
        $out['lords']['masa']=$lord(intdiv($days,30)*2+1);
        $out['lords']['dina']=$dina;
        // An explicitly normalized solar day uses 24 equal parts of
        // the sunrise-to-next-sunrise interval. This is not unequal
        // day/night horas or a civil clock approximation.
        $lo=intdiv(24*($birth-$s1),$e1-$s1);
        $hi=intdiv(24*($birth-$s0),$e0-$s0);
        $out['possible_hours']=range($lo+1,$hi+1);
        $out['state']='hour-indeterminate';
        if($lo===$hi) {
            $order=['saturn','jupiter','mars','sun','venus','mercury','moon'];
            $first=array_search($dina,$order,true);
            $out['lords']['hora']=$order[($first+$lo)%7];$out['state']='stable';
        }
    }
    return $out+['rows'=>cms_astrology_bala_kala_lords($out['lords'])['rows']];
}
