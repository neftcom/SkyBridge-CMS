<?php
// SPDX-License-Identifier: MIT
// Presentation of typed lunar boundaries only. No astronomical calculation,
// other module imports, direct foreign APIs or tables.
require_once dirname(__DIR__,2).'/system/core/api.php';
final class AstroCalendarInput extends InvalidArgumentException {}
function mod_astro_calendar__reject(string $code): never {throw new AstroCalendarInput($code);}
function mod_astro_calendar__timestamp($v): int {
    if(!is_string($v)) mod_astro_calendar__reject('invalid_window');
    try {return cms_core_api_call('block.position.utc',['utc'=>$v],null,1)['timestamp'];}
    catch(InvalidArgumentException $e) {mod_astro_calendar__reject('invalid_window');}
}
function mod_astro_calendar__zone($zone): DateTimeZone {
    if(!is_string($zone)) mod_astro_calendar__reject('invalid_zone');
    try {$validated=cms_core_api_call('block.position.zone',['zone'=>$zone],null,1)['zone'];}
    catch(InvalidArgumentException $e) {mod_astro_calendar__reject('invalid_zone');}
    return new DateTimeZone($validated);
}
function mod_astro_calendar__name(string $kind,int $n): array {
    $limits=['tithi'=>30,'karana-half'=>60,'nakshatra'=>27,'yoga'=>27];
    if (!isset($limits[$kind])||$n<1||$n>$limits[$kind]) mod_astro_calendar__reject('invalid_index');
    $paksha='';
    if ($kind==='tithi') {
        $names=['Pratipada','Dvitiya','Tritiya','Chaturthi','Panchami','Shashthi','Saptami','Ashtami','Navami',
            'Dashami','Ekadashi','Dvadashi','Trayodashi','Chaturdashi'];
        $paksha=$n<=15?'shukla':'krishna';
        $name=$n===15?'Purnima':($n===30?'Amavasya':$names[($n-1)%15]);
    } elseif ($kind==='karana-half') {
        $name=match($n) {1=>'Kimstughna',58=>'Shakuni',59=>'Chatushpada',60=>'Naga',
            default=>['Bava','Balava','Kaulava','Taitila','Gara','Vanija','Vishti'][($n-2)%7]};
    } elseif ($kind==='nakshatra') {
        $name=['Ashvini','Bharani','Krittika','Rohini','Mrigashirsha','Ardra','Punarvasu','Pushya','Ashlesha','Magha',
            'Purva Phalguni','Uttara Phalguni','Hasta','Chitra','Svati','Vishakha','Anuradha','Jyeshtha','Mula',
            'Purva Ashadha','Uttara Ashadha','Shravana','Dhanishtha','Shatabhisha','Purva Bhadrapada','Uttara Bhadrapada','Revati'][$n-1];
    } else {
        $name=['Vishkambha','Priti','Ayushman','Saubhagya','Shobhana','Atiganda','Sukarma','Dhriti','Shula','Ganda',
            'Vriddhi','Dhruva','Vyaghata','Harshana','Vajra','Siddhi','Vyatipata','Variyana','Parigha','Shiva',
            'Siddha','Sadhya','Shubha','Shukla','Brahma','Indra','Vaidhriti'][$n-1];
    }
    return ['kind'=>$kind,'index'=>$n,'name'=>$name,'paksha'=>$paksha];
}
function mod_astro_calendar__local(string $utc,DateTimeZone $zone): array {
    try {return cms_core_api_call('block.position.local',['utc'=>$utc,'zone'=>$zone->getName()],null,1);}
    catch(InvalidArgumentException $e) {mod_astro_calendar__reject('invalid_window');}
}
function mod_astro_calendar__render(array $window,string $zone): array {
    $spec=json_decode(file_get_contents(__DIR__.'/module.json'),true,64,JSON_THROW_ON_ERROR)['provides_operations']['render_window']['fields']['window'];
    if (!cms_core_api_type($window,$spec)||$window['schema']!==1||$window['algorithm']!=='sampled-lunar-boundaries-v1'||
        $window['coverage']!=='sampled-crossings-only'||!in_array($window['ayanamsa'],['lahiri','raman','krishnamurti'],true)||
        count($window['events'])>256||$window['samples']>4096) mod_astro_calendar__reject('invalid_window');
    $engine=$window['engine'];
    if ($engine['provider']===''||$engine['version']===''||strlen($engine['provider'])>256||strlen($engine['version'])>128||
        !preg_match('/^[a-f0-9]{40}$/D',$engine['commit'])||!preg_match('/^[a-f0-9]{64}$/D',$engine['data_sha256'])||
        $engine['frame']!=='apparent-geocentric-true-ecliptic-of-date') mod_astro_calendar__reject('invalid_window');
    $start=mod_astro_calendar__timestamp($window['start_utc']);$end=mod_astro_calendar__timestamp($window['end_utc']);
    if ($end<=$start||$end-$start>7*86400) mod_astro_calendar__reject('invalid_window');
    $tz=mod_astro_calendar__zone($zone);
    $limits=['tithi'=>30,'karana-half'=>60,'nakshatra'=>27,'yoga'=>27];
    $initial=[];$current=[];$last=[];$pairs=[];$rows=[];
    foreach($limits as $kind=>$n) {
        $index=$window['initial'][str_replace('-','_',$kind)];
        $initial[]=mod_astro_calendar__name($kind,$index);$current[$kind]=$index;$last[$kind]=null;
    }
    if ($current['tithi']!==intdiv($current['karana-half']-1,2)+1) mod_astro_calendar__reject('invalid_sequence');
    $previous=$start;
    foreach($window['events'] as $r) {
        $kind=$r['kind'];$index=$r['index'];$entry=mod_astro_calendar__name($kind,$index);
        $a=mod_astro_calendar__timestamp($r['from_utc']);$b=mod_astro_calendar__timestamp($r['to_utc']);
        if ($a<$start||$a>=$end||$b>$end||$b<$a||$b-$a>1||$a<$previous||
            ($last[$kind]!==null&&$a<=$last[$kind])) mod_astro_calendar__reject('invalid_sequence');
        $previous=$a;
        // Exact hit at the start can already be reflected in initial indices.
        if ($index!==$current[$kind]%$limits[$kind]+1&&
            !($a===$start&&$b===$start&&$last[$kind]===null&&$index===$current[$kind]))
            mod_astro_calendar__reject('invalid_sequence');
        $current[$kind]=$index;$last[$kind]=$b;
        $pair=$r['from_utc'].'|'.$r['to_utc'];
        if ($kind==='tithi') $pairs[$pair]['tithi']=$index;
        if ($kind==='karana-half'&&$index%2===1) $pairs[$pair]['karana']=intdiv($index-1,2)+1;
        $rows[]=$entry+['from_utc'=>$r['from_utc'],'to_utc'=>$r['to_utc'],
            'from_local'=>mod_astro_calendar__local($r['from_utc'],$tz),'to_local'=>mod_astro_calendar__local($r['to_utc'],$tz)];
    }
    foreach($pairs as $pair) if (!isset($pair['tithi'],$pair['karana'])||$pair['tithi']!==$pair['karana'])
        mod_astro_calendar__reject('invalid_sequence');
    return ['schema'=>1,'convention'=>'civil-lunar-calendar-v1','quality'=>'development-candidate',
        'coverage'=>$window['coverage'],'zone'=>$zone,'tzdb'=>timezone_version_get(),'ayanamsa'=>$window['ayanamsa'],
        'start_utc'=>$window['start_utc'],'end_utc'=>$window['end_utc'],
        'start_local'=>mod_astro_calendar__local($window['start_utc'],$tz),'end_local'=>mod_astro_calendar__local($window['end_utc'],$tz),
        'engine'=>$engine,'initial'=>$initial,'events'=>$rows,'sunrise_available'=>false];
}
