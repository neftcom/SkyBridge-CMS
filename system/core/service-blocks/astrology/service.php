<?php
// SPDX-License-Identifier: MIT
// Traditional classification only; no ephemeris, accounts or prediction.
// Provisional, explicit Parashari sign-map convention. Calculations are
// independent of any predictive meaning. D30 uses unequal bands, not x30.
// Snapshot longitudes use the ten-decimal archive convention, including the wrap at 360.
function cms_astrology_snapshot_longitude(string $raw): string {
    $value=round(cms_astrology_number($raw,0,360),10);
    return number_format($value>=360.0?0.0:$value,10,'.','');
}
function cms_astrology_varga_ids(): array {
    return [1,2,3,4,7,9,10,12,16,20,24,27,30,40,45,60];
}
// Use the exact decimal serialization of the immutable snapshot, rather
// than recomputing the original unrounded ephemeris. 64-bit integer math.
function cms_astrology_longitude_units(string $angle): int {
    if (!preg_match('/^(0|[1-9][0-9]{0,2})\.([0-9]{10})$/D',$angle,$m)||(int)$m[1]>=360)
        throw new InvalidArgumentException('invalid_snapshot');
    return (int)$m[1]*10000000000+(int)$m[2];
}
function cms_astrology_varga_sign(string $longitude,int $division): int {
    if (!in_array($division,cms_astrology_varga_ids(),true)) throw new InvalidArgumentException('invalid_division');
    $u=cms_astrology_longitude_units($longitude);$width=300000000000;
    return cms_astrology_varga_sign_prepared(intdiv($u,$width),$u%$width,$division);
}
// Internal kernel: callers validate the snapshot and division before entry.
// A complete D1-D60 map reuses the same exact integer longitude components.
function cms_astrology_varga_sign_prepared(int $sign,int $within,int $division): int {
    $width=300000000000;$odd=$sign%2===0;
    $part=intdiv($within*$division,$width);
    if ($division===30) {
        $bounds=$odd?[5,10,18,25,30]:[5,12,20,25,30];
        $signs=$odd?[1,11,9,3,7]:[2,6,12,10,8];
        foreach($bounds as $i=>$end) if ($within<$end*10000000000) return $signs[$i];
        throw new LogicException('Invalid D30 segment.');
    }
    if ($division===2) return ($odd?($part===0):($part===1))?5:4;
    $offset=match($division) {
        1,12,60=>$sign+$part,
        3=>$sign+4*$part,
        4=>$sign+3*$part,
        7=>$sign+($odd?0:6)+$part,
        9=>$sign+($sign%3===0?0:($sign%3===1?8:4))+$part,
        10=>$sign+($odd?0:8)+$part,
        16,45=>[0,4,8][$sign%3]+$part,
        20=>[0,8,4][$sign%3]+$part,
        24=>($odd?4:3)+$part,
        27=>[0,3,6,9][$sign%4]+$part,
        40=>($odd?0:6)+$part,
        default=>throw new LogicException('Unsupported varga.')
    };
    return $offset%12+1;
}
function cms_astrology_varga_map(string $longitude): array {
    $u=cms_astrology_longitude_units($longitude);$width=300000000000;
    $sign=intdiv($u,$width);$within=$u%$width;$rows=[];
    foreach(cms_astrology_varga_ids() as $n)
        $rows[]=['division'=>$n,'sign'=>cms_astrology_varga_sign_prepared($sign,$within,$n)];
    return $rows;
}

// Only a canonical epoch and lunar longitude enter the traditional period
// kernel. The supported birth interval matches the existing chart contract;
// derived theoretical period dates may extend beyond it without ephemeris work.
function cms_astrology_dasha_birth(int $epoch): float {
    // 1600-01-01T00:00:00Z through 2400-12-31T23:59:59Z.
    if($epoch< -11676096000||$epoch>13601087999) throw new InvalidArgumentException('invalid_snapshot');
    return (float)$epoch;
}
function cms_astrology_dasha_stamp(float $seconds): string {
    if (!is_finite($seconds)) throw new InvalidArgumentException('invalid_snapshot');
    // UTC formatting of the same rounded epoch, without per-endpoint objects.
    return gmdate('Y-m-d\TH:i:s\Z',(int)round($seconds));
}
// Shared proportional period kernel for both nakshatra systems.
// Existing Vimshottari date arithmetic is retained; no second scheduler.
function cms_astrology_dasha_periods(float $birth,int $first,float $fraction,array $rulers,array $years,int $rounds): array {
    $year=31557600.0;$n=count($rulers);$cycle=(float)array_sum($years);
    $start=$birth-$fraction*$years[$first]*$year;$periods=[];
    for($i=0;$i<$rounds*$n;++$i) {
        $k=($first+$i)%$n;$duration=$years[$k]*$year;$end=$start+$duration;$from=max($birth,$start);
        $sub=[];$cursor=$start;
        for($j=0;$j<$n;++$j) {
            $s=($k+$j)%$n;
            $next=$j===$n-1?$end:$cursor+$duration*$years[$s]/$cycle;
            if ($next>$from&&round($next)>round(max($from,$cursor)))
                $sub[]=['ruler'=>$rulers[$s],'start_utc'=>cms_astrology_dasha_stamp(max($from,$cursor)),
                    'end_utc'=>cms_astrology_dasha_stamp($next)];
            $cursor=$next;
        }
        if (round($end)>round($from)) $periods[]=['ruler'=>$rulers[$k],
            'start_utc'=>cms_astrology_dasha_stamp($from),'end_utc'=>cms_astrology_dasha_stamp($end),
            'theoretical_start_utc'=>cms_astrology_dasha_stamp($start),'subperiods'=>$sub];
        $start=$end;
    }
    return $periods;
}
function cms_astrology_vimshottari(int $birthEpoch,string $longitude): array {
    $birth=cms_astrology_dasha_birth($birthEpoch);
    cms_astrology_longitude_units($longitude);
    $rulers=['south-node','venus','sun','moon','mars','north-node','jupiter','saturn','mercury'];
    $years=[7,20,6,10,7,18,16,19,17];
    $p=(float)$longitude*27.0/360.0;
    $nak=(int)floor($p);$first=$nak%9;$fraction=$p-$nak;
    return ['algorithm'=>'vimshottari-julian-year-v1','year_seconds'=>31557600,'moon_nakshatra'=>$nak+1,
        'birth_balance_years'=>number_format((1.0-$fraction)*$years[$first],8,'.',''),
        'periods'=>cms_astrology_dasha_periods($birth,$first,$fraction,$rulers,$years,1)];
}
function cms_astrology_yogini(int $birthEpoch,string $longitude,int $nakshatra): array {
    $birth=cms_astrology_dasha_birth($birthEpoch);
    if($nakshatra<1||$nakshatra>27) throw new InvalidArgumentException('invalid_snapshot');
    $u=cms_astrology_longitude_units($longitude)*27;$width=3600000000000;
    $nak=intdiv($u,$width)+1;$fraction=($u%$width)/$width;
    if($nak!==$nakshatra) return ['state'=>'boundary-uncertain','algorithm'=>'yogini-julian-year-v1','year_seconds'=>31557600,
        'cycle_years'=>36,'display_cycles'=>4,'moon_nakshatra'=>null,'first'=>null,'birth_balance_years'=>null,'periods'=>[]];
    $first=($nak+2)%8;
    $rulers=['moon','sun','jupiter','mars','mercury','saturn','venus','north-node'];
    $names=['mangala','pingala','dhanya','bhramari','bhadrika','ulka','siddha','sankata'];
    $years=range(1,8);
    // Four display cycles cover at least 136 nominal years after birth.
    // These are traditional periods, not a lifespan or event prediction.
    $periods=cms_astrology_dasha_periods($birth,$first,$fraction,$rulers,$years,4);
    $lookup=array_combine($rulers,$names);
    foreach($periods as &$r) {
        $r['yogini']=$lookup[$r['ruler']];
        foreach($r['subperiods'] as &$s) $s['yogini']=$lookup[$s['ruler']];
        unset($s);
    }
    unset($r);
    return ['state'=>'candidate','algorithm'=>'yogini-julian-year-v1','year_seconds'=>31557600,
        'cycle_years'=>36,'display_cycles'=>4,'moon_nakshatra'=>$nak,'first'=>$names[$first],
        'birth_balance_years'=>number_format((1.0-$fraction)*$years[$first],8,'.',''),'periods'=>$periods];
}
