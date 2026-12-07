<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/browser-panel.php';
// Time is presentation metadata over immutable authorized scene subsets.
// It neither changes layer authorization nor computes a new source value.
function cms_visualizer_timeline_model(array $panels,array $epochs,array $bindings): array {
    $epochs=cms_visualizer_list($epochs,512);$previous=null;$index=[];
    if(!$epochs) throw new InvalidArgumentException('visualizer_timeline_epochs');
    foreach($epochs as $i=>$epoch) {
        if(!is_int($epoch)||$epoch< -62135596800||$epoch>253402300799||
            ($previous!==null&&$epoch<=$previous)) throw new InvalidArgumentException('visualizer_timeline_epochs');
        $index[$epoch]=$i;$previous=$epoch;
    }
    $panels=cms_visualizer_list($panels,4);$bindings=cms_visualizer_list($bindings,4096);
    if(!$panels) throw new InvalidArgumentException('visualizer_timeline_panels');
    $digests=[];$objects=[];$seen=[];$frames=array_fill(0,count($epochs),[]);
    foreach($panels as $i=>$panel) {
        $digest=$panel['scene_sha256']??null;
        if(!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest))
            throw new InvalidArgumentException('visualizer_timeline_scene');
        $digests[]=$digest;
        $objects[$i]=array_fill_keys(array_column($panel['objects'],'id'),true);
    }
    foreach($bindings as $b) {
        cms_visualizer_keys($b,['panel','scene_sha256','epoch','object_id']);
        $i=$b['panel'];$epoch=$b['epoch'];$id=$b['object_id'];
        if(!is_int($i)||!isset($digests[$i])||!is_int($epoch)||!isset($index[$epoch])||
            $b['scene_sha256']!==$digests[$i]||!is_string($id)||!isset($objects[$i][$id])||isset($seen[$i][$id]))
            throw new InvalidArgumentException('visualizer_timeline_binding');
        $seen[$i][$id]=true;
        $frames[$index[$epoch]][]=['panel'=>$i,'object_id'=>$id];
    }
    $out=[];
    foreach($epochs as $i=>$epoch) $out[]=['epoch'=>$epoch,'objects'=>$frames[$i]];
    return ['format'=>1,'scene_sha256'=>$digests,'frames'=>$out];
}
