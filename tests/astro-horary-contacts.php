<?php
// SPDX-License-Identifier: MIT
// Called with the independently installed module as the working directory.
if(PHP_SAPI!=='cli') exit(2);
require getcwd().'/modules/astro-horary/timing.php';
$figure=mod_astro_horary__chart(['local_time'=>'2000-01-01T12:00:00','zone'=>'UTC','offset'=>'','latitude'=>'51.4779','longitude'=>'0']);
$reading=['querent'=>'moon','subject'=>'mars'];
$result=mod_astro_horary__timing($figure,$reading,7);
$events=$result['events'];
if(array_column($events,'aspect')!==[90,60]||$events[0]['from_utc']!=='2000-01-02T19:28:04Z'
    ||$events[0]['to_utc']!=='2000-01-02T19:28:05Z') throw new LogicException('J2000 Moon–Mars sequence');
foreach($events as $e) {
    $from=strtotime($e['from_utc']);$to=strtotime($e['to_utc']);
    if($to-$from>1) throw new LogicException('Wide contact bracket');
    $residual=[];
    foreach([$from,$to] as $utc) {
        $raw=cms_core_api_call('block.astronomy.angular_sample',['utc'=>$utc,'ayanamsa'=>'none','bodies'=>['mars','moon']],null,1);
        $pos=array_column($raw['positions'],'longitude','body');
        $distance=abs((float)$pos['moon']-(float)$pos['mars']);
        $residual[]=min($distance,360.0-$distance)-$e['aspect'];
    }
    if($residual[0]*$residual[1]>0.0) throw new LogicException('Longitude samples do not enclose aspect');
}
$empty=mod_astro_horary__timing($figure,$reading,1);
$shared=mod_astro_horary__timing($figure,['querent'=>'moon','subject'=>'moon'],30);
if($empty['events']||$empty['shared']||$shared['events']||!$shared['shared']) throw new LogicException('Empty and shared windows');
echo "HORARY_CONTACTS=PASS J2000 Moon–Mars, independent longitude brackets, empty and shared windows\n";
