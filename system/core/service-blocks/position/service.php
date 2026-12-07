<?php
// SPDX-License-Identifier: MIT
// Terrestrial position and civil time; no astronomical or astrological policy.
function cms_position_zone($zone): DateTimeZone {
    static $zones=null;$zones??=array_fill_keys(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),true);
    if (!is_string($zone)||($zone!=='UTC'&&!isset($zones[$zone]))) throw new InvalidArgumentException('invalid_zone');
    return new DateTimeZone($zone);
}
// One owner for geographic coordinate validation. The existing display
// contract canonicalizes zero and rounds only at its outer adapter.
// Exact technical transport preserves every accepted binary64 bit.
function cms_position_coordinate_limit(string $kind): float {
    return match($kind){'latitude'=>90.0,'longitude'=>180.0,default=>throw new InvalidArgumentException('invalid_coordinates')};
}
function cms_position_coordinate_parse($v,float $max,string $encoding): float {
    $pattern=match($encoding) {
        'decimal8'=>'/^[+-]?(?:0|[1-9][0-9]{0,2})(?:\.[0-9]{1,8})?$/D',
        'binary64'=>'/^[+-]?(?:0|[1-9][0-9]{0,23})(?:\.[0-9]{1,24})?(?:[eE][+-]?[0-9]{1,3})?$/D',
        default=>throw new InvalidArgumentException('invalid_coordinates')
    };
    if(!is_string($v)||strlen($v)>40||!preg_match($pattern,$v)) throw new InvalidArgumentException('invalid_coordinates');
    $n=(float)$v;
    if(!is_finite($n)||abs($n)>$max||
        ($encoding==='binary64'&&$n==0.0&&preg_match('/[1-9]/',preg_split('/[eE]/',$v,2)[0])))
        throw new InvalidArgumentException('invalid_coordinates');
    return $n;
}
function cms_position_coordinate($v,float $max): float {
    $n=cms_position_coordinate_parse($v,$max,'decimal8');
    return $n==0.0?0.0:$n;
}
function cms_position_coordinate_exact(string $kind,string $value,string $encoding): string {
    return sprintf('%.17H',cms_position_coordinate_parse($value,cms_position_coordinate_limit($kind),$encoding));
}
function cms_position_offset_text(int $n): string {
    $a=abs($n);$s=$a%60;
    return sprintf('%s%02d:%02d',$n<0?'-':'+',intdiv($a,3600),intdiv($a%3600,60)).($s?sprintf(':%02d',$s):'');
}
function cms_position_offset($raw): ?int {
    if ($raw==='') return null;
    if (!is_string($raw)||!preg_match('/^([+-])([01][0-9]|2[0-3]):([0-5][0-9])(?::([0-5][0-9]))?$/D',$raw,$m))
        throw new InvalidArgumentException('invalid_offset');
    return ($m[1]==='-'?-1:1)*((int)$m[2]*3600+(int)$m[3]*60+(int)($m[4]??0));
}
function cms_position_instant(array $in): array {
    $local=$in['local_time']??null;$zone=$in['zone']??null;
    if (!is_string($local)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}(?::[0-9]{2})?$/D',$local))
        throw new InvalidArgumentException('invalid_time');
    if (strlen($local)===16) $local.=':00';
    $utcZone=new DateTimeZone('UTC');
    $wall=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s',$local,$utcZone);
    if (!$wall||$wall->format('Y-m-d\TH:i:s')!==$local||(int)$wall->format('Y')<1600||(int)$wall->format('Y')>2400)
        throw new InvalidArgumentException('invalid_time');
    $tz=cms_position_zone($zone);$stamp=$wall->getTimestamp();
    // Enumerate possible offsets, then reverse-validate the civil label.
    // PHP's silent spring-gap normalization and ambiguous fall default are not used.
    $offsets=[];$trans=$tz->getTransitions($stamp-259200,$stamp+259200);
    if ($trans===false) throw new InvalidArgumentException('invalid_zone');
    foreach($trans as $tr) $offsets[(int)$tr['offset']]=true;
    $choices=[];
    foreach(array_keys($offsets) as $offset) {
        $when=(new DateTimeImmutable('@'.($stamp-$offset)))->setTimezone($tz);
        if ($when->format('Y-m-d\TH:i:s')===$local&&$when->getOffset()===$offset) $choices[$offset]=$when;
    }
    if (!$choices) throw new InvalidArgumentException('nonexistent_local_time');
    $wanted=cms_position_offset($in['offset']??'');
    if ($wanted===null&&count($choices)!==1) throw new InvalidArgumentException('ambiguous_local_time');
    $wanted??=array_key_first($choices);
    if (!isset($choices[$wanted])) throw new InvalidArgumentException('invalid_offset');
    $utc=$choices[$wanted]->setTimezone($utcZone);
    if ((int)$utc->format('Y')<1600||(int)$utc->format('Y')>2400) throw new InvalidArgumentException('invalid_time');
    $lat=cms_position_coordinate($in['latitude']??null,90.0);
    $lon=cms_position_coordinate($in['longitude']??null,180.0);
    return ['local_time'=>$local,'zone'=>$zone,'offset'=>cms_position_offset_text($wanted),
        'utc'=>$utc->format('Y-m-d\TH:i:s\Z'),'latitude'=>number_format($lat,8,'.',''),
        'longitude'=>number_format($lon,8,'.',''),'tzdb'=>timezone_version_get(),'calendar'=>'proleptic-gregorian'];
}
// Use UTC offset periods intersected with the requested wall-date range.
// This handles 23/25-hour dates and midnight gaps without PHP's silent
// normalization; a skipped or disconnected civil date is rejected.
function cms_position_civil_day($date,$zone): array {
    if (!is_string($date)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$date))
        throw new InvalidArgumentException('invalid_civil_date');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('UTC'));
    if (!$d||$d->format('Y-m-d')!==$date||(int)$d->format('Y')<1601||(int)$d->format('Y')>2400)
        throw new InvalidArgumentException('invalid_civil_date');
    $tz=cms_position_zone($zone);$wall=$d->getTimestamp();$wallEnd=$wall+86400;
    $lo=$wall-259200;$hi=$wallEnd+259200;
    $trans=$tz->getTransitions($lo,$hi);
    if ($trans===false||!$trans) throw new InvalidArgumentException('invalid_zone');
    $pieces=[];
    foreach($trans as $i=>$t) {
        $a=max((int)$t['ts'],$wall-(int)$t['offset']);
        $b=min((int)($trans[$i+1]['ts']??$hi),$wallEnd-(int)$t['offset']);
        if ($a>=$b) continue;
        $last=count($pieces)-1;
        if ($last>=0&&$pieces[$last][1]===$a) $pieces[$last][1]=$b;
        else $pieces[]=[$a,$b];
    }
    if (!$pieces) throw new InvalidArgumentException('civil_date_skipped');
    if (count($pieces)!==1||$pieces[0][1]-$pieces[0][0]>172800)
        throw new InvalidArgumentException('civil_date_discontinuous');
    [$start,$end]=$pieces[0];
    $local=static fn(int $s)=>(new DateTimeImmutable('@'.$s))->setTimezone($tz)->format('Y-m-d');
    if ($local($start)!==$date||$local($end-1)!==$date||$local($start-1)===$date||$local($end)===$date)
        throw new InvalidArgumentException('civil_date_discontinuous');
    return ['date'=>$date,'start_utc'=>gmdate('Y-m-d\TH:i:s\Z',$start),
        'end_utc'=>gmdate('Y-m-d\TH:i:s\Z',$end),'seconds'=>$end-$start,'next_date'=>$local($end)];
}

// Canonical UTC labels shared by event searches and calendar presentation.
function cms_position_timestamp($value): int {
    if (!is_string($value)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$/D',$value))
        throw new InvalidArgumentException('invalid_time');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$value,new DateTimeZone('UTC'));
    if (!$d||$d->format('Y-m-d\TH:i:s\Z')!==$value||(int)$d->format('Y')<1600||(int)$d->format('Y')>2400)
        throw new InvalidArgumentException('invalid_time');
    return $d->getTimestamp();
}
function cms_position_local(string $utc,DateTimeZone $zone): array {
    $d=(new DateTimeImmutable('@'.cms_position_timestamp($utc)))->setTimezone($zone);
    $offset=$d->format('P');if (abs($d->getOffset())%60!==0) $offset.=sprintf(':%02d',abs($d->getOffset())%60);
    return ['date'=>$d->format('Y-m-d'),'time'=>$d->format('H:i:s'),'offset'=>$offset,
        'offset_seconds'=>$d->getOffset(),'weekday'=>(int)$d->format('N')];
}
