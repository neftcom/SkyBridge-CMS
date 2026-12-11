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
    $end=$start+86400;
    $scans=[];
    $phases=cms_core_api_call('block.astrology.panchang_targets',[],null,1)['phases'];
    foreach ($phases as $phase) {
        $scan=cms_core_api_call('block.astronomy.angular_window',['start_utc'=>$start,'end_utc'=>$end,'step_seconds'=>10800,
            'ayanamsa'=>'lahiri','phase'=>$phase['phase'],'bodies'=>$phase['bodies'],'reference_degrees'=>'',
            'targets'=>$phase['targets']],null,1);
        $scans[$phase['kind']]=$scan['scan']['events'];
    }
    $events=cms_core_api_call('block.astrology.panchang_boundaries',$scans,null,1)['events'];
    return ['events'=>$events,'end'=>gmdate('Y-m-d\TH:i:s\Z',$end)];
}

function mod_astro_prashna__reading(array $figure): array {
    $positions=array_column($figure['positions'],null,'body');
    $ruler=$positions[$figure['asc_ruler']];$moon=$positions['moon'];
    return ['ruleset'=>'prashna-lagna-moon/1','ruler'=>$ruler['body'],'ruler_house'=>$ruler['house'],
        'moon_house'=>$moon['house'],'moon_sign'=>$moon['sign'],'moon_navamsa'=>$moon['navamsa'],
        'moon_vargottama'=>$moon['sign']===$moon['navamsa']];
}
