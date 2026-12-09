<?php
// SPDX-License-Identifier: MIT
// Display-only viewport on the currently authorized native lattice.
// A stale browser viewport cannot select a source or change the full
// physical region used by the horizon, daylight and section calculations.
require_once __DIR__.'/terrain-region-navigation.php';
function cms_visualizer_sky_region_navigation(array $spec,string $plan,array $post): array {
    $request=$post['sky_region_plan']??'';$view=$post['region_viewport']??'';$action=$post['region_navigation']??'';
    if(!is_string($request)||strlen($request)>64||!is_string($view)||strlen($view)>256||!is_string($action)||
        !in_array($action,['','zoom-in','zoom-out','left','right','up','down','reset'],true))
        throw new InvalidArgumentException('visualizer_region_viewport');
    $full=['column_start'=>0,'column_end'=>$spec['region']['columns']-1,
        'row_start'=>0,'row_end'=>$spec['region']['rows']-1];
    // A changed observer, catalogue, radius or source invalidates the
    // old viewport; use the full new lattice, not arbitrary stale indices.
    $viewport=hash_equals($plan,$request)?cms_visualizer_region_viewport_request($post,$spec):null;
    return ['plan_sha256'=>$plan,'spec'=>array_intersect_key($spec,
        array_fill_keys(['region','anchor_longitude','window_rows','window_columns'],true)),
        'viewport'=>$viewport??$full];
}
function cms_visualizer_sky_region_surface(PDO $db,array $observer,array $spec,string $digest,array $navigation): array {
    $mesh=cms_core_api_call('block.position.terrain_region_view_mesh',$spec+[
        'origin'=>$observer,'stride'=>0,'face_limit'=>1000,'viewport'=>$navigation['viewport']],
        CmsCoreApiContext::session($db),1);
    return ['dataset_sha256'=>$digest,'mesh'=>$mesh];
}
