<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__,2).'/system/core/api.php';

function mod_astro_horary__topics(): array {
    return ['partnership'=>7, 'career'=>10, 'journey'=>9, 'home'=>4];
}

function mod_astro_horary__chart(array $input): array {
    $instant=cms_core_api_call('block.position.instant',$input,null,1);
    $sample=cms_core_api_call('block.astronomy.ephemeris_sample',[
        'utc'=>(new DateTimeImmutable($instant['utc']))->getTimestamp(),
        'latitude'=>$instant['latitude'], 'longitude'=>$instant['longitude'],
        'ayanamsa'=>'none', 'houses'=>'regiomontanus', 'nodes'=>'mean'
    ],null,1);
    $engine=array_intersect_key($sample,array_flip(['provider','version','commit','data_sha256','frame']));
    return mod_astro_horary__figure($sample)+['instant'=>$instant,'engine'=>$engine,'provider'=>$sample['provider'],'version'=>$sample['version']];
}

function mod_astro_horary__figure(array $sample): array {
    $all=array_column($sample['positions'],null,'body');
    $positions=[];
    foreach(['sun','moon','mercury','venus','mars','jupiter','saturn'] as $id) {
        $row=$all[$id]??throw new UnexpectedValueException('Missing classical planet.');
        $positions[]=['body'=>$id,'longitude'=>$row['longitude'],'speed'=>$row['speed']];
    }
    $figure=cms_core_api_call('block.astrology.western_figure',[
        'ascendant'=>$sample['ascendant'],'midheaven'=>$sample['midheaven'],'cusps'=>$sample['cusps'],'positions'=>$positions
    ],null,1);
    $cusps=$figure['chart']['cusps'];
    $positions=$figure['chart']['positions'];
    $longitudes=array_merge(array_column($cusps,'longitude'),array_column($positions,'longitude'));
    $domiciles=cms_core_api_call('block.astrology.domicile_positions',['longitudes'=>$longitudes],null,1)['rows'];
    $cuspRows=array_slice($domiciles,0,count($cusps));
    $planetRows=array_slice($domiciles,count($cusps));
    $members=[];
    foreach($positions as $body) $members[]=['body'=>$body['body'],'sign'=>$body['sign']];
    $receptions=cms_core_api_call('block.astrology.mutual_domicile',['positions'=>$members],null,1)['pairs'];
    $houses=array_column($cusps,'house');
    return $figure+['rulers'=>array_combine($houses,array_column($cuspRows,'ruler')),
        'cusp_signs'=>array_combine($houses,array_column($cuspRows,'sign')),
        'sign_rulers'=>array_combine(array_column($positions,'body'),array_column($planetRows,'ruler')),
        'receptions'=>$receptions];
}

function mod_astro_horary__judgment(array $figure,string $topic): array {
    $house=mod_astro_horary__topics()[$topic]??throw new InvalidArgumentException('Unknown horary topic.');
    $querent=$figure['rulers'][1];
    $subject=$figure['rulers'][$house];
    $pair=static fn(array $p): bool=>($p['a']===$querent&&$p['b']===$subject)||($p['a']===$subject&&$p['b']===$querent);
    $aspect=current(array_filter($figure['aspects'],$pair))?:null;
    $reception=(bool)array_filter($figure['receptions'],$pair);
    $phase=$querent===$subject?'shared':($aspect['phase']??'none');
    $positions=array_column($figure['chart']['positions'],null,'body');
    $roles=[];
    foreach(['querent'=>1,'subject'=>$house] as $role=>$ruledHouse) {
        $body=$figure['rulers'][$ruledHouse];
        $point=$positions[$body];
        $roles[$role]=['body'=>$body,'ruled_house'=>$ruledHouse,'cusp_sign'=>$figure['cusp_signs'][$ruledHouse],
            'occupied_house'=>$point['house'],'sign'=>$point['sign'],'sign_ruler'=>$figure['sign_rulers'][$body]];
    }
    return ['ruleset'=>'western-horary-significators/2','roles'=>$roles,'topic'=>$topic,'house'=>$house,
        'querent'=>$querent,'subject'=>$subject,'phase'=>$phase,'aspect'=>$aspect['aspect']??null,
        'orb'=>$aspect['orb']??null,'mutual_domicile'=>$reception];
}
