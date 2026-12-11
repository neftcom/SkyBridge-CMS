<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__,2).'/system/core/api.php';

function mod_astro_jyotish__chart(array $input): array {
    $instant=cms_core_api_call('block.position.instant',$input,null,1);
    if(abs((float)$instant['latitude'])===90.0) throw new InvalidArgumentException('Undefined ascendant at pole.');
    $epoch=(new DateTimeImmutable($instant['utc']))->getTimestamp();
    $sample=cms_core_api_call('block.astronomy.ephemeris_sample',['utc'=>$epoch,'latitude'=>$instant['latitude'],
        'longitude'=>$instant['longitude'],'ayanamsa'=>'lahiri','houses'=>'equal','nodes'=>'mean'],null,1);
    $positions=[];
    foreach($sample['positions'] as $p) {
        if(!in_array($p['body'],['uranus','neptune','pluto'],true))
            $positions[]=['body'=>$p['body'],'longitude'=>$p['longitude']];
    }
    $chart=cms_core_api_call('block.astrology.sidereal_figure',[
        'ascendant'=>$sample['ascendant'],'midheaven'=>$sample['midheaven'],'ayanamsa'=>$sample['ayanamsa'],'positions'=>$positions],null,1);
    $byBody=array_column($chart['positions'],null,'body');
    $birth=['birth_epoch'=>$epoch,'moon_longitude'=>$byBody['moon']['longitude']];
    $vim=cms_core_api_call('block.astrology.vimshottari',$birth,null,1);
    $yog=cms_core_api_call('block.astrology.yogini',$birth+['moon_nakshatra'=>$chart['initial']['nakshatra']],null,1);
    $maps=array_column($chart['maps'],'signs','body');$strengthInput=[];
    foreach($chart['positions'] as $row) {
        $body=$row['body'];$vargas=[];
        if(!in_array($body,['north-node','south-node'],true)) {
            $signs=array_column($maps[$body],'sign','division');
            foreach([1,2,3,7,9,12,30] as $n) $vargas[]=$signs[$n];
        }
        $strengthInput[]=['body'=>$body,'longitude'=>$row['longitude'],'sign'=>$row['sign'],'vargas'=>$vargas];
    }
    $strength=cms_core_api_call('block.astrology.shadbala_partial',['ascendant'=>$chart['ascendant'],'midheaven'=>$chart['midheaven'],
        'jd_ut1'=>$sample['jd_ut1'],'geographic_longitude'=>$instant['longitude'],'positions'=>$strengthInput,
        'rounded_boundary_disagreement'=>$chart['rounded_boundary_disagreement']],null,1);
    return ['utc'=>$instant['utc'],'provider'=>$sample['provider'],'version'=>$sample['version'],'chart'=>$chart,
        'vimshottari'=>$vim,'yogini'=>$yog,'strength'=>$strength];
}

// Derive the worksheet from the stored D1 signs as well as freshly calculated figures.
function mod_astro_jyotish__ashtakavarga(array $chart): array {
    $positions=[];
    foreach ($chart['positions'] as $row) {
        if (!in_array($row['body'],['north-node','south-node'],true))
            $positions[]=['body'=>$row['body'],'sign'=>$row['sign']];
    }
    $maps=array_column($chart['maps'],'signs','body');
    $lagna=array_column($maps['ascendant'],'sign','division')[1];
    return cms_core_api_call('block.astrology.ashtakavarga_raw',['positions'=>$positions,'asc_sign'=>$lagna],null,1);
}

function mod_astro_jyotish__sarva_extremes(array $worksheet): array {
    $points=array_combine($worksheet['signs'],$worksheet['sarva']);
    $high=max($points);$low=min($points);
    return ['highest_points'=>$high,'highest_signs'=>array_keys($points,$high,true),
        'lowest_points'=>$low,'lowest_signs'=>array_keys($points,$low,true)];
}

function mod_astro_jyotish__reading(array $figure): array {
    $chart=$figure['chart'];$bodies=array_column($chart['positions'],null,'body');
    $rows=array_column($figure['strength']['rows'],'sthana','body');
    $maximum=max(array_map('floatval',$rows));
    $leaders=array_keys(array_filter($rows,static fn(string $v):bool=>(float)$v===$maximum));
    return ['ruleset'=>'jyotish-natal-lagna-dasha-sthana-sarva/2','lagna_lord'=>$chart['asc_ruler'],
        'lagna_lord_house'=>$bodies[$chart['asc_ruler']]['house'],'moon_nakshatra'=>$chart['initial']['nakshatra'],
        'birth_period_ruler'=>$figure['vimshottari']['periods'][0]['ruler'],'sthana_leaders'=>$leaders,
        'sthana_virupas'=>$rows[$leaders[0]],'partial_strength'=>true,
        'sarva'=>mod_astro_jyotish__sarva_extremes(mod_astro_jyotish__ashtakavarga($chart))];
}

function mod_astro_jyotish__messages(array $reading,string $locale): array {
    return [
        ['role'=>'system','content'=>'Explain these traditional Jyotish birth indicators in the requested language. Connect the Lagna lord, Moon mansion and birth-period ruler. Compare only positional strength in virupas. Describe the highest and lowest raw Sarvashtakavarga point totals by zodiac sign, preserving all ties. These points are separate from virupas. Do not infer a complete Shadbala total, dates or personal outcomes. Return a JSON object with the string field "explanation".'],
        ['role'=>'user','content'=>json_encode(['language'=>$locale,'reading'=>$reading],JSON_THROW_ON_ERROR)]
    ];
}
