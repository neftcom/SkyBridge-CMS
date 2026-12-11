<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__,2).'/system/core/api.php';
require_once dirname(__DIR__,2).'/system/core/visualizer/astrology-divisions.php';

function mod_astro_prashna__chart(array $input): array {
    $instant=cms_core_api_call('block.position.instant',$input,null,1);
    if(abs((float)$instant['latitude'])===90.0) throw new InvalidArgumentException('Undefined ascendant at pole.');
    $epoch=(new DateTimeImmutable($instant['utc']))->getTimestamp();
    // Equal-house calculation supplies the astronomical ascendant. The D1
    // houses of the reading are whole signs counted from that ascendant.
    $sample=cms_core_api_call('block.astronomy.ephemeris_sample',['utc'=>$epoch,'latitude'=>$instant['latitude'],
        'longitude'=>$instant['longitude'],'ayanamsa'=>'lahiri','houses'=>'equal','nodes'=>'mean'],null,1);
    return mod_astro_prashna__figure($sample)+['utc'=>$instant['utc'],'epoch'=>$epoch,'provider'=>$sample['provider'],'version'=>$sample['version']];
}

function mod_astro_prashna__figure(array $sample): array {
    cms_core_service_block_load('geometry');
    $bodies=array_column($sample['positions'],null,'body');
    $sidereal=static fn($longitude):float=>cms_geometry_angle((float)$longitude-(float)$sample['ayanamsa']);
    $angles=['asc'=>$sidereal($sample['ascendant'])];
    foreach(['sun','moon','mercury','venus','mars','jupiter','saturn','north-node'] as $body)
        $angles[$body]=$sidereal($bodies[$body]['longitude']);
    $angles['south-node']=cms_geometry_angle($angles['north-node']+180.0);
    $canonical=static fn(float $v):string=>number_format(cms_geometry_angle(round($v,10)),10,'.','');
    $table=cms_core_api_call('block.astrology.varga_table',['longitudes'=>array_values(array_map($canonical,$angles))],null,1);
    $rows=array_combine(array_keys($angles),$table['rows']);
    $signs=static fn(array $row):array=>array_column($row['signs'],'sign','division');
    $asc=$signs($rows['asc']);unset($rows['asc']);
    $positions=[];
    foreach($rows as $body=>$row) {
        $map=$signs($row);
        $positions[]=['body'=>$body,'sign'=>$map[1],'navamsa'=>$map[9],
            'house'=>1+(($map[1]-$asc[1]+12)%12),'longitude'=>$row['longitude']];
    }
    $initial=cms_core_api_call('block.astrology.panchang_indices',array_map(static fn($v)=>sprintf('%.17H',$v),[
        'elongation'=>cms_geometry_angle($angles['moon']-$angles['sun']),'nakshatra'=>$angles['moon'],
        'yoga'=>cms_geometry_angle($angles['sun']+$angles['moon'])]),null,1);
    $ruler=cms_core_api_call('block.astrology.domicile_positions',['longitudes'=>[$canonical($angles['asc'])]],null,1)['rows'][0]['ruler'];
    return ['divisions'=>['D1'=>cms_visualizer_astro_sign_groups($asc[1],$positions,'sign'),
        'D9'=>cms_visualizer_astro_sign_groups($asc[9],$positions,'navamsa')],
        'positions'=>$positions,'asc_ruler'=>$ruler,'initial'=>$initial];
}

function mod_astro_prashna__timeline(int $start): array {
    cms_core_service_block_load('astrology');
    $end=$start+86400;
    $events=cms_astrology_panchang_boundaries(static function(string $kind,array $targets)use($start,$end):array {
        [$phase,$bodies]=match($kind) {
            'elongation'=>['difference',['moon','sun']],'nakshatra'=>['longitude',['moon']],'yoga'=>['sum',['sun','moon']]
        };
        $points=[];
        foreach($targets as $id=>$degrees) $points[]=['id'=>$id,'degrees'=>sprintf('%.17F',$degrees)];
        return cms_core_api_call('block.astronomy.angular_window',['start_utc'=>$start,'end_utc'=>$end,'step_seconds'=>10800,
            'ayanamsa'=>'lahiri','phase'=>$phase,'bodies'=>$bodies,'reference_degrees'=>'','targets'=>$points],null,1)['scan'];
    });
    return ['events'=>$events,'end'=>gmdate('Y-m-d\TH:i:s\Z',$end)];
}

function mod_astro_prashna__reading(array $figure): array {
    $positions=array_column($figure['positions'],null,'body');
    $ruler=$positions[$figure['asc_ruler']];$moon=$positions['moon'];
    return ['ruleset'=>'prashna-lagna-moon/1','ruler'=>$ruler['body'],'ruler_house'=>$ruler['house'],
        'moon_house'=>$moon['house'],'moon_sign'=>$moon['sign'],'moon_navamsa'=>$moon['navamsa'],
        'moon_vargottama'=>$moon['sign']===$moon['navamsa']];
}
