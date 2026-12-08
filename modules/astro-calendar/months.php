<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/model.php';
// Name by the sidereal solar sign at the opening new moon. Aries
// maps to Vaishakha, Pisces to Chaitra. Exceptional Kshaya naming
// is not guessed; Purnimanta is qualified only as ordinary conversion.
function mod_astro_calendar__month_name(int $sign): string {
    if ($sign<1||$sign>12) mod_astro_calendar__reject('invalid_month_window');
    return ['Vaishakha','Jyeshtha','Ashadha','Shravana','Bhadrapada','Ashvina','Kartika',
        'Margashirsha','Pausha','Magha','Phalguna','Chaitra'][$sign-1];
}
function mod_astro_calendar__month_event(array $r,int $start,int $end): array {
    $a=mod_astro_calendar__timestamp($r['from_utc']);$b=mod_astro_calendar__timestamp($r['to_utc']);
    if ($a<$start||$a>=$end||$b<$a||$b>$end||$b-$a>1) mod_astro_calendar__reject('invalid_month_window');
    return [$a,$b];
}
function mod_astro_calendar__month_validate(array $w): array {
    $spec=json_decode(file_get_contents(__DIR__.'/module.json'),true,64,JSON_THROW_ON_ERROR)['provides_operations']['render_month']['fields']['window'];
    if (!cms_core_api_type($w,$spec)||$w['schema']!==1||$w['algorithm']!=='sampled-lunisolar-month-window-v1'||
        $w['coverage']!=='sampled-crossings-only'||$w['step_seconds']!==10800||
        !in_array($w['ayanamsa'],['lahiri','raman','krishnamurti'],true)||$w['samples']>4096)
        mod_astro_calendar__reject('invalid_month_window');
    $e=$w['engine'];
    if ($e['provider']===''||$e['version']===''||strlen($e['provider'])>256||strlen($e['version'])>128||
        !preg_match('/^[a-f0-9]{40}$/D',$e['commit'])||!preg_match('/^[a-f0-9]{64}$/D',$e['data_sha256'])||
        $e['frame']!=='apparent-geocentric-true-ecliptic-of-date') mod_astro_calendar__reject('invalid_month_window');
    $a=mod_astro_calendar__timestamp($w['anchor_utc']);$start=mod_astro_calendar__timestamp($w['start_utc']);$end=mod_astro_calendar__timestamp($w['end_utc']);
    if ($a-$start!==70*86400||$end-$a!==70*86400||count($w['phases'])<7||count($w['phases'])>12||
        count($w['solar_ingresses'])<3||count($w['solar_ingresses'])>6)
        mod_astro_calendar__reject('invalid_month_window');
    $new=[];$full=[];$last=null;$lastTime=null;
    foreach($w['phases'] as $r) {
        [$lo,$hi]=mod_astro_calendar__month_event($r,$start,$end);
        if (!in_array($r['kind'],['new-moon','full-moon'],true)||$r['kind']===$last||
            ($lastTime!==null&&($lo-$lastTime<10*86400||$lo-$lastTime>20*86400))||
            $r['solar_sign_from']<1||$r['solar_sign_from']>12||$r['solar_sign_to']<1||$r['solar_sign_to']>12||
            !in_array($r['solar_sign_to'],[$r['solar_sign_from'],$r['solar_sign_from']%12+1],true))
            mod_astro_calendar__reject('invalid_month_window');
        if ($r['kind']==='new-moon') $new[]=$r;else $full[]=$r;
        $last=$r['kind'];$lastTime=$hi;
    }
    $prev=null;$prevTime=null;
    foreach($w['solar_ingresses'] as $r) {
        [$lo,$hi]=mod_astro_calendar__month_event($r,$start,$end);
        if ($r['sign']<1||$r['sign']>12||
            ($prev!==null&&($r['sign']!==$prev%12+1||$lo-$prevTime<25*86400||$lo-$prevTime>35*86400)))
            mod_astro_calendar__reject('invalid_month_window');
        $prev=$r['sign'];$prevTime=$hi;
    }
    return ['new'=>$new,'full'=>$full,'ingresses'=>$w['solar_ingresses'],'anchor'=>$a];
}
function mod_astro_calendar__month_pair(array $series,int $anchor): array {
    foreach($series as $r) {
        $lo=mod_astro_calendar__timestamp($r['from_utc']);$hi=mod_astro_calendar__timestamp($r['to_utc']);
        // Exact hit starts the new period. A fractional bracket that
        // contains the requested second must not select either month.
        if ($lo<$hi&&$anchor>=$lo&&$anchor<$hi) return ['state'=>'boundary-uncertain','pair'=>[]];
    }
    for($i=0;$i+1<count($series);++$i) {
        if (mod_astro_calendar__timestamp($series[$i]['to_utc'])<=$anchor&&
            $anchor<mod_astro_calendar__timestamp($series[$i+1]['from_utc']))
            return ['state'=>'found','pair'=>[$series[$i],$series[$i+1]],'index'=>$i];
    }
    return ['state'=>'insufficient-context','pair'=>[]];
}
function mod_astro_calendar__month_classify(array $start,array $end,array $ingresses): array {
    $result=['state'=>'boundary-uncertain','name'=>'','ingress_count'=>0,'ingresses'=>[]];
    if (mod_astro_calendar__timestamp($end['from_utc'])-mod_astro_calendar__timestamp($start['to_utc'])<25*86400||
        mod_astro_calendar__timestamp($end['to_utc'])-mod_astro_calendar__timestamp($start['from_utc'])>35*86400)
        return array_replace($result,['state'=>'insufficient-context']);
    $inside=[];$overlap=false;
    foreach($ingresses as $r) {
        if ($r['to_utc']<$start['from_utc']||$r['from_utc']>$end['to_utc']) continue;
        if ($r['from_utc']>$start['to_utc']&&$r['to_utc']<$end['from_utc']) $inside[]=$r;
        else $overlap=true;
    }
    $result['ingress_count']=count($inside);$result['ingresses']=$inside;
    if ($overlap||$start['solar_sign_from']!==$start['solar_sign_to']||$end['solar_sign_from']!==$end['solar_sign_to']) return $result;
    $s=$start['solar_sign_to'];$last=$s;
    foreach($inside as $r) {
        if ($r['sign']!==$last%12+1) return array_replace($result,['state'=>'inconsistent-context']);
        $last=$r['sign'];
    }
    if ($last!==$end['solar_sign_to']||count($inside)>2)
        return array_replace($result,['state'=>'inconsistent-context']);
    if (count($inside)===2) return array_replace($result,['state'=>'kshaya-candidate']);
    return array_replace($result,['state'=>count($inside)===0?'adhika':'ordinary','name'=>mod_astro_calendar__month_name($s)]);
}
function mod_astro_calendar__month_local_event(array $r,DateTimeZone $zone): array {
    return $r+['from_local'=>mod_astro_calendar__local($r['from_utc'],$zone),
        'to_local'=>mod_astro_calendar__local($r['to_utc'],$zone)];
}
function mod_astro_calendar__month_bounds(array $pair,DateTimeZone $zone): array {
    return !$pair?[]:[['opening'=>mod_astro_calendar__month_local_event($pair[0],$zone),
        'closing'=>mod_astro_calendar__month_local_event($pair[1],$zone)]];
}
function mod_astro_calendar__month_render(array $w,string $zone): array {
    $ctx=mod_astro_calendar__month_validate($w);$tz=mod_astro_calendar__zone($zone);
    $a=$ctx['anchor'];$new=$ctx['new'];$full=$ctx['full'];$ingresses=$ctx['ingresses'];
    $am=mod_astro_calendar__month_pair($new,$a);$pm=mod_astro_calendar__month_pair($full,$a);
    $amanta=['system'=>'amanta','state'=>$am['state'],'name'=>'','paksha'=>'unknown','bounds'=>[],
        'ingress_count'=>0,'ingresses'=>[]];
    $purnimanta=['system'=>'purnimanta','state'=>$pm['state'],'name'=>'','paksha'=>'unknown','bounds'=>[],
        'ingress_count'=>0,'ingresses'=>[]];
    if ($am['pair']) {
        [$s,$e]=$am['pair'];$classification=mod_astro_calendar__month_classify($s,$e,$ingresses);
        $amanta=array_replace($amanta,$classification,['bounds'=>mod_astro_calendar__month_bounds($am['pair'],$tz)]);
        $between=array_values(array_filter($full,static fn($r)=>$r['from_utc']>$s['to_utc']&&$r['to_utc']<$e['from_utc']));
        if (count($between)===1) {
            $r=$between[0];
            $lo=mod_astro_calendar__timestamp($r['from_utc']);$hi=mod_astro_calendar__timestamp($r['to_utc']);
            if ($a<$lo) $amanta['paksha']='shukla';elseif ($a>=$hi) $amanta['paksha']='krishna';
        } else $amanta=array_replace($amanta,['state'=>'inconsistent-context','name'=>'']);
    }
    if ($pm['pair']) {
        [$s,$e]=$pm['pair'];$purnimanta['bounds']=mod_astro_calendar__month_bounds($pm['pair'],$tz);
        $indices=[];foreach($new as $i=>$r) if ($r['from_utc']>$s['to_utc']&&$r['to_utc']<$e['from_utc']) $indices[]=$i;
        $purnimanta['state']='insufficient-context';
        if (count($indices)===1) {
            $i=$indices[0];$r=$new[$i];
            $lo=mod_astro_calendar__timestamp($r['from_utc']);$hi=mod_astro_calendar__timestamp($r['to_utc']);
            if ($a<$lo) $purnimanta['paksha']='krishna';elseif ($a>=$hi) $purnimanta['paksha']='shukla';
            if ($i>0&&isset($new[$i+1])) {
                $before=mod_astro_calendar__month_classify($new[$i-1],$new[$i],$ingresses);
                $after=mod_astro_calendar__month_classify($new[$i],$new[$i+1],$ingresses);
                // Ordinary-only conversion. Intercalary/omitted months and
                // ambiguous boundary ordering require a reviewed convention.
                if ($before['state']==='ordinary'&&$after['state']==='ordinary') {
                    $purnimanta['state']='ordinary';$purnimanta['name']=$after['name'];
                } else $purnimanta['state']='exceptional-review';
            }
        }
    }
    $amanta['ingresses']=array_map(static fn($r)=>mod_astro_calendar__month_local_event($r,$tz),$amanta['ingresses']);
    return ['schema'=>1,'convention'=>'amanta-opening-solar-sign-and-ordinary-purnimanta-v1',
        'quality'=>'development-candidate','coverage'=>$w['coverage'],'anchor_utc'=>$w['anchor_utc'],
        'anchor_local'=>mod_astro_calendar__local($w['anchor_utc'],$tz),'zone'=>$zone,'tzdb'=>timezone_version_get(),
        'ayanamsa'=>$w['ayanamsa'],'engine'=>$w['engine'],'amanta'=>$amanta,'purnimanta'=>$purnimanta];
}
