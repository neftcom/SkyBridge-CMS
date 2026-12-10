<?php
// SPDX-License-Identifier: MIT
// True-of-date reference circles, frozen at the first observation epoch.
// All physical axis rotations are owned by Astronomy and Position, not by
// the browser. Longitude ticks are physical angular reference markers.
function cms_visualizer_sky_reference_rings(array $observer,int $utc,string $radius,?CmsCoreApiContext $context=null): array {
    $directions=[];
    foreach(range(0,350,10) as $i=>$angle)$directions[]=['id'=>'ring-'.$i,
        'longitude_degrees'=>(string)$angle,'latitude_degrees'=>'0'];
    $rings=[];$receipts=[];
    foreach(['equator'=>['true-equatorial-of-date','#77c1ec'],'ecliptic'=>['true-ecliptic-of-date','#edb24d']] as $name=>[$frame,$color]) {
        $result=cms_core_api_call('block.astronomy.celestial_observer_vectors',[
            'source_frame'=>$frame,'utc'=>$utc,'latitude'=>$observer['latitude'],
            'longitude'=>$observer['longitude'],'directions'=>$directions],$context,1);
        $local=array_column($result['directions'],'local');
        $rings[$name]=['color'=>$color,'vectors'=>array_map(static fn($v)=>array_map(
            static fn($x)=>sprintf('%.17H',(float)$x*(float)$radius),$v),$local)];
        $receipts[$name]=$result['transform_sha256'];
    }
    return ['rings'=>$rings,'receipt'=>['utc'=>$utc,'longitude_grid_degrees'=>30,
        'equator_sha256'=>$receipts['equator'],'ecliptic_sha256'=>$receipts['ecliptic']]];
}
