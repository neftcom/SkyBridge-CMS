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
    $positions=[];
    foreach($sample['positions'] as $p) {
        if(!in_array($p['body'],['uranus','neptune','pluto'],true))
            $positions[]=['body'=>$p['body'],'longitude'=>$p['longitude']];
    }
    $frame=cms_core_api_call('block.astrology.sidereal_figure',[
        'ascendant'=>$sample['ascendant'],'midheaven'=>$sample['midheaven'],'ayanamsa'=>$sample['ayanamsa'],'positions'=>$positions],null,1);
    return ['divisions'=>['D1'=>cms_visualizer_astro_varga($frame,1),'D9'=>cms_visualizer_astro_varga($frame,9)],
        'positions'=>$frame['positions'],'asc_ruler'=>$frame['asc_ruler'],'initial'=>$frame['initial']];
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
