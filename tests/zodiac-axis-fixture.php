<?php
// SPDX-License-Identifier: MIT
// Synthetic dated axis rotation for testing the real Position projection and
// browser geometry. Not an astronomical provider or qualification of one.
function veda_fixture_zodiac_transform(array $in): array {
    $phase=($in['utc']-946728000)/240.0;
    $rows=[];
    foreach($in['directions'] as $d) {
        $a=deg2rad((float)$d['longitude_degrees']+$phase);
        $rows[]=['id'=>$d['id'],'vector'=>[sprintf('%.17H',cos($a)),sprintf('%.17H',sin($a)),'0']];
    }
    return ['utc'=>$in['utc'],'source_frame'=>$in['source_frame'],'target_frame'=>$in['target_frame'],'directions'=>$rows];
}
function veda_fixture_houses(string $offset='24',float $asc=350.0,float $mc=245.0): array {
    $cusps=[];
    for($i=0;$i<12;$i++)$cusps[]=['house'=>$i+1,'longitude'=>sprintf('%.17H',fmod($asc+30*$i,360.0))];
    return ['ayanamsa'=>$offset,'ascendant'=>sprintf('%.17H',$asc),'midheaven'=>sprintf('%.17H',$mc),'cusps'=>$cusps];
}
