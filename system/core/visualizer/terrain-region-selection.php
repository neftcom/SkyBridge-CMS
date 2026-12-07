<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/browser-selection.php';

// Retain only known samples; Position supplies their exact ENU positions.
// The camera renderer may omit projected markers outside its display.
function cms_visualizer_region_camera_points(array $samples,array $origin,CmsCoreApiContext $context): array {
    $points=[];$ids=[];
    foreach($samples as $i=>$s) if($s['state']==='ok') {
        $points[]=array_intersect_key($s,array_fill_keys(['latitude','longitude','height_m'],true));$ids[]=$i;
    }
    if(!$points) return [];
    $r=cms_core_api_call('block.position.terrain_local_points',['points'=>$points,'origin'=>$origin],$context,1);
    $markers=[];
    foreach($r['points'] as $i=>$p) if($p['state']==='ok')
        $markers['station-'.$ids[$i]]=['vector_m'=>$p['vector_m'],'height_m'=>$points[$i]['height_m']];
    return $markers;
}

// One group per source face or sample. Partial membership is intentional:
// no chart or camera marker is invented for unavailable terrain.
function cms_visualizer_region_selection(array $surface,?array $map,array $profile): array {
    $panels=[$map===null?cms_visualizer_browser_model($surface['scene'],array_column($surface['scene']['layers'],'id')):
        $map['pair']['source']];
    $candidates=[];$mapIndex=null;$chartIndex=null;
    if($map!==null) {
        $mapIndex=count($panels);$panels[]=$map['pair']['target'];
        foreach($map['pair']['binding']['links'] as $link)
            $candidates[$link['key']]=[0=>$link['source_id'],$mapIndex=>$link['target_id']];
    }
    $chart=$profile['profile']['chart'];
    if($chart!==null) {
        $chartIndex=count($panels);$panels[]=cms_visualizer_browser_model($chart['scene'],array_column($chart['scene']['layers'],'id'));
    }
    $chartIds=[];
    foreach($chart['links']??[] as $l) $chartIds[$l['row']]=$l['object_id'];
    foreach($profile['samples'] as $i=>$sample) {
        $key='station-'.$i;$members=[0=>$key];
        if($mapIndex!==null) $members[$mapIndex]=$key;
        if($chartIndex!==null&&isset($chartIds[$i])) $members[$chartIndex]=$chartIds[$i];
        $candidates[$key]=$members;
    }
    $objects=array_map(static fn($p)=>array_fill_keys(array_column($p['objects'],'id'),true),$panels);
    $groups=[];
    foreach($candidates as $key=>$candidate) {
        $members=[];
        foreach($candidate as $i=>$id) if(isset($objects[$i][$id]))
            $members[]=['panel'=>$i,'scene_sha256'=>$panels[$i]['scene_sha256'],'object_id'=>$id];
        if(count($members)>=2) $groups[]=['key'=>$key,'members'=>$members];
    }
    return cms_visualizer_browser_selection_group($panels,$groups);
}
