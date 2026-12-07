<?php
// SPDX-License-Identifier: MIT
// Ordered sampled directions, not an orbit interpolation or a visibility
// certificate. Share the prepared observer, ephemeris and UTC grid.
function cms_astronomy_observer_track_epochs(array $in): array {
    $start=$in['start_utc'];$end=$in['end_utc'];$step=$in['step_seconds'];
    cms_astronomy_state_window_bounds($start,$end,$step);
    cms_astronomy_targets($in['bodies']);
    $count=(int)ceil(($end-$start-1)/$step)+1;
    if($end-$start>7*86400||$count*count($in['bodies'])>512)
        throw new CmsAstronomyInput('observer_track_budget');
    return cms_astronomy_coarse_epochs($start,$end,$step);
}
function cms_astronomy_observer_track(array $in): array {
    $times=cms_astronomy_observer_track_epochs($in);
    $prepared=cms_astronomy_observer_request($in);
    $provider=new CmsAstronomyCandidate();$tracks=[];
    foreach($in['bodies'] as $id) $tracks[$id]=['id'=>$id,'samples'=>[]];
    foreach($times as $utc) {
        $r=cms_astronomy_observer_sample($provider,$in+['utc'=>$utc],$prepared);
        foreach($r['local']['directions'] as $row) {
            $id=$row['id'];unset($row['id']);
            $tracks[$id]['samples'][]=['utc'=>$utc]+$row;
        }
    }
    return ['engine'=>$provider->angularIdentity(),'algorithm'=>'sampled-observer-enu-track-v1',
        'coverage'=>'sampled-directions-only','coordinate_frame'=>'WGS84-geodetic-ENU',
        'mode'=>$in['mode'],'observer'=>$in['observer'],'start_utc'=>$in['start_utc'],
        'end_utc_exclusive'=>$in['end_utc'],'step_seconds'=>$in['step_seconds'],
        'epochs'=>count($times),'tracks'=>array_values($tracks)];
}
