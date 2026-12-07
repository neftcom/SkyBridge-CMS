<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/browser-panel.php';

// General selection groups over already authorized, revision-bound browser
// panels. Neither a group key nor a scene object ID grants source access.
function cms_visualizer_browser_selection_group(array $panels,array $groups): array {
    $panels=cms_visualizer_list($panels,4);$groups=cms_visualizer_list($groups,1536);
    if(!$panels) throw new InvalidArgumentException('visualizer_selection_panels');
    $digests=[];$objects=[];$seen=[];$keys=[];$out=[];
    foreach($panels as $i=>$p) {
        $digest=$p['scene_sha256']??null;
        if(!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest))
            throw new InvalidArgumentException('visualizer_selection_scene');
        $digests[]=$digest;$objects[$i]=array_fill_keys(array_column($p['objects'],'id'),true);
    }
    foreach($groups as $g) {
        cms_visualizer_keys($g,['key','members']);
        $key=cms_visualizer_id($g['key'],$keys);$members=[];$perPanel=[];
        foreach(cms_visualizer_list($g['members'],count($panels)) as $m) {
            cms_visualizer_keys($m,['panel','scene_sha256','object_id']);
            $i=$m['panel'];$id=$m['object_id'];
            if(!is_int($i)||!isset($digests[$i])||$m['scene_sha256']!==$digests[$i]||
                !is_string($id)||!isset($objects[$i][$id])||isset($seen[$i][$id])||isset($perPanel[$i]))
                throw new InvalidArgumentException('visualizer_selection_member');
            $seen[$i][$id]=true;$perPanel[$i]=true;$members[]=['panel'=>$i,'object_id'=>$id];
        }
        if(count($members)<2) throw new InvalidArgumentException('visualizer_selection_members');
        $out[]=['key'=>$key,'members'=>$members];
    }
    return ['panels'=>$panels,'binding'=>['format'=>1,'scene_sha256'=>$digests,'groups'=>$out]];
}
