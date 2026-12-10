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

// Presentation-only labels supplied by a trusted scene consumer. Bind to the
// authorized browser subset; reject labels for omitted layers instead of
// serializing any unauthorized metadata. Scene identity is unchanged.
function cms_visualizer_browser_labels(array $model,array $labels): array {
    $allowed=array_fill_keys(array_column($model['layers'],'id'),true);
    if(array_diff_key($labels,$allowed))throw new InvalidArgumentException('visualizer_browser_layer_label');
    foreach($model['layers'] as &$layer)if(array_key_exists($layer['id'],$labels))
        $layer['label']=cms_plain_text($labels[$layer['id']],512);
    unset($layer);
    return $model;
}
