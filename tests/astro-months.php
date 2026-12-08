<?php
if(PHP_SAPI!=='cli') exit(2);
require __DIR__.'/astro-calculations-extended.php';
require dirname(__DIR__).'/modules/astro-calculations/months.php';
require dirname(__DIR__).'/modules/astro-calendar/months.php';
$anchor=mod_astro_calculations__event_time('2026-06-01T12:00:00Z');
$upstream=new class($a,$anchor) implements VedaAstroAngularProvider {
    public string $mode='ordinary';
    public function __construct(private array $chart,private int $anchor) {}
    public function angularIdentity(): array {
        return array_intersect_key($this->chart['engine'],array_fill_keys(['provider','version','commit','data_sha256','frame'],true));
    }
    public function angularSample(int $utc,array $profile,array $bodies): array {
        $day=($utc-$this->anchor)/86400;
        [$sun0,$sunRate,$month]=match($this->mode) {
            'adhika'=>[36.0,0.9,28.8],
            'kshaya'=>[64.5,1.1,31.0],
            default=>[45.0,1.0,30.0]
        };
        $sun=$sun0+$sunRate*$day;$elongation=360.0*($day+5)/$month;$out=[];
        foreach($bodies as $body) $out[$body]=['longitude'=>mod_astro_calculations__angle($body==='sun'?$sun:$sun+$elongation),
            'speed'=>$body==='sun'?$sunRate:$sunRate+360/$month];
        return $out;
    }
};
$in=['anchor_utc'=>'2026-06-01T12:00:00Z','ayanamsa'=>'lahiri'];
$source=mod_astro_calculations__month_window($in,$upstream);
$cal=cms_module_package('astro-calendar');$calc=cms_module_package('astro-calculations');$def=$cal['provides_operations']['render_month'];
astro_check($calc['provides_operations']['month_window']['result']['window']===$def['fields']['window'],'Exact typed source binding for month');
astro_check(cms_core_api_type($source,$def['fields']['window']),'Astronomical context type');
$graph=cms_core_api_compile_read_job([
    'astronomy'=>['operation'=>'module.astro-calculations.month_window','input'=>$in],
    'calendar'=>['operation'=>'module.astro-calendar.render_month','input'=>['zone'=>'Asia/Kolkata'],
        'bindings'=>['window'=>['request'=>'astronomy','field'=>'window']]]
]);
astro_check(count($graph['layers'])===2,'Core graph type binding');
$r=mod_astro_calendar__month_render($source,'Asia/Kolkata');
astro_check(cms_core_api_type($r,$def['result']),'Calendar result type');
astro_check($r['amanta']['state']==='ordinary'&&$r['amanta']['name']==='Jyeshtha'&&$r['amanta']['ingress_count']===1&&$r['amanta']['paksha']==='shukla','Ordinary Amanta waxing phase');
astro_check($r['purnimanta']['state']==='ordinary'&&$r['purnimanta']['name']==='Jyeshtha'&&$r['purnimanta']['paksha']==='shukla','Same ordinary waxing name');
astro_check($r['anchor_local']['time']==='17:30:00'&&$r['anchor_local']['offset']==='+05:30','Local display only');
$waning=mod_astro_calendar__month_render(mod_astro_calculations__month_window(
    array_replace($in,['anchor_utc'=>gmdate('Y-m-d\TH:i:s\Z',$anchor+15*86400)]),$upstream),'UTC');
astro_check($waning['amanta']['name']==='Jyeshtha'&&$waning['amanta']['paksha']==='krishna','Amanta waning retains name');
astro_check($waning['purnimanta']['name']==='Ashadha'&&$waning['purnimanta']['paksha']==='krishna','Purnimanta ordinary waning advances');
$upstream->mode='adhika';
$leap=mod_astro_calendar__month_render(mod_astro_calculations__month_window($in,$upstream),'UTC');
astro_check($leap['amanta']['state']==='adhika'&&$leap['amanta']['name']==='Jyeshtha'&&$leap['amanta']['ingress_count']===0,'No solar ingress means additional lunar month');
astro_check($leap['purnimanta']['state']==='exceptional-review'&&$leap['purnimanta']['name']==='','Exceptional Purnimanta withheld');
$upstream->mode='kshaya';
$omitted=mod_astro_calendar__month_render(mod_astro_calculations__month_window($in,$upstream),'UTC');
astro_check($omitted['amanta']['state']==='kshaya-candidate'&&$omitted['amanta']['name']===''&&$omitted['amanta']['ingress_count']===2,'Two solar ingresses flagged, name not guessed');
$bracket=['kind'=>'new-moon','from_utc'=>'2026-06-01T12:00:00Z','to_utc'=>'2026-06-01T12:00:01Z','solar_sign_from'=>2,'solar_sign_to'=>2];
astro_check(mod_astro_calendar__month_pair([$bracket],$anchor)['state']==='boundary-uncertain','Month boundary fractional bracket');
$pair=$r['amanta']['bounds'][0];$opening=$pair['opening'];$closing=$pair['closing'];
$overlap=['sign'=>3,'from_utc'=>$closing['from_utc'],'to_utc'=>$closing['to_utc']];
astro_check(mod_astro_calendar__month_classify($opening,$closing,[$overlap])['state']==='boundary-uncertain','Ingress overlaps new moon boundary');
$bad=$source;$bad['phases'][1]['kind']=$bad['phases'][0]['kind'];
$reject=static function(callable $fn,string $code): void {
    try {$fn();}catch(AstroCalendarInput $e){astro_check($e->getMessage()===$code,$code.' vs '.$e->getMessage());return;}throw new LogicException('Expected '.$code);
};
$reject(fn()=>mod_astro_calendar__month_render($bad,'UTC'),'invalid_month_window');
$bad=$source;$bad['solar_ingresses'][1]['sign']=$bad['solar_ingresses'][0]['sign'];
$reject(fn()=>mod_astro_calendar__month_render($bad,'UTC'),'invalid_month_window');
$bad=$source;$bad['anchor_utc']='2026-06-02T12:00:00Z';
$reject(fn()=>mod_astro_calendar__month_render($bad,'UTC'),'invalid_month_window');
$reject(fn()=>mod_astro_calendar__month_render($source,'+03:00'),'invalid_zone');
echo "ASTRO_AMANTA_PURNIMANTA_ADHIKA_KSHAYA=PASS\n";
