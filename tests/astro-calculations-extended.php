<?php
if(PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/modules/astro-calculations/facts.php';
require_once dirname(__DIR__).'/modules/astro-calculations/events.php';
require __DIR__.'/astro-calculations-model.php';
$expected=[1=>9,2=>4,3=>5,4=>6,7=>3,9=>9,10=>5,12=>7,16=>11,20=>10,24=>2,27=>1,30=>7,40=>12,45=>1,60=>2];
// Sagittarius 26.789 degrees: explicit, separate formulas, not harmonic shortcuts.
foreach($expected as $d=>$sign) astro_check(mod_astro_calculations__varga_sign('266.7890000000',$d)===$sign,'Sagittarius fixture D'.$d);
astro_check(mod_astro_calculations__varga_sign('14.9999999999',2)===5&&mod_astro_calculations__varga_sign('15.0000000000',2)===4,'D2 exact boundary');
astro_check(mod_astro_calculations__varga_sign('30.0000000000',2)===4&&mod_astro_calculations__varga_sign('45.0000000000',2)===5,'D2 even sign reversal');
astro_check(mod_astro_calculations__varga_sign('7.5000000000',4)===4,'D4 angular quarters');
astro_check(mod_astro_calculations__varga_sign('30.0000000000',7)===8,'D7 even sign starts seventh');
astro_check(mod_astro_calculations__varga_sign('30.0000000000',10)===10,'D10 even sign starts ninth');
foreach([[0,1],[5,11],[10,9],[18,3],[25,7],[30,2],[35,6],[42,12],[50,10],[55,8]] as [$lon,$sign])
    astro_check(mod_astro_calculations__varga_sign(number_format($lon,10,'.',''),30)===$sign,'Unequal D30 band '.$lon);
foreach(mod_astro_calculations__varga_ids() as $n) for($i=0;$i<12;++$i) {
    $sign=mod_astro_calculations__varga_sign(number_format($i*30,10,'.',''),$n);
    astro_check($sign>=1&&$sign<=12,'All signs at exact boundaries');
}
$f=mod_astro_calculations__facts($a);$g=mod_astro_calculations__facts($b);
$v=$f['traditional']['vargas'];
astro_check(count($v['divisions'])===16&&count($v['rows'])===13&&count($v['rows'][0]['signs'])===16,'All sixteen maps and all objects');
astro_check($g['traditional']['vargas']===null,'Tropical does not inherit vargas');
astro_check(mod_astro_calculations__sign_conditions('mercury',6,true)===['domicile'=>true,'exaltation'=>true,'fall'=>false,'detriment'=>false],'Mercury Virgo dual dignity');
astro_check(mod_astro_calculations__sign_conditions('mercury',12,true)['fall']&&mod_astro_calculations__sign_conditions('mercury',12,true)['detriment'],'Mercury Pisces dual condition');
astro_check(mod_astro_calculations__sign_conditions('mercury',12,false)['detriment']===null,'No Western detriment in Jyotisha');
astro_check(mod_astro_calculations__sign_conditions('north-node',1,true)===null,'No invented node dignity');
astro_check(count($g['traditional']['house_rulers'])===12&&count($g['traditional']['horary']['solar_proximity'])===5,'House rulers and horary geometry');
astro_check($f['traditional']['horary']===null,'Natal not a question chart');
$start=mod_astro_calculations__event_time('2026-01-01T00:00:00Z');
$root=mod_astro_calculations__angular_crossings(fn($t)=>359.0+($t-$start)/100.0,$start,$start+200,['zero'=>0.0],60);
astro_check(count($root['events'])===1&&$root['events'][0]['from_utc']==='2026-01-01T00:01:40Z'&&$root['events'][0]['direction']==='increasing','Increasing wrap crossing');
$root=mod_astro_calculations__angular_crossings(fn($t)=>1.0-($t-$start)/100.0,$start,$start+200,['zero'=>0.0],60);
astro_check(count($root['events'])===1&&$root['events'][0]['from_utc']==='2026-01-01T00:01:40Z'&&$root['events'][0]['direction']==='decreasing','Decreasing wrap crossing');
$phase=fn($t)=>($t-$start)/60.0;
$root=mod_astro_calculations__angular_crossings($phase,$start,$start+120,['one'=>1.0,'two'=>2.0],60);
astro_check(count($root['events'])===1&&$root['events'][0]['target']==='one','Shared sample endpoint deduplicated and final endpoint excluded');
$next=mod_astro_calculations__angular_crossings($phase,$start+120,$start+180,['two'=>2.0],60);
astro_check(count($next['events'])===1&&$next['events'][0]['from_utc']===mod_astro_calculations__event_stamp($start+120),'Adjacent window owns boundary');
$root=mod_astro_calculations__angular_crossings(fn($t)=>($t-$start)/103.4,$start,$start+200,['one'=>1.0],60);
astro_check(count($root['events'])===1&&mod_astro_calculations__event_time($root['events'][0]['to_utc'])-mod_astro_calculations__event_time($root['events'][0]['from_utc'])===1,'Noninteger root enclosed in one second');
astro_reject(fn()=>mod_astro_calculations__event_time('2026-02-30T00:00:00Z'),'invalid_event_time');
astro_reject(fn()=>mod_astro_calculations__event_window('2026-01-01T00:00:00Z','2026-02-02T00:00:00Z',31),'invalid_event_window');
// The crossing kernel is now block-owned. Do not copy the former algorithm
// into the application or into its regression tests.
$exact=15.1234567890123;
$precise=static fn(int $t):float=>$exact+($t-$start-60)/100.0;
$expected=mod_astro_calculations__angular_crossings($precise,$start,$start+120,['precise'=>$exact],60);
$direct=cms_astronomy_angular_crossings($precise,$start,$start+120,['precise'=>$exact],
    'cms_geometry_angle','cms_geometry_signed_angle',60);
astro_check($direct===$expected&&count($direct['events'])===1&&$direct['events'][0]['from_utc']==='2026-01-01T00:01:00Z'&&
    $direct['events'][0]['to_utc']===$direct['events'][0]['from_utc'],'Exact binary64 geometry and shared kernel');
$flat=mod_astro_calculations__angular_crossings(fn($t)=>0.0,$start,$start+120,['zero'=>0.0],60);
astro_check(!$flat['events']&&$flat['samples']===3,'Flat phase is not a crossing');
$many=[];for($i=0;$i<60;++$i) $many['b'.($i+1)]=$i*6.0;
$dense=mod_astro_calculations__angular_crossings(fn($t)=>359.0+($t-$start)/100.0,$start,$start+1200,$many,60);
astro_check(array_column($dense['events'],'target')===['b1','b2'],'Dense target order across zero');
astro_reject(fn()=>mod_astro_calculations__angular_crossings(fn($t)=>NAN,$start,$start+120,['zero'=>0.0],60),'invalid_ephemeris');
astro_reject(fn()=>mod_astro_calculations__angular_crossings(fn($t)=>($t-$start)*2.0,$start,$start+120,['zero'=>0.0],60),'event_unwrap');
astro_reject(fn()=>mod_astro_calculations__angular_crossings(fn($t)=>0.0,$start,$start+120,['zero'=>360.0],60),'invalid_event_target');
astro_reject(fn()=>mod_astro_calculations__angular_crossings(fn($t)=>0.0,$start,$start+120,[],60),'invalid_event_window');
astro_reject(fn()=>mod_astro_calculations__angular_crossings(fn($t)=>0.0,$start,$start+31*86400,['zero'=>0.0],60),'event_budget');
astro_reject(fn()=>mod_astro_calculations__angular_crossings(fn($t)=>0.0,PHP_INT_MAX-200,PHP_INT_MAX,['zero'=>0.0],60),'invalid_event_time');
$angular=new class($a,$start) implements VedaAstroAngularProvider {
    public function __construct(private array $chart,private int $start) {}
    public function angularIdentity(): array {return array_intersect_key($this->chart['engine'],array_fill_keys(['provider','version','commit','data_sha256','frame'],true));}
    public function angularSample(int $utc,array $profile,array $bodies): array {
        $day=($utc-$this->start)/86400;$out=[];
        foreach($bodies as $body) {
            $lon=$body==='moon'?359.0+14.0*$day:0.0+1.0*$day;
            $out[$body]=['longitude'=>mod_astro_calculations__angle($lon),'speed'=>$body==='moon'?14.0:1.0];
        }
        return $out;
    }
};
$window=['start_utc'=>'2026-01-01T00:00:00Z','end_utc'=>'2026-01-02T00:00:00Z','ayanamsa'=>'lahiri'];
$lunar=mod_astro_calculations__lunar_window($window,$angular);
astro_check($lunar['initial']['tithi']===30&&$lunar['initial']['karana_half']===60,'Initial new moon approach');
astro_check(count(array_filter($lunar['events'],fn($r)=>$r['kind']==='tithi'&&$r['index']===1))===1,'Tithi wraps to one');
astro_check(count(array_filter($lunar['events'],fn($r)=>$r['kind']==='karana-half'&&$r['index']===1))===1,'Karana wraps to one');
$transit=mod_astro_calculations__transit_window($a,['start_utc'=>$window['start_utc'],'end_utc'=>$window['end_utc'],'body'=>'moon','natal_body'=>'sun','aspect'=>0],$angular);
astro_check($transit['snapshot_sha256']===$a['sha256']&&$transit['scan']['coverage']==='sampled-crossings-only','Transit provenance and scope');
echo "ASTRO_EXTENDED_VARGAS_DIGNITIES_EVENTS=PASS\n";
