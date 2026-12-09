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
