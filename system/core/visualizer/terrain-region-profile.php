<?php
// SPDX-License-Identifier: MIT
// Installed regional windows only; no additional data source or sampler.
require_once __DIR__.'/terrain-preview.php';

function cms_visualizer_region_profile_request(array $post): ?array {
    $mode=$post['region_profile_mode']??'';
    if(!is_string($mode)||!in_array($mode,['','route','cross'],true))
        throw new InvalidArgumentException('visualizer_region_profile');
    if($mode==='') return null;
    [$input,$display]=cms_visualizer_terrain_profile_request($post,$mode);
    return ['mode'=>$mode,'input'=>$input,'display'=>$display];
}
function cms_visualizer_region_profile(PDO $db,array $shared,array $request,array $labels): array {
    $mode=$request['mode'];$cross=$mode==='cross';
    $operation=$cross?'block.position.terrain_region_cross_sections':'block.position.terrain_region_route_section';
    $result=cms_core_api_call($operation,$shared+$request['input'],CmsCoreApiContext::session($db),1);
    $selected=$result;$station=null;$count=null;$index=null;
    if($cross) {
        $index=$request['display']['section_index'];$count=count($result['sections']);
        $selected=$result['sections'][$index]??throw new InvalidArgumentException('visualizer_terrain_section');
        $station=$selected['station_m'];
    }
    $profile=cms_visualizer_terrain_profile($selected['samples'],array_replace($labels,['title'=>$labels['profile_title']??$labels['title']]));
    return ['operation'=>$operation,'result_sha256'=>cms_calculation_digest($result),
        'references'=>$result['references'],'state'=>$selected['state'],'station_m'=>$station,
        'section_count'=>$count,'section_index'=>$index,'samples'=>$selected['samples'],
        'metrics'=>$selected['metrics'],'profile'=>$profile];
}
