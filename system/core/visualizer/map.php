<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/scene.php';

// Position/Geometry or a trusted source provides already projected,
// seam-split paths. No geographic projection or DEM interpolation here.
function cms_visualizer_map_scene(array $in): array {
    cms_visualizer_keys($in,['title','description','width','height','projection','layers']);
    $projection=$in['projection'];
    if(!is_string($projection)||!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:-]{0,95}$/D',$projection))
        throw new InvalidArgumentException('visualizer_map_projection');
    $layers=[];$roles=[];$count=0;
    foreach(cms_visualizer_list($in['layers'],64) as $layer) {
        if(!is_array($layer)) throw new InvalidArgumentException('visualizer_map_layer');
        cms_visualizer_keys($layer,['id','role','visible','features']);
        if(!in_array($layer['role'],['base','relief','overlay','markers'],true))
            throw new InvalidArgumentException('visualizer_map_role');
        $objects=[];
        foreach(cms_visualizer_list($layer['features'],1024) as $feature) {
            if(!is_array($feature)||++$count>1024) throw new InvalidArgumentException('visualizer_map_feature');
            $kind=$feature['kind']??null;
            $o=['id'=>$feature['id']??null,'style'=>$feature['style']??null];
            if($kind==='point') {
                cms_visualizer_keys($feature,['id','kind','style','point','radius']);
                if(!is_array($feature['point'])) throw new InvalidArgumentException('visualizer_map_point');
                $p=cms_visualizer_point($feature['point']);
                $o+=['type'=>'circle','cx'=>$p['x'],'cy'=>$p['y'],'r'=>$feature['radius']];
            } elseif($kind==='raster') {
                cms_visualizer_keys($feature,['id','kind','style','x','y','width','height','image']);
                $o+=['type'=>'raster','x'=>$feature['x'],'y'=>$feature['y'],
                    'width'=>$feature['width'],'height'=>$feature['height'],'image'=>$feature['image']];
            } elseif(in_array($kind,['path','area'],true)) {
                cms_visualizer_keys($feature,['id','kind','style','points']);
                $o+=['type'=>$kind==='path'?'polyline':'polygon','points'=>$feature['points']];
            } elseif($kind==='label') {
                cms_visualizer_keys($feature,['id','kind','style','point','text','font_size','anchor']);
                if(!is_array($feature['point'])) throw new InvalidArgumentException('visualizer_map_point');
                $p=cms_visualizer_point($feature['point']);
                $o+=['type'=>'text','x'=>$p['x'],'y'=>$p['y'],'text'=>$feature['text'],
                    'font_size'=>$feature['font_size'],'anchor'=>$feature['anchor']];
            } else throw new InvalidArgumentException('visualizer_map_feature');
            $objects[]=$o;
        }
        $layers[]=['id'=>$layer['id'],'visible'=>$layer['visible'],'objects'=>$objects];
        $roles[]=['id'=>$layer['id'],'role'=>$layer['role']];
    }
    $scene=cms_visualizer_scene(['format'=>1,'title'=>$in['title'],'description'=>$in['description'],
        'width'=>$in['width'],'height'=>$in['height'],'layers'=>$layers]);
    return ['scene'=>$scene,'projection'=>$projection,'layer_roles'=>$roles,
        'map_sha256'=>hash('sha256',cms_visualizer_scene_bytes([
            'projection'=>$projection,'layer_roles'=>$roles,'scene'=>$scene]))];
}
