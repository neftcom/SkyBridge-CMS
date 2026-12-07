<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/view.php';
// Links are inert presentation metadata, not record IDs or access grants.
// The caller supplies two already authorized scenes and exact scene digests.
function cms_visualizer_link_object_layers(array $scene): array {
    $out=[];
    foreach($scene['layers'] as $layer)
        foreach($layer['objects'] as $o) $out[$o['id']]=$layer['id'];
    return $out;
}
function cms_visualizer_link_views(array $in): array {
    cms_visualizer_keys($in,['source_scene','target_scene','source_view','target_view','binding']);
    $a=cms_visualizer_scene($in['source_scene']);$b=cms_visualizer_scene($in['target_scene']);
    $av=cms_visualizer_view($a,$in['source_view']);$bv=cms_visualizer_view($b,$in['target_view']);
    $binding=$in['binding'];cms_visualizer_keys($binding,['source_sha256','target_sha256','links']);
    $ah=hash('sha256',cms_visualizer_scene_bytes($a));$bh=hash('sha256',cms_visualizer_scene_bytes($b));
    if(!is_string($binding['source_sha256'])||!is_string($binding['target_sha256'])||
        !hash_equals($ah,$binding['source_sha256'])||!hash_equals($bh,$binding['target_sha256']))
        throw new InvalidArgumentException('visualizer_link_revision');
    $ai=cms_visualizer_link_object_layers($a);$bi=cms_visualizer_link_object_layers($b);
    $keys=[];$as=[];$bs=[];$selected=null;
    foreach(cms_visualizer_list($binding['links'],1024) as $link) {
        if(!is_array($link)) throw new InvalidArgumentException('visualizer_link');
        cms_visualizer_keys($link,['key','source_id','target_id']);
        cms_visualizer_id($link['key'],$keys);$id=cms_visualizer_id($link['source_id'],$as);
        $target=cms_visualizer_id($link['target_id'],$bs);
        if(!isset($ai[$id],$bi[$target])) throw new InvalidArgumentException('visualizer_link_object');
        if($id===$av['selected']) $selected=$link;
    }
    $bv['selected']=null;$bv['selection_scene_sha256']=null;
    $state=$av['selected']===null?'cleared':'unbound';
    if($selected!==null) {
        $state='hidden';
        if(in_array($bi[$selected['target_id']],$bv['visible_layers'],true)) {
            $bv['selected']=$selected['target_id'];$bv['selection_scene_sha256']=$bh;$state='linked';
        }
    }
    return ['target_view'=>cms_visualizer_view($b,$bv),'state'=>$state,
        'key'=>$selected['key']??null,'source_sha256'=>$ah,'target_sha256'=>$bh];
}
