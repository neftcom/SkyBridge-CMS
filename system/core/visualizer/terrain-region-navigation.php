<?php
// SPDX-License-Identifier: MIT
// Presentation-only navigation in the existing Position fine-cell lattice.
// No geographic inversion of an oblique camera, no raster resampling.
function cms_visualizer_region_viewport_request(array $post,array $spec): ?array {
    $raw=$post['region_viewport']??'';$action=$post['region_navigation']??'';
    if(!is_string($raw)||strlen($raw)>256||!is_string($action)||
        !in_array($action,['','zoom-in','zoom-out','left','right','up','down','reset'],true))
        throw new InvalidArgumentException('visualizer_region_viewport');
    if($raw===''&&$action==='') return null;
    $nx=$spec['region']['columns']-1;$ny=$spec['region']['rows']-1;
    if($nx<1||$ny<1||$nx>1023||$ny>1023)
        throw new InvalidArgumentException('visualizer_region_viewport');
    $full=['column_start'=>0,'column_end'=>$nx,'row_start'=>0,'row_end'=>$ny];
    if($action==='reset') return $full;
    $v=$raw===''?$full:json_decode($raw,true,4,JSON_THROW_ON_ERROR);
    if(!is_array($v)) throw new InvalidArgumentException('visualizer_region_viewport');
    cms_visualizer_keys($v,array_keys($full));
    foreach(['column'=>$nx,'row'=>$ny] as $axis=>$n) {
        $a=$v[$axis.'_start'];$b=$v[$axis.'_end'];
        if(!is_int($a)||!is_int($b)||$a<0||$a>=$b||$b>$n)
            throw new InvalidArgumentException('visualizer_region_viewport');
    }
    if($action==='') return array_replace($full,$v);
    foreach(['column'=>[$nx,'left','right'],'row'=>[$ny,'down','up']] as $axis=>[$n,$minus,$plus]) {
        $a=$v[$axis.'_start'];$size=$v[$axis.'_end']-$a;$new=$size;
        if($action==='zoom-in') $new=max(1,(int)floor($size*0.8));
        if($action==='zoom-out') $new=min($n,max($size+1,(int)ceil($size*1.25)));
        if($new!==$size) $a+=(int)floor(($size-$new)/2);
        if($action===$minus) $a-=max(1,(int)ceil($size*0.15));
        if($action===$plus) $a+=max(1,(int)ceil($size*0.15));
        $a=max(0,min($n-$new,$a));
        $v[$axis.'_start']=$a;$v[$axis.'_end']=$a+$new;
    }
    return array_replace($full,$v);
}
