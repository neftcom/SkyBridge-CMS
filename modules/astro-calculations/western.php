<?php
// SPDX-License-Identifier: MIT
function mod_astro_calculations__western_natal(array $chart): ?array {
    if($chart['profile']['id']!=='western-natal'||$chart['profile']['zodiac']!=='tropical') return null;
    $positions=[];
    foreach(mod_astro_calculations__aspect_bodies($chart['positions']) as $row)
        $positions[]=['body'=>$row['body'],'longitude'=>$row['longitude'],'speed'=>$row['speed']];
    return mod_astro_calculations__traditional_call('western_natal_indicators',[
        'ascendant'=>$chart['ascendant'],'midheaven'=>$chart['midheaven'],'positions'=>$positions
    ]);
}
