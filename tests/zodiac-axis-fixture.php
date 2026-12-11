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
    $local=cms_core_api_call('block.position.local_vectors',['latitude_origin'=>$in['latitude'],
        'longitude_origin'=>$in['longitude'],'direction'=>'ecef_to_enu','vectors'=>array_column($rows,'vector')],null,1);
    $directions=[];
    foreach($rows as $i=>$row)$directions[]=['id'=>$row['id'],'earth'=>$row['vector'],'local'=>$local['vectors'][$i]];
    return ['utc'=>$in['utc'],'source_frame'=>$in['source_frame'],'directions'=>$directions];
}
function veda_fixture_houses(string $offset='24',float $asc=350.0,float $mc=245.0): array {
    $cusps=[];
    for($i=0;$i<12;$i++)$cusps[]=['house'=>$i+1,'longitude'=>sprintf('%.17H',fmod($asc+30*$i,360.0))];
    return ['ayanamsa'=>$offset,'ascendant'=>sprintf('%.17H',$asc),'midheaven'=>sprintf('%.17H',$mc),'cusps'=>$cusps];
}

function veda_fixture_axes(int $utc,array $observer,string $offset,$unused,callable $transform): array {
    require_once dirname(__DIR__)."/system/core/service-blocks/astronomy/celestial-observer-vectors.php";
    $axes=cms_astronomy_ecliptic_bases(['utc'=>$utc,'latitude'=>$observer['latitude'],
        'longitude'=>$observer['longitude'],'offset_degrees'=>$offset],$transform);
    return veda_zodiac_ring($axes);
}
