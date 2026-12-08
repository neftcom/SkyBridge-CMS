<?php
if(PHP_SAPI!=='cli') exit(2);
require __DIR__.'/astro-calculations-extended.php';
require dirname(__DIR__).'/modules/astro-calendar/model.php';
$p=cms_module_package('astro-calendar');$source=cms_module_package('astro-calculations');
astro_check($p['requires']===[]&&$p['storage']==='none'&&$p['group']==='services','Independent calendar package');
astro_check(($p['core_blocks']['position']??null)===['api'=>1,'min_version'=>'0.1.1'],'Shared civil time block');
foreach(['utc','zone','local'] as $op) {
    cms_core_block_api_assert_caller('block.position.'.$op,dirname(__DIR__).'/modules/astro-calendar/model.php',1);
}
astro_check(mod_astro_calendar__timestamp('1970-01-01T00:00:00Z')===0,'UTC epoch');
astro_check(!cms_module_requested_state(cms_module_extension_definition($p),[],'astro-calendar'),'Off by default');
astro_check($source['provides_operations']['lunar_window']['result']['window']===$p['provides_operations']['render_window']['fields']['window'],'Exact typed source binding');
$compiled=cms_core_api_compile_read_job([
    'lunar'=>['operation'=>'module.astro-calculations.lunar_window','input'=>$window],
    'calendar'=>['operation'=>'module.astro-calendar.render_window','input'=>['zone'=>'Asia/Kolkata'],
        'bindings'=>['window'=>['request'=>'lunar','field'=>'window']]]
]);
astro_check(count($compiled['layers'])===2,'Core graph can bind lunar window');
$result=mod_astro_calendar__render($lunar,'Asia/Kolkata');
astro_check(cms_core_api_type($result,$p['provides_operations']['render_window']['result']),'Calendar output exact type');
astro_check($result['initial'][0]['name']==='Amavasya'&&$result['initial'][1]['name']==='Naga'&&!$result['sunrise_available'],'Initial names and not sunrise');
astro_check($result['start_local']['time']==='05:30:00'&&$result['start_local']['offset']==='+05:30','Half-hour local zone');
$k=[];for($i=1;$i<=60;++$i) $k[]=mod_astro_calendar__name('karana-half',$i)['name'];
$freq=array_count_values($k);
foreach(['Kimstughna','Shakuni','Chatushpada','Naga'] as $name) astro_check($freq[$name]===1,'Fixed karana '.$name);
foreach(['Bava','Balava','Kaulava','Taitila','Gara','Vanija','Vishti'] as $name) astro_check($freq[$name]===8,'Moving karana '.$name);
astro_check(count($freq)===11&&$k[0]==='Kimstughna'&&$k[57]==='Shakuni'&&$k[59]==='Naga','Karana order');
$tz=mod_astro_calendar__zone('Europe/Amsterdam');
$first=mod_astro_calendar__local('2024-10-27T00:30:00Z',$tz);
$second=mod_astro_calendar__local('2024-10-27T01:30:00Z',$tz);
astro_check($first['time']===$second['time']&&$first['offset']==='+02:00'&&$second['offset']==='+01:00','Repeated civil time disambiguated');
$reject=static function(callable $fn,string $code): void {
    try {$fn();}catch(AstroCalendarInput $e){astro_check($e->getMessage()===$code,$code);return;}throw new LogicException('Expected '.$code);
};
$reject(fn()=>mod_astro_calendar__render($lunar,'+05:30'),'invalid_zone');
$reject(fn()=>mod_astro_calendar__timestamp('2024-02-30T00:00:00Z'),'invalid_window');
$reject(fn()=>mod_astro_calendar__timestamp('2024-01-01T00:00:60Z'),'invalid_window');
$bad=$lunar;$bad['initial']['tithi']=1;$reject(fn()=>mod_astro_calendar__render($bad,'UTC'),'invalid_sequence');
$bad=$lunar;$bad['events']=array_values(array_filter($bad['events'],fn($r)=>$r['kind']!=='tithi'));
$reject(fn()=>mod_astro_calendar__render($bad,'UTC'),'invalid_sequence');
$bad=$lunar;$bad['events'][0]['to_utc']=$window['end_utc'];$reject(fn()=>mod_astro_calendar__render($bad,'UTC'),'invalid_sequence');
echo "ASTRO_CALENDAR_NAMES_AND_LOCAL_TIME=PASS\n";
