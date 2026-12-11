<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__,2).'/system/core/api.php';

function mod_astro_natal__chart(array $input): array {
    $instant=cms_core_api_call('block.position.instant',$input,null,1);
    $sample=cms_core_api_call('block.astronomy.ephemeris_sample',[
        'utc'=>(new DateTimeImmutable($instant['utc']))->getTimestamp(),'latitude'=>$instant['latitude'],'longitude'=>$instant['longitude'],
        'ayanamsa'=>'none','houses'=>'placidus','nodes'=>'mean'
    ],null,1);
    $physical=['sun','moon','mercury','venus','mars','jupiter','saturn','uranus','neptune','pluto'];
    $all=array_column($sample['positions'],null,'body');$positions=[];
    foreach($physical as $id) {
        $p=$all[$id]??throw new UnexpectedValueException('Missing planet.');
        // Match the speed precision of a stored western natal chart.
        $positions[]=['body'=>$id,'longitude'=>$p['longitude'],'speed'=>number_format((float)$p['speed'],10,'.','')];
    }
    $figure=cms_core_api_call('block.astrology.western_figure',[
        'ascendant'=>$sample['ascendant'],'midheaven'=>$sample['midheaven'],'cusps'=>$sample['cusps'],'positions'=>$positions
    ],null,1);
    $chart=$figure['chart'];$positions=[];
    foreach($chart['positions'] as $p) $positions[]=array_intersect_key($p,array_flip(['body','longitude','speed']));
    $natal=cms_core_api_call('block.astrology.western_natal_indicators',[
        'ascendant'=>$chart['ascendant'],'midheaven'=>$chart['midheaven'],'positions'=>$positions
    ],null,1);
    return $figure+['natal'=>$natal,'utc'=>$instant['utc'],'provider'=>$sample['provider'],'version'=>$sample['version']];
}

function mod_astro_natal__house_groups(array $figure): array {
    $kinds=array_column($figure['frame']['houses'],'kind','house');
    $groups=['angular'=>[],'succedent'=>[],'cadent'=>[]];
    foreach($figure['chart']['positions'] as $point) {
        $groups[$kinds[$point['house']]][]=['body'=>$point['body'],'house'=>$point['house']];
    }
    return $groups;
}

function mod_astro_natal__reading(array $figure): array {
    $n=$figure['natal'];
    $elements=array_keys($n['elements'],max($n['elements']),true);
    $modalities=array_keys($n['modalities'],max($n['modalities']),true);
    $houses=mod_astro_natal__house_groups($figure);
    $counts=array_map('count',$houses);
    return ['ruleset'=>'western-natal-balance/2','house_types'=>array_keys($counts,max($counts),true),
        'house_counts'=>$counts,'house_members'=>$houses,'elements'=>$elements,'element_count'=>max($n['elements']),
        'modalities'=>$modalities,'modality_count'=>max($n['modalities']),'body_count'=>$n['body_count'],
        'patterns'=>array_map(static fn($p)=>array_intersect_key($p,array_flip(['id','bodies','focal','max_orb'])),$n['patterns'])];
}
function mod_astro_natal__messages(array $reading,string $locale): array {
    return [
        ['role'=>'system','content'=>'Explain these traditional western natal indicators in the requested language. Describe the symbolic element and modality balance, ties, the distribution among angular, succedent and cadent houses, and supplied aspect patterns. Refer only to the planets and house numbers present in the evidence. Avoid life predictions, health claims and invented details. Return one JSON object with the string field "explanation".'],
        ['role'=>'user','content'=>json_encode(['language'=>$locale,'reading'=>$reading],JSON_THROW_ON_ERROR)]
    ];
}
