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
        $result=cms_core_api_call('block.astronomy.celestial_transform',[
            'source_frame'=>$frame,'target_frame'=>'earth-rotating-equatorial','utc'=>$utc,
            'directions'=>$directions],$context,1);
        $vectors=array_column($result['directions'],'vector');
        if(count($vectors)!==count($directions))throw new LogicException('visualizer_sky_reference_count');
        $local=cms_core_api_call('block.position.local_vectors',['latitude_origin'=>$observer['latitude'],
            'longitude_origin'=>$observer['longitude'],'direction'=>'ecef_to_enu','vectors'=>$vectors],$context,1)['vectors'];
        $rings[$name]=['color'=>$color,'vectors'=>array_map(static fn($v)=>array_map(
            static fn($x)=>sprintf('%.17H',(float)$x*(float)$radius),$v),$local)];
        $receipts[$name]=hash('sha256',cms_visualizer_dataset_bytes($result));
    }
    return ['rings'=>$rings,'receipt'=>['utc'=>$utc,'longitude_grid_degrees'=>30,
        'equator_sha256'=>$receipts['equator'],'ecliptic_sha256'=>$receipts['ecliptic']]];
}
