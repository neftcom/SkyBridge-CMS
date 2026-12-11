<?php
// SPDX-License-Identifier: MIT
// Called with the independently installed module as the working directory.
if(PHP_SAPI!=='cli') exit(2);
require getcwd().'/modules/astro-horary/lunar.php';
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

$lunar=mod_astro_horary__lunar($figure,7);
$ingress=$lunar['ingress'];
if($lunar['sign']!==8||$lunar['bodies']!==['sun','mercury','venus','mars','jupiter','saturn']
    ||$ingress['target']!=='s240'||$ingress['direction']!=='increasing') throw new LogicException('Scorpio to Sagittarius ingress');
$lng=[];
foreach(['from_utc','to_utc'] as $key) {
    $raw=cms_core_api_call('block.astronomy.angular_sample',['utc'=>strtotime($ingress[$key]),'ayanamsa'=>'none','bodies'=>['moon']],null,1);
    $lng[]=(float)$raw['positions'][0]['longitude'];
}
if($lng[0]>240||$lng[1]<240||$lunar['end']-$lunar['start']>=4*86400) throw new LogicException('Lunar sign boundary bracket');
$times=array_column($lunar['events'],'from_utc');
$sorted=$times;sort($sorted);
$mars=array_values(array_filter($lunar['events'],static fn($e)=>$e['body']==='mars'));
if($times!==$sorted||count($mars)!==1||$mars[0]['aspect']!==90||$mars[0]['from_utc']!==$events[0]['from_utc']
    ||$mars[0]['boundary_overlap']) throw new LogicException('Contact missing or beyond lunar sign');
$day=mod_astro_horary__lunar($figure,1);
if($day['ingress']!==null||$day['end']-$day['start']!==86400) throw new LogicException('Shorter user window');
echo "HORARY_LUNAR=PASS six lanes, independently bracketed sign change, Moon–Mars contact, one-day limit\n";
