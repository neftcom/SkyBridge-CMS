<?php
// SPDX-License-Identifier: MIT
// Run from the qualification site with the staged, pinned ephemeris.
if(PHP_SAPI!=='cli') exit(2);
require getcwd().'/modules/astro-prashna/method.php';
require getcwd().'/modules/astro-calculations/provider.php';
require getcwd().'/modules/astro-calculations/facts.php';
$provider=new VedaAstroPhpCandidate(mod_astro_calculations__candidate_root());
foreach([['2000-01-01T12:00:00','UTC','51.4779','0'],['2024-04-08T15:00:00','America/Sao_Paulo','-23.55','-46.63']] as [$time,$zone,$lat,$lon]) {
    $in=['local_time'=>$time,'zone'=>$zone,'offset'=>'','latitude'=>$lat,'longitude'=>$lon];
    $f=mod_astro_prashna__chart($in);
    $old=mod_astro_calculations__chart($in+['profile'=>'prashna'],$provider);
    $saved=array_column($old['positions'],null,'body');
    foreach($f['positions'] as $row) foreach(['longitude','sign','house','navamsa'] as $k)
        if($saved[$row['body']][$k]!==$row[$k]) throw new LogicException('Archive mismatch '.$row['body'].' '.$k);
    foreach($f['divisions'] as $key=>$division)
        if($division['asc_sign']!==mod_astro_calculations__sign_groups($old,$key)['asc_sign']) throw new LogicException($key.' Lagna');
    $timeline=mod_astro_prashna__timeline($f['epoch']);
    $window=mod_astro_calculations__lunar_window(['start_utc'=>$f['utc'],'end_utc'=>$timeline['end'],'ayanamsa'=>'lahiri'],$provider);
    if($window['initial']!==$f['initial']||!$timeline['events']||$timeline['events']!==$window['events'])
        throw new LogicException('Archive lunar timeline mismatch');
    $state=$f['initial'];
    foreach($timeline['events'] as $e) {
        $key=str_replace('-','_',$e['kind']);$limit=['tithi'=>30,'karana_half'=>60,'nakshatra'=>27,'yoga'=>27][$key];
        $dt=strtotime($e['to_utc'])-strtotime($e['from_utc']);
        if($e['index']!==$state[$key]%$limit+1||$dt<0||$dt>1) throw new LogicException('Invalid transition');
        $state[$key]=$e['index'];
    }
}
echo "PRASHNA_PARITY=PASS two hemispheres, D1 and D9, both nodes, whole-sign houses, lunar indices and UTC brackets\n";
