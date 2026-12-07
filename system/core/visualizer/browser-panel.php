<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/svg.php';
require_once __DIR__.'/view.php';

// Trusted caller must authorize every explicitly supplied layer, including
// initially hidden ones. Omitted layers are removed BEFORE serialization;
// neither JavaScript nor hidden markup can recover them. Visibility is not ACL.
function cms_visualizer_browser_scene(array $source,array $allowedLayers): array {
    $s=cms_visualizer_scene($source);$ids=[];
    foreach(cms_visualizer_list($allowedLayers,64) as $id) cms_visualizer_id($id,$ids);
    if(array_diff($allowedLayers,array_column($s['layers'],'id')))
        throw new InvalidArgumentException('visualizer_browser_layer');
    $s['layers']=array_values(array_filter($s['layers'],static fn($l)=>isset($ids[$l['id']])));
    return $s;
}
function cms_visualizer_browser_model(array $source,array $allowedLayers,?array $view=null): array {
    $s=cms_visualizer_browser_scene($source,$allowedLayers);
    $view=$view===null?cms_visualizer_default_view($s):cms_visualizer_view($s,$view);
    $svg=cms_visualizer_svg_render($s,$view,true);
    $layers=[];$objects=[];
    foreach($s['layers'] as $layer) {
        $layers[]=['id'=>$layer['id'],'visible'=>in_array($layer['id'],$view['visible_layers'],true)];
        foreach($layer['objects'] as $o) $objects[]=['id'=>$o['id'],'layer'=>$layer['id']];
    }
    return ['scene_sha256'=>$svg['scene_sha256'],'width'=>$s['width'],'height'=>$s['height'],
        'title'=>$s['title'],'view'=>$view,'default_view'=>cms_visualizer_default_view($s),'layers'=>$layers,'objects'=>$objects,'svg'=>$svg['svg']];
}
