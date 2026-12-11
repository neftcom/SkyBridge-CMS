<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/method.php';

function mod_astro_horary__days(string $choice): int {
    if(!in_array($choice,['1','7','30'],true)) throw new InvalidArgumentException('Invalid horary search interval.');
    return (int)$choice;
}

function mod_astro_horary__aspect_targets(): array {
    $rows=cms_core_api_call('block.astrology.aspect_directions',['profile'=>'major'],null,1)['targets'];
    $angles=$types=[];
    foreach($rows as $row) {
        $id='a'.$row['degrees'];
        $angles[]=['id'=>$id,'degrees'=>(string)$row['degrees']];
        $types[$id]=$row['aspect'];
    }
    return ['angles'=>$angles,'types'=>$types];
}

function mod_astro_horary__scan(array $engine,int $start,int $end,array $bodies,array $angles): array {
    $result=cms_core_api_call('block.astronomy.angular_window',[
        'start_utc'=>$start,'end_utc'=>$end,'step_seconds'=>10800,'ayanamsa'=>'none',
        'phase'=>count($bodies)===2?'difference':'longitude','bodies'=>$bodies,'reference_degrees'=>'','targets'=>$angles
    ],null,1);
    foreach($result['engine'] as $key=>$value) {
        if(($engine[$key]??null)!==$value) throw new UnexpectedValueException('Horary ephemeris changed.');
    }
    // A contact already exact at the instant of the question belongs to the figure.
    $origin=gmdate('Y-m-d\TH:i:s\Z',$start);
    return array_values(array_filter($result['scan']['events'],static fn(array $e): bool=>$e['to_utc']>$origin));
}

function mod_astro_horary__timing(array $figure,array $reading,int $days): array {
    $days=mod_astro_horary__days((string)$days);
    $start=(new DateTimeImmutable($figure['instant']['utc']))->getTimestamp();
    $end=$start+$days*86400;
    $bodies=[$reading['querent'],$reading['subject']];
    $report=['start'=>$start,'end'=>$end,'shared'=>$bodies[0]===$bodies[1],'events'=>[]];
    if($report['shared']) return $report;
    $report['events']=mod_astro_horary__contacts($figure['engine'],$start,$end,$bodies,mod_astro_horary__aspect_targets());
    return $report;
}

function mod_astro_horary__contacts(array $engine,int $start,int $end,array $bodies,array $targets): array {
    $rows=[];
    foreach(mod_astro_horary__scan($engine,$start,$end,$bodies,$targets['angles']) as $event) {
        $rows[]=['aspect'=>$targets['types'][$event['target']],'from_utc'=>$event['from_utc'],'to_utc'=>$event['to_utc']];
    }
    return $rows;
}
