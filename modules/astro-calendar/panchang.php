<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/model.php';
function mod_astro_calendar__solar_day(array $day,DateTimeZone $zone): array {
    $start=mod_astro_calendar__timestamp($day['start_utc']);$end=mod_astro_calendar__timestamp($day['end_utc']);
    $date=$day['date'];$localDate=static fn(int $t)=>(new DateTimeImmutable('@'.$t))->setTimezone($zone)->format('Y-m-d');
    if ($end<=$start||$end-$start>172800||$day['seconds']!==$end-$start||
        $localDate($start)!==$date||$localDate($end-1)!==$date||$localDate($start-1)===$date||
        $localDate($end)!==$day['next_date']||$day['next_date']===$date||$day['samples']>2048||
        !in_array($day['initial_side'],['above','below'],true)||count($day['events'])>32)
        mod_astro_calendar__reject('invalid_solar_day');
    $rises=[];$sets=[];$rows=[];$prev=null;$lastKind=null;
    foreach($day['events'] as $r) {
        $lo=mod_astro_calendar__timestamp($r['from_utc']);$hi=mod_astro_calendar__timestamp($r['to_utc']);
        if (!in_array($r['kind'],['sunrise','sunset'],true)||$lo<$start||$lo>=$end||$hi<$lo||$hi>$end||$hi-$lo>1||
            ($prev!==null&&$lo<$prev)||$lastKind===$r['kind'])
            mod_astro_calendar__reject('invalid_solar_day');
        $prev=$hi;$lastKind=$r['kind'];
        $row=$r+['date'=>$date,'from_local'=>mod_astro_calendar__local($r['from_utc'],$zone),
            'to_local'=>mod_astro_calendar__local($r['to_utc'],$zone)];
        $rows[]=$row;
        if ($r['kind']==='sunrise') $rises[]=$row;else $sets[]=$row;
    }
    $state=match(true) {
        count($rises)===1&&count($sets)===1&&$rows[0]['kind']==='sunrise'=>'rise-then-set',
        !$rows=>$day['initial_side']==='above'?'sampled-above':'sampled-below',
        default=>'irregular-crossings'
    };
    if ($state!==$day['state']) mod_astro_calendar__reject('invalid_solar_day');
    return ['summary'=>['date'=>$date,'start_utc'=>$day['start_utc'],'end_utc'=>$day['end_utc'],
        'seconds'=>$day['seconds'],'state'=>$state,'events'=>$rows],'rises'=>$rises,'sets'=>$sets];
}
function mod_astro_calendar__limbs(array $indices): array {
    if ($indices['tithi']!==intdiv($indices['karana_half']-1,2)+1)
        mod_astro_calendar__reject('invalid_sequence');
    $out=[];foreach(['tithi','karana-half','nakshatra','yoga'] as $kind)
        $out[$kind]=mod_astro_calendar__name($kind,$indices[str_replace('-','_',$kind)]);
    return $out;
}
function mod_astro_calendar__bound(array $rise,array $set,int $i,int $n,DateTimeZone $zone): array {
    // Convex combinations of the two event brackets. Integer floor/ceil
    // are outward rounding; do not imply sub-second observed precision.
    $a=mod_astro_calendar__timestamp($rise['from_utc']);$b=mod_astro_calendar__timestamp($rise['to_utc']);
    $c=mod_astro_calendar__timestamp($set['from_utc']);$d=mod_astro_calendar__timestamp($set['to_utc']);
    $lo=(int)floor((($n-$i)*$a+$i*$c)/$n);$hi=(int)ceil((($n-$i)*$b+$i*$d)/$n);
    $from=gmdate('Y-m-d\TH:i:s\Z',$lo);$to=gmdate('Y-m-d\TH:i:s\Z',$hi);
    return ['from_utc'=>$from,'to_utc'=>$to,'from_local'=>mod_astro_calendar__local($from,$zone),
        'to_local'=>mod_astro_calendar__local($to,$zone)];
}
function mod_astro_calendar__slots(array $rise,array $set,int $n,DateTimeZone $zone): array {
    if (mod_astro_calendar__timestamp($rise['to_utc'])>=mod_astro_calendar__timestamp($set['from_utc']))
        return [];
    $out=[];$a=mod_astro_calendar__bound($rise,$set,0,$n,$zone);
    for($i=1;$i<=$n;++$i) {
        $b=mod_astro_calendar__bound($rise,$set,$i,$n,$zone);
        $out[]=['number'=>$i,'start'=>$a,'end'=>$b];$a=$b;
    }
    return $out;
}
function mod_astro_calendar__panchang(array $window): array {
    $spec=json_decode(file_get_contents(__DIR__.'/module.json'),true,64,JSON_THROW_ON_ERROR)['provides_operations']['render_panchang']['fields']['window'];
    if (!cms_core_api_type($window,$spec)||$window['schema']!==1||$window['algorithm']!=='local-solar-lunar-window-v1'||
        $window['coverage']!=='sampled-crossings-only'||$window['solar_step_seconds']!==300||
        $window['tzdb']!==timezone_version_get()||
        !preg_match('/^-?(?:0|[1-9][0-9]{0,2})\.[0-9]{8}$/D',$window['latitude'])||
        !preg_match('/^-?(?:0|[1-9][0-9]{0,2})\.[0-9]{8}$/D',$window['longitude'])||
        abs((float)$window['latitude'])>=90||abs((float)$window['longitude'])>180)
        mod_astro_calendar__reject('invalid_solar_day');
    $convention=$window['sunrise_convention'];$thresholds=['standard-upper-limb'=>'-0.8333333333','geometric-centre'=>'0.0000000000'];
    if (!isset($thresholds[$convention])||$thresholds[$convention]!==$window['threshold_degrees'])
        mod_astro_calendar__reject('invalid_solar_day');
    $tz=mod_astro_calendar__zone($window['zone']);$a=$window['day'];$b=$window['next_day'];
    if ($window['date']!==$a['date']||$a['next_date']!==$b['date']||$a['end_utc']!==$b['start_utc']||
        $window['lunar']['start_utc']!==$a['start_utc']||$window['lunar']['end_utc']!==$b['end_utc'])
        mod_astro_calendar__reject('invalid_solar_day');
    $today=mod_astro_calendar__solar_day($a,$tz);$tomorrow=mod_astro_calendar__solar_day($b,$tz);
    // Reuse the existing lunar validation and naming path, including the
    // sequence of tithi/karana transitions. This is not provenance proof.
    $lunar=mod_astro_calendar__render($window['lunar'],$window['zone']);
    $rise=count($today['rises'])===1?$today['rises'][0]:null;
    $next=count($tomorrow['rises'])===1?$tomorrow['rises'][0]:null;
    $set=$today['summary']['state']==='rise-then-set'?$today['sets'][0]:null;
    $limbs=[];$vara=[];$eight=[];$fifteen=[];$rahu=[];$dayEvents=[];
    $samples=$window['at_sunrise'];
    if (count($samples)!==($rise===null?0:1)) mod_astro_calendar__reject('invalid_solar_day');
    if ($rise!==null) {
        $s=$samples[0];
        if ($s['from_utc']!==$rise['from_utc']||$s['to_utc']!==$rise['to_utc']) mod_astro_calendar__reject('invalid_solar_day');
        $from=mod_astro_calendar__limbs($s['from_indices']);$to=mod_astro_calendar__limbs($s['to_indices']);
        foreach($from as $kind=>$v) {
            $w=$to[$kind];
            if ($v['index']!==$w['index']&&($rise['from_utc']===$rise['to_utc']||
                $w['index']!==($v['index']%match($kind){'tithi'=>30,'karana-half'=>60,default=>27})+1))
                mod_astro_calendar__reject('invalid_sequence');
            $limbs[]=['kind'=>$kind,'state'=>$v['index']===$w['index']?'known':'boundary-uncertain','from'=>$v,'to'=>$w];
        }
        // If a computed crossing bracket overlaps sunrise, do not claim a
        // unique limb based solely on endpoint rounding.
        foreach($lunar['events'] as $event) {
            if ($event['from_utc']>$rise['to_utc']||$event['to_utc']<$rise['from_utc']) continue;
            foreach($limbs as &$limb) {
                if ($limb['kind']!==$event['kind']) continue;
                if ($event['from_utc']===$event['to_utc']&&$event['from_utc']===$rise['from_utc']&&$rise['from_utc']===$rise['to_utc']) continue;
                $limb['state']='boundary-uncertain';
            }
            unset($limb);
        }
        if ($rise['from_local']['date']===$a['date']&&$rise['to_local']['date']===$a['date']) {
            $w=$rise['from_local']['weekday'];
            $names=[1=>'Somavara',2=>'Mangalavara',3=>'Budhavara',4=>'Guruvara',5=>'Shukravara',6=>'Shanivara',7=>'Ravivara'];
            $vara[]=['weekday'=>$w,'name'=>$names[$w]];
            if ($set!==null) {
                $eight=mod_astro_calendar__slots($rise,$set,8,$tz);
                $fifteen=mod_astro_calendar__slots($rise,$set,15,$tz);
                if ($eight) $rahu[]=$eight[[1=>2,2=>7,3=>5,4=>6,5=>4,6=>3,7=>8][$w]-1];
            }
        }
        if ($next!==null&&$rise['to_utc']<$next['from_utc']) {
            foreach($lunar['events'] as $r) {
                if ($r['to_utc']<$rise['from_utc']||$r['from_utc']>=$next['to_utc']) continue;
                $membership=$r['from_utc']>=$rise['to_utc']&&$r['to_utc']<$next['from_utc']?'inside':'boundary-uncertain';
                $dayEvents[]=$r+['membership'=>$membership];
            }
        } else $next=null;
    } else $next=null;
    return ['schema'=>1,'convention'=>'local-panchang-v1','quality'=>'development-candidate',
        'coverage'=>$window['coverage'],'date'=>$window['date'],'zone'=>$window['zone'],'tzdb'=>$window['tzdb'],
        'latitude'=>$window['latitude'],'longitude'=>$window['longitude'],'sunrise_convention'=>$convention,
        'threshold_degrees'=>$window['threshold_degrees'],'ayanamsa'=>$lunar['ayanamsa'],'engine'=>$lunar['engine'],
        'day'=>$today['summary'],'next_day'=>$tomorrow['summary'],
        'traditional_day'=>$rise!==null&&$next!==null?[['start'=>$rise,'end'=>$next]]:[],
        'vara'=>$vara,'limbs'=>$limbs,'transitions'=>$dayEvents,'daylight_eighths'=>$eight,
        'daylight_fifteenths'=>$fifteen,'rahu_kala'=>$rahu];
}
