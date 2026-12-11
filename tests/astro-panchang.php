<?php
if(PHP_SAPI!=='cli') exit(2);
require __DIR__.'/astro-calculations-extended.php';
require_once dirname(__DIR__).'/modules/astro-calculations/solar.php';
require dirname(__DIR__).'/modules/astro-calendar/panchang.php';
$day=mod_astro_calculations__civil_day('2024-03-31','Europe/Amsterdam');
astro_check($day['seconds']===82800&&$day['start_utc']==='2024-03-30T23:00:00Z'&&$day['end_utc']==='2024-03-31T22:00:00Z','23-hour spring date');
$day=mod_astro_calculations__civil_day('2024-10-27','Europe/Amsterdam');
astro_check($day['seconds']===90000&&$day['start_utc']==='2024-10-26T22:00:00Z'&&$day['end_utc']==='2024-10-27T23:00:00Z','25-hour autumn date');
$day=mod_astro_calculations__civil_day('2018-11-04','America/Sao_Paulo');
astro_check($day['seconds']===82800&&mod_astro_calendar__local($day['start_utc'],new DateTimeZone('America/Sao_Paulo'))['time']==='01:00:00','Midnight gap');
$day=mod_astro_calculations__civil_day('2011-12-29','Pacific/Apia');
astro_check($day['next_date']==='2011-12-31','Next existing civil date');
astro_reject(fn()=>mod_astro_calculations__civil_day('2011-12-30','Pacific/Apia'),'civil_date_skipped');
astro_reject(fn()=>mod_astro_calculations__civil_day('2026-02-29','UTC'),'invalid_civil_date');
astro_reject(fn()=>mod_astro_calculations__civil_day('2026-01-01','+05:30'),'invalid_zone');
$begin=mod_astro_calculations__event_time('2026-01-01T00:00:00Z');
$alt=static function(int $t): float {$s=(($t%86400)+86400)%86400;return min($s,86400-$s)/360.0-60;};
$scan=mod_astro_calculations__solar_scan($alt,$begin,$begin+86400,0.0);
astro_check($scan['state']==='rise-then-set'&&count($scan['events'])===2,'Two solar events');
astro_check($scan['events'][0]['from_utc']==='2026-01-01T06:00:00Z'&&$scan['events'][0]['to_utc']==='2026-01-01T06:00:00Z','Exact sunrise');
astro_check($scan['events'][1]['from_utc']==='2026-01-01T18:00:00Z'&&$scan['events'][1]['to_utc']==='2026-01-01T18:00:00Z','Exact sunset');
foreach([20.0=>'sampled-above',-20.0=>'sampled-below'] as $value=>$state) {
    $s=mod_astro_calculations__solar_scan(fn($t)=>(float)$value,$begin,$begin+86400,0.0);
    astro_check($s['state']===$state&&!$s['events'],'No invented solar event');
}
$partial=mod_astro_calculations__solar_scan(fn($t)=>($t-$begin)/86400-0.5,$begin,$begin+86400,0.0);
astro_check($partial['state']==='irregular-crossings'&&count($partial['events'])===1,'Only one crossing is not an ordinary day');
// Test the block kernel directly and the thin application adapter on the same
// deterministic samples. These are numerical boundary checks, not ephemeris data.
foreach([1.0,-1.0] as $direction) {
    $sample=static fn(int $t):float=>$direction*($t-$begin)/86400.0;
    $left=cms_astronomy_solar_scan($sample,$begin-86400,$begin,0.0);
    $right=cms_astronomy_solar_scan($sample,$begin,$begin+86400,0.0);
    astro_check(!$left['events']&&count($right['events'])===1,'Half-open adjacent solar windows');
    astro_check($right['events'][0]===['kind'=>$direction>0?'sunrise':'sunset',
        'from_utc'=>'2026-01-01T00:00:00Z','to_utc'=>'2026-01-01T00:00:00Z'],'Exact boundary owned by next window');
    astro_check($right===mod_astro_calculations__solar_scan($sample,$begin,$begin+86400,0.0),'Shared solar kernel parity');
}
$fraction=static fn(int $t):float=>($t-$begin-1234.5)/86400.0;
$bracket=cms_astronomy_solar_scan($fraction,$begin,$begin+86400,0.0);
astro_check($bracket['events']===[['kind'=>'sunrise','from_utc'=>gmdate('Y-m-d\TH:i:s\Z',$begin+1234),
    'to_utc'=>gmdate('Y-m-d\TH:i:s\Z',$begin+1235)]],'Subsecond root retains enclosing bracket');
astro_reject(fn()=>mod_astro_calculations__solar_scan(fn($t)=>NAN,$begin,$begin+86400,0.0),'invalid_ephemeris');
astro_reject(fn()=>mod_astro_calculations__solar_scan(fn($t)=>0.0,$begin,$begin+172801,0.0),'invalid_event_window');
$solarDef=cms_core_api_definitions()['block.astronomy.solar_window'];
astro_check($solarDef['version']===1&&!isset($solarDef['calculation'])&&cms_core_api_type($bracket,$solarDef['result']['scan']),
    'Internal solar window typed result');
$validSolar=['start_utc'=>$begin,'end_utc'=>$begin+86400,'latitude'=>'51.4779','longitude'=>'0','threshold_degrees'=>'0'];
foreach([['end_utc'=>$begin],['end_utc'=>$begin+172801],['threshold_degrees'=>'NaN'],['threshold_degrees'=>'91'],
    ['latitude'=>'91'],['start_utc'=>PHP_INT_MIN],['provider'=>'arbitrary']] as $bad) {
    try {cms_core_api_call('block.astronomy.solar_window',array_replace($validSolar,$bad),null,1);}
    catch(InvalidArgumentException $e) {continue;}
    throw new LogicException('Invalid solar API input accepted');
}
astro_check(!class_exists('Astronomy\\Time',false),'Malformed windows rejected before loading vendor');
$upstream=new class($a,$begin) implements VedaAstroSolarProvider {
    public string $mode='normal';
    public function __construct(private array $chart,private int $start) {}
    public function angularIdentity(): array {
        return array_intersect_key($this->chart['engine'],array_fill_keys(['provider','version','commit','data_sha256','frame'],true));
    }
    public function angularSample(int $utc,array $profile,array $bodies): array {
        $day=($utc-$this->start)/86400;$out=[];
        // Moon–Sun crosses 12 degrees at 06:00:00.5, same solar bracket.
        $base=$this->mode==='boundary'?12-13*21600.5/86400:6.25;
        foreach($bodies as $body) $out[$body]=['longitude'=>mod_astro_calculations__angle($body==='sun'?$day:$base+14*$day),'speed'=>$body==='sun'?1.0:14.0];
        return $out;
    }
    public function solarAltitude(int $utc,float $lat,float $lon): float {
        if ($this->mode==='polar-above') return 20.0;
        if ($this->mode==='polar-below') return -20.0;
        $s=(($utc%86400)+86400)%86400;
        $shift=$this->mode==='boundary'?0.5:0.0;
        return min($s-$shift,86400-$s+$shift)/360.0-60.0;
    }
};
$in=['date'=>'2026-01-01','zone'=>'UTC','latitude'=>'28.6139','longitude'=>'77.2090','ayanamsa'=>'lahiri','sunrise_convention'=>'geometric-centre'];
$source=mod_astro_calculations__panchang_window($in,$upstream);
$p=cms_module_package('astro-calendar');$calc=cms_module_package('astro-calculations');
$definition=$p['provides_operations']['render_panchang'];
astro_check($calc['provides_operations']['panchang_window']['result']['window']===$definition['fields']['window'],'Same typed contract');
astro_check(cms_core_api_type($source,$definition['fields']['window']),'Astronomical source result type');
$graph=cms_core_api_compile_read_job([
    'astronomy'=>['operation'=>'module.astro-calculations.panchang_window','input'=>$in],
    'panchang'=>['operation'=>'module.astro-calendar.render_panchang','input'=>[],'bindings'=>['window'=>['request'=>'astronomy','field'=>'window']]]
]);
astro_check(count($graph['layers'])===2,'Core graph binding');
$r=mod_astro_calendar__panchang($source);
astro_check(cms_core_api_type($r,$definition['result']),'Calendar result type');
astro_check(count($r['traditional_day'])===1&&count($r['limbs'])===4&&$r['vara'][0]['weekday']===4&&$r['vara'][0]['name']==='Guruvara','Five limbs and traditional day');
astro_check($r['traditional_day'][0]['start']['from_utc']==='2026-01-01T06:00:00Z'&&$r['traditional_day'][0]['end']['from_utc']==='2026-01-02T06:00:00Z','Sunrise-to-sunrise bounds');
astro_check(count($r['daylight_eighths'])===8&&count($r['daylight_fifteenths'])===15&&$r['rahu_kala'][0]['number']===6,'Thursday eighth convention');
astro_check($r['rahu_kala'][0]['start']['from_utc']==='2026-01-01T13:30:00Z'&&$r['rahu_kala'][0]['end']['to_utc']==='2026-01-01T15:00:00Z','Twelve-hour day eighths');
foreach(['daylight_eighths','daylight_fifteenths'] as $k) {
    $slots=$r[$k];
    for($i=1;$i<count($slots);++$i) astro_check($slots[$i-1]['end']===$slots[$i]['start'],'Slot continuity');
    astro_check($slots[0]['start']['from_utc']==='2026-01-01T06:00:00Z'&&end($slots)['end']['to_utc']==='2026-01-01T18:00:00Z','Slots cover daylight');
}
$upstream->mode='boundary';$source=mod_astro_calculations__panchang_window($in,$upstream);$r=mod_astro_calendar__panchang($source);
$limbs=array_column($r['limbs'],null,'kind');
astro_check($limbs['tithi']['state']==='boundary-uncertain'&&$limbs['tithi']['from']['index']===1&&$limbs['tithi']['to']['index']===2,'Overlapping sunrise and tithi roots retain uncertainty');
foreach(['polar-above','polar-below'] as $mode) {
    $upstream->mode=$mode;$r=mod_astro_calendar__panchang(mod_astro_calculations__panchang_window($in,$upstream));
    astro_check(!$r['day']['events']&&!$r['vara']&&!$r['limbs']&&!$r['traditional_day']&&!$r['daylight_eighths']&&!$r['rahu_kala'],'No fake polar calendar '.$mode);
}
$reject=static function(callable $fn,string $code): void {
    try {$fn();}catch(AstroCalendarInput $e){astro_check($e->getMessage()===$code,$code.' vs '.$e->getMessage());return;}throw new LogicException('Expected '.$code);
};
$upstream->mode='normal';$source=mod_astro_calculations__panchang_window($in,$upstream);
$bad=$source;$bad['day']['seconds']+=1;$reject(fn()=>mod_astro_calendar__panchang($bad),'invalid_solar_day');
$bad=$source;$bad['at_sunrise']=[];$reject(fn()=>mod_astro_calendar__panchang($bad),'invalid_solar_day');
$bad=$source;$bad['tzdb']='unavailable';$reject(fn()=>mod_astro_calendar__panchang($bad),'invalid_solar_day');
$bad=$source;$bad['day']['events'][1]['kind']='sunrise';$reject(fn()=>mod_astro_calendar__panchang($bad),'invalid_solar_day');
$bad=$source;$bad['at_sunrise'][0]['from_indices']['tithi']=30;$reject(fn()=>mod_astro_calendar__panchang($bad),'invalid_sequence');
$event=['target'=>'b1','angle'=>'0.0000000000','from_utc'=>'2026-01-01T00:00:00Z',
    'to_utc'=>'2026-01-01T00:00:01Z','direction'=>'increasing'];
$scans=array_fill_keys(['elongation','nakshatra','yoga'],[$event]);
$read=static fn(array $input):array=>mod_astro_calculations__traditional_call('panchang_boundaries',$input)['events'];
astro_check(array_column($read($scans),'kind')===['karana-half','nakshatra','tithi','yoga'],'Stable coincident boundary labels');
$scans['yoga'][0]['target']='b28';
astro_reject(fn()=>$read($scans),'invalid_event_target');
$scans['yoga']=[];
$scans['elongation'][0]['direction']='decreasing';
astro_reject(fn()=>$read($scans),'event_unwrap');
echo "ASTRO_LOCAL_PANCHANG_DAYLIGHT_AND_DST=PASS\n";
