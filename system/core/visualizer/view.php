<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/scene.php';
// A view is presentation state over an authorized scene, never an ACL.
function cms_visualizer_view(array $scene,array $view): array {
    $s=cms_visualizer_scene($scene);
    cms_visualizer_keys($view,['x','y','width','height','visible_layers','selected','selection_scene_sha256']);
    $out=[];
    foreach(['x','y','width','height'] as $k)
        $out[$k]=cms_visualizer_number($view[$k],in_array($k,['width','height'],true)?1:0,8192);
    if((float)$out['x']+(float)$out['width']>$s['width']||
        (float)$out['y']+(float)$out['height']>$s['height'])
        throw new InvalidArgumentException('visualizer_view_bounds');
    $layers=cms_visualizer_list($view['visible_layers'],64);$seen=[];
    foreach($layers as $id) cms_visualizer_id($id,$seen);
    $known=array_column($s['layers'],'id');
    if(array_diff($layers,$known)) throw new InvalidArgumentException('visualizer_view_layer');
    $out['visible_layers']=array_values(array_intersect($known,$layers));
    $selected=$view['selected'];$digest=$view['selection_scene_sha256'];
    if($selected!==null) {
        // Object IDs may change meaning after a dynamic refresh; a stale
        // selection is refused instead of being applied to the new data.
        if(!is_string($selected)||!is_string($digest)||!hash_equals(
            hash('sha256',cms_visualizer_scene_bytes($s)),$digest))
            throw new InvalidArgumentException('visualizer_view_selection_revision');
        $found=false;
        foreach($s['layers'] as $layer) if(isset($seen[$layer['id']]))
            foreach($layer['objects'] as $o) if($o['id']===$selected) $found=true;
        if(!$found) throw new InvalidArgumentException('visualizer_view_selection');
    } elseif($digest!==null) throw new InvalidArgumentException('visualizer_view_selection_revision');
    $out['selected']=$selected;$out['selection_scene_sha256']=$digest;
    return $out;
}
function cms_visualizer_default_view(array $source): array {
    $s=cms_visualizer_scene($source);
    return ['x'=>'0','y'=>'0','width'=>(string)$s['width'],'height'=>(string)$s['height'],
        'visible_layers'=>array_values(array_column(array_filter($s['layers'],
            static fn(array $layer):bool=>$layer['visible']),'id')),
        'selected'=>null,'selection_scene_sha256'=>null];
}
function cms_visualizer_view_svg(array $source,array $view): array {
    require_once __DIR__.'/svg.php';
    return cms_visualizer_svg_render($source,$view);
}
