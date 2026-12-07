<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('ac_check')) exit(2);
// A short negative gap invisible on the coarse grid, a coarse plateau,
// and a monotone series. All targets share each physical sample.
$epoch=946728000;$seen=[];
$extremeSample=static function(int $utc)use($epoch,&$seen):array {
    if(isset($seen[$utc])) throw new LogicException('Duplicate extrema sample');
    $seen[$utc]=true;$x=$utc-$epoch;
    return ['short'=>(string)(($x-43)**2-1),'flat'=>(string)max(0,abs($x-60)-20),'monotone'=>(string)$x];
};
$scan=cms_astronomy_extrema_scan($epoch,$epoch+121,20,['short','flat','monotone'],$extremeSample);
ac_check($scan['coverage']==='detected-interior-minima-only'&&$scan['coarse_samples']===7&&
    $scan['evaluations']===count($seen),'Shared adaptive extrema samples');
$short=$scan['targets'][0]['candidates'];
ac_check(count($short)===1&&$short[0]['state']==='neighboring-seconds'&&
    $short[0]['from_utc']===$epoch+42&&$short[0]['to_utc']===$epoch+44&&
    $short[0]['best_from_utc']===$epoch+43&&$short[0]['best_to_utc']===$epoch+43&&
    $short[0]['minimum_value']==='-1','Refine a short hidden gap');
$flat=$scan['targets'][1]['candidates'];
ac_check(count($flat)===1&&$flat[0]['state']==='sampled-plateau'&&$flat[0]['best_from_utc']===$epoch+40&&
    $flat[0]['best_to_utc']===$epoch+80&&$scan['targets'][2]['candidates']===[],'Plateau and monotone coverage');
$two=cms_astronomy_extrema_scan($epoch,$epoch+21,10,['pair'],static fn(int $utc):array=>
    ['pair'=>(string)[0=>10,5=>-1,10=>0,15=>-2,20=>10][$utc-$epoch]]);
$c=$two['targets'][0]['candidates'][0];
ac_check($c['state']==='multiple-sampled-minima'&&$c['best_from_utc']===$epoch+15&&$c['minimum_value']==='-2'&&
    $c['from_utc']===$epoch&&$c['to_utc']===$epoch+20,'Multiple sampled minima are explicit');
ac_reject(fn()=>cms_astronomy_extrema_scan($epoch,$epoch+10,1,['x'],static fn(int $utc):array=>['x'=>'NaN']));
ac_check(!isset(cms_core_api_definitions()['block.astronomy.body_pair_extrema']['calculation']),'Private pair extrema');
echo "ASTRO_ADAPTIVE_EXTREMA=PASS\n";

// The coarse boolean scan cannot see the three-second event. The extrema
// refinement finds it, and shared seed epochs also reveal another target's
// one-second state change (whose own coarse numeric series was flat).
$epoch=946728000;$seen=[];
$ids=['short','second','always'];
$both=static function(int $utc)use($epoch,&$seen):array {
    if(isset($seen[$utc])) throw new LogicException('Duplicate combined physical sample');
    $seen[$utc]=true;$x=$utc-$epoch;$v=($x-43)**2-1;
    return ['values'=>['short'=>(string)$v,'second'=>$x===43?'0':'1','always'=>'-1'],
        'states'=>['short'=>$v<=0,'second'=>$x===43,'always'=>true]];
};
$coarse=cms_astronomy_state_windows($epoch,$epoch+121,20,$ids,static fn(int $utc):array=>[
    'short'=>($utc-$epoch-43)**2<=1,'second'=>$utc===$epoch+43,'always'=>true]);
ac_check($coarse['targets'][0]['events']===[]&&$coarse['targets'][1]['events']===[],'Coarse scan misses both short events');
$result=cms_astronomy_extrema_contacts($epoch,$epoch+121,20,$ids,$both);
ac_check($result['physical_evaluations']===count($seen)&&$result['contacts']['evaluations']===count($seen)&&
    $result['extrema']['coarse_samples']===7&&$result['contacts']['coarse_samples']===7,'Single physical sample cache, baseline coarse count');
foreach([[0,42,45],[1,43,44]] as [$index,$from,$to]) {
    $row=$result['contacts']['targets'][$index];$events=$row['events'];
    ac_check(count($events)===2&&$events[0]['kind']==='enter'&&$events[1]['kind']==='leave'&&
        $events[0]['from_utc']===$epoch+$from-1&&$events[0]['to_utc']===$epoch+$from&&
        $events[1]['from_utc']===$epoch+$to-1&&$events[1]['to_utc']===$epoch+$to,'Adaptive short-event contact brackets');
    ac_check($row['intervals'][0]['from_utc']===$epoch+$from&&$row['intervals'][0]['to_utc_exclusive']===$epoch+$to,'Adaptive short-event interval');
}
ac_check($result['extrema']['targets'][1]['candidates']===[],'Shared seeds not a fabricated numeric minimum');
$clipped=$result['contacts']['targets'][2]['intervals'][0];
ac_check($clipped['start_clipped']&&$clipped['end_clipped']&&$clipped['to_utc_exclusive']===$epoch+121,'Clipped continuous sampled state');
// A contact bisection of the first target reveals the second target. The
// fixed-point seed pass must not discard that newly observed state.
$seen=[];$crossSample=static function(int $utc)use($epoch,&$seen):array {
    if(isset($seen[$utc])) throw new LogicException('Duplicate cross-refinement sample');
    $seen[$utc]=true;$x=$utc-$epoch;
    return ['values'=>['cross'=>(string)(7-$x),'other'=>$x===5?'0':'1'],
        'states'=>['cross'=>$x>=7,'other'=>$x===5]];
};
$cross=cms_astronomy_extrema_contacts($epoch,$epoch+21,10,['cross','other'],$crossSample);
ac_check($cross['contact_passes']>=2&&$cross['physical_evaluations']===count($seen)&&
    $cross['contacts']['targets'][1]['intervals'][0]['from_utc']===$epoch+5&&
    $cross['contacts']['targets'][1]['intervals'][0]['to_utc_exclusive']===$epoch+6,'Cross-target contact-refinement seeds');
ac_reject(fn()=>cms_astronomy_extrema_contacts($epoch,$epoch+11,1,['x'],static fn(int $utc):array=>[
    'values'=>['x'=>'1'],'states'=>['x'=>1]]));
ac_reject(fn()=>cms_astronomy_state_windows($epoch,$epoch+11,1,['x'],static fn(int $utc):array=>['x'=>false],[$epoch-1]));
ac_check(!isset(cms_core_api_definitions()['block.astronomy.body_pair_contact_window']['calculation']),'Private combined event search');
echo "ASTRO_ADAPTIVE_CONTACTS=PASS\n";
