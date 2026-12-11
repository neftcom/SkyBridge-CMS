<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/timing.php';

function mod_astro_horary__lunar(array $figure,int $days): array {
    $days=mod_astro_horary__days((string)$days);
    $start=(new DateTimeImmutable($figure['instant']['utc']))->getTimestamp();
    $windowEnd=$start+$days*86400;
    $bodies=array_column($figure['chart']['positions'],null,'body');
    $sign=$bodies['moon']['sign'];
    unset($bodies['moon']);
    // The tropical Moon moves forwards. Check both edges of the snapshot's
    // sign so rounding the snapshot at a cusp does not skip an ingress.
    $edges=[];
    foreach([($sign-1)*30,($sign%12)*30] as $degree) $edges[]=['id'=>'s'.$degree,'degrees'=>(string)$degree];
    $probeEnd=min($windowEnd,$start+4*86400);
    $crossings=mod_astro_horary__scan($figure['engine'],$start,$probeEnd,['moon'],$edges);
    $ingress=$crossings[0]??null;
    if(!$ingress&&$probeEnd<$windowEnd) throw new UnexpectedValueException('Lunar ingress unresolved.');
    $end=$ingress?strtotime($ingress['to_utc']):$windowEnd;
    $targets=mod_astro_horary__aspect_targets();
    $events=[];
    foreach(array_keys($bodies) as $body) {
        foreach(mod_astro_horary__contacts($figure['engine'],$start,$end,['moon',$body],$targets) as $e) {
            if($ingress&&$e['from_utc']>=$ingress['to_utc']) continue;
            $e['boundary_overlap']=$ingress!==null&&$e['to_utc']>=$ingress['from_utc'];
            $events[]=$e+['body'=>$body];
        }
    }
    usort($events,static fn(array $a,array $b): int=>[$a['from_utc'],$a['to_utc'],$a['body']]<=>[$b['from_utc'],$b['to_utc'],$b['body']]);
    return ['start'=>$start,'end'=>$end,'sign'=>$sign,'bodies'=>array_keys($bodies),'ingress'=>$ingress,'events'=>$events];
}
