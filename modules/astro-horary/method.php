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
    return mod_astro_horary__figure($sample)+['instant'=>$instant,'provider'=>$sample['provider'],'version'=>$sample['version']];
}

function mod_astro_horary__figure(array $sample): array {
    // Match the ten-decimal snapshot convention used by the legacy private archive.
    $longitude=static function(string $value): string {
        $rounded=round((float)$value,10);
        return number_format($rounded>=360.0?0.0:$rounded,10,'.','');
    };
    $chart=['ascendant'=>$longitude($sample['ascendant']),'midheaven'=>$longitude($sample['midheaven']),'cusps'=>[]];
    foreach($sample['cusps'] as $cusp) {
        $chart['cusps'][]=['house'=>$cusp['house'],'longitude'=>$longitude($cusp['longitude'])];
    }
    $frame=cms_core_api_call('block.astrology.house_frame',$chart,null,1);
    $ordered=['sun','moon','mercury','venus','mars','jupiter','saturn'];
    $all=array_column($sample['positions'],null,'body');
    $bodies=[];
    foreach($ordered as $id) {
        $row=$all[$id]??throw new UnexpectedValueException('Missing classical planet.');
        $bodies[]=['body'=>$id,'longitude'=>$longitude($row['longitude']),'speed'=>$row['speed']];
    }
    $starts=array_column($chart['cusps'],'longitude');
    $angles=array_column($bodies,'longitude');
    $sectors=cms_core_api_call('block.geometry.circular_partition',[
        'starts'=>$starts,'angles'=>$angles,'minimum_width'=>'0.00000001'
    ],null,1)['sectors'];
    $signInputs=array_map(static fn(string $lon): array=>['longitude'=>$lon,'division'=>1],[...$starts,...$angles]);
    $signs=array_column(cms_core_api_read_many('block.astrology.varga_sign',$signInputs),'sign');
    $rulers=array_column(cms_core_api_call('block.astrology.classical_rules',[],null,1)['signs'],'ruler','sign');
    $houseRulers=[];
    foreach($frame['houses'] as $i=>$house) $houseRulers[$house['house']]=$rulers[$signs[$i]];
    $members=$pairs=$names=[];
    foreach($bodies as $i=>&$body) {
        $body['house']=$sectors[$i];
        $body['sign']=$signs[12+$i];
        $members[]=['body'=>$body['body'],'sign'=>$body['sign']];
    }
    unset($body);
    foreach($bodies as $i=>$left) {
        foreach(array_slice($bodies,$i+1) as $right) {
            $pairs[]=['left'=>$left['longitude'],'right'=>$right['longitude'],
                'relative_speed'=>sprintf('%.17H',(float)$right['speed']-(float)$left['speed'])];
            $names[]=['a'=>$left['body'],'b'=>$right['body']];
        }
    }
    $aspects=[];
    foreach(cms_core_api_call('block.astrology.longitude_aspect_pairs',['profile'=>'major','pairs'=>$pairs],null,1)['rows'] as $row) {
        $aspects[]=$names[$row['index']]+$row;
    }
    $receptions=cms_core_api_call('block.astrology.mutual_domicile',['positions'=>$members],null,1)['pairs'];
    return ['chart'=>$chart+['positions'=>$bodies],'frame'=>$frame,'rulers'=>$houseRulers,
        'aspects'=>$aspects,'receptions'=>$receptions];
}

function mod_astro_horary__judgment(array $figure,string $topic): array {
    $house=mod_astro_horary__topics()[$topic]??throw new InvalidArgumentException('Unknown horary topic.');
    $querent=$figure['rulers'][1];
    $subject=$figure['rulers'][$house];
    $pair=static fn(array $p): bool=>($p['a']===$querent&&$p['b']===$subject)||($p['a']===$subject&&$p['b']===$querent);
    $aspect=current(array_filter($figure['aspects'],$pair))?:null;
    $reception=(bool)array_filter($figure['receptions'],$pair);
    $phase=$querent===$subject?'shared':($aspect['phase']??'none');
    return ['ruleset'=>'western-horary-significators/1','topic'=>$topic,'house'=>$house,
        'querent'=>$querent,'subject'=>$subject,'phase'=>$phase,'aspect'=>$aspect['aspect']??null,
        'orb'=>$aspect['orb']??null,'mutual_domicile'=>$reception];
}
