<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/sky-timeline.php';
require_once __DIR__.'/sky-terrain.php';
// Closed owner input adapter: explicit UTC, WGS84 ellipsoidal height,
// bounded sample grid and known physical bodies. No user-supplied source.
function cms_visualizer_sky_bodies(): array {
    return ['sun','moon','mercury','venus','mars','jupiter','saturn','uranus','neptune','pluto'];
}
function cms_visualizer_sky_utc(string $time): int {
    $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$time,new DateTimeZone('UTC'));
    if(!$date||$date->format('Y-m-d\TH:i')!==$time||(int)$date->format('Y')<1600||(int)$date->format('Y')>2400)
        throw new InvalidArgumentException('visualizer_sky_time');
    return $date->getTimestamp();
}
function cms_visualizer_sky_request(array $post): array {
    $time=$post['sky_start']??null;$hours=$post['sky_hours']??null;$minutes=$post['sky_minutes']??null;
    $bodies=$post['sky_bodies']??null;$mode=$post['sky_mode']??null;
    if(!is_string($time)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$/D',$time)||
        !in_array($hours,['2','6','12','24'],true)||!in_array($minutes,['10','15','30','60'],true)||
        !is_array($bodies)||!array_is_list($bodies)||!$bodies||count($bodies)>10||
        !in_array($mode,['topocentric-geometric','geocentric'],true))
        throw new InvalidArgumentException('visualizer_sky_request');
    $utc=cms_visualizer_sky_utc($time);
    $seen=[];
    foreach($bodies as $body) {
        if(!is_string($body)||!in_array($body,cms_visualizer_sky_bodies(),true)||isset($seen[$body]))
            throw new InvalidArgumentException('visualizer_sky_bodies');
        $seen[$body]=true;
    }
    $duration=(int)$hours*3600;$step=(int)$minutes*60;
    if(((int)ceil(($duration-1)/$step)+1)*count($bodies)>512)
        throw new InvalidArgumentException('visualizer_sky_sample_budget');
    $observer=[];
    foreach(['latitude'=>90,'longitude'=>180,'height_m'=>100000] as $key=>$bound) {
        $raw=$post['sky_'.$key]??null;
        if(!is_string($raw)||!preg_match('/^-?(?:0|[1-9][0-9]{0,5})(?:\.[0-9]{1,8})?$/D',$raw)||
            (float)$raw<($key==='height_m'?-10000:-$bound)||(float)$raw>$bound)
            throw new InvalidArgumentException('visualizer_sky_observer');
        $observer[$key]=cms_visualizer_number($raw,-$bound,$bound);
    }
    return ['start_utc'=>$utc,'end_utc'=>$utc+$duration,
        'step_seconds'=>$step,'bodies'=>$bodies,'mode'=>$mode,'observer'=>$observer];
}
function cms_visualizer_sky_owner_options(array $input,array $titles,array $bodyLabels): array {
    $colors=['#b7791f','#64748b','#64748b','#c24187','#b91c1c','#925b23','#6d28d9','#0891b2','#1d4ed8','#475569'];
    $palette=array_combine(cms_visualizer_sky_bodies(),$colors);$series=[];
    foreach($input['bodies'] as $body) {
        if(!isset($palette[$body],$bodyLabels[$body])) throw new InvalidArgumentException('visualizer_sky_body');
        $series[]=['id'=>$body,'label'=>$bodyLabels[$body],'color'=>$palette[$body]];
    }
    return ['options'=>['title'=>$titles['sky_title'],'description'=>$titles['description'],
        'size'=>400,'minimum_altitude_degrees'=>'-60','maximum_horizon_gap_degrees'=>'10',
        'cardinal_labels'=>$titles['cardinal_labels'],'series'=>$series],
        'labels'=>['altitude_title'=>$titles['altitude_title'],'elapsed_seconds'=>$titles['elapsed_seconds'],'description'=>$titles['description']]];
}
function cms_visualizer_sky_owner_model(array $input,array $titles,array $bodyLabels,
    ?CmsCoreApiContext $context=null,?array $profile=null): array {
    $presentation=cms_visualizer_sky_owner_options($input,$titles,$bodyLabels);
    $track=cms_core_api_call('block.astronomy.observer_track',$input,$context,1);
    return cms_visualizer_sky_timeline($track,$profile,$presentation['options'],$presentation['labels'],$context);
}
