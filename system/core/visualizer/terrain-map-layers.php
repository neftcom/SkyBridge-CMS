<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/map.php';
require_once __DIR__.'/surface.php';
require_once __DIR__.'/geographic-frame.php';
function cms_geodata_overlay_contours(array $review,array $contours,array $frame,?CmsCoreApiContext $context=null): array {
    $points=[];$edges=[];
    foreach($contours['levels'] as $i=>$level) foreach($level['segments'] as $j=>$s) {
        if(count($edges)>=1024) throw new InvalidArgumentException('visualizer_overlay_contour_budget');
        $edges[]=['id'=>'contour-'.$i.'-'.$j,'a'=>count($points),'b'=>count($points)+1];
        $points[]=$s['a'];$points[]=$s['b'];
    }
    $xy=cms_geodata_overlay_project($review,$points,$context);
    if($xy['frame_sha256']!==$frame['frame_sha256']) throw new LogicException('Map frame mismatch.');
    $features=[];$omitted=0;
    $style=cms_visualizer_chart_style('none','#704b2b','1');
    foreach($edges as $edge) {
        $a=$xy['points'][$edge['a']];$b=$xy['points'][$edge['b']];
        if(!cms_geodata_overlay_edge($a,$b,$frame['world_pixels'])) {++$omitted;continue;}
        $features[]=['id'=>$edge['id'],'kind'=>'path','style'=>$style,
            'points'=>[cms_geodata_overlay_display_point($a),cms_geodata_overlay_display_point($b)]];
    }
    return ['layer'=>['id'=>'contours','role'=>'relief','visible'=>true,'features'=>$features],
        'omitted'=>$omitted];
}
function cms_geodata_overlay_route(array $samples,array $frame): array {
    $xy=$frame['points'];$features=[];$markers=[];$ids=[];
    $style=cms_visualizer_chart_style('none','#165da8','2');
    $paths=cms_geodata_overlay_path_runs($xy,$frame['world_pixels']);
    foreach($paths['runs'] as $i=>$run)
        $features[]=['id'=>'route-'.$i,'kind'=>'path','style'=>$style,'points'=>$run];
    foreach($xy as $i=>$point) {
        if($point['state']!=='ok') continue;
        $p=cms_geodata_overlay_display_point($point);
        $id='station-'.$i;$ids[$i]=$id;
        $color=$samples[$i]['height_m']===null?'#858585':'#165da8';
        $markers[]=['id'=>$id,'kind'=>'point','style'=>cms_visualizer_chart_style($color,'#ffffff','1'),
            'point'=>$p,'radius'=>'3'];
    }
    return ['layers'=>[['id'=>'route','role'=>'overlay','visible'=>true,'features'=>$features],
        ['id'=>'stations','role'=>'markers','visible'=>true,'features'=>$markers]],
        'marker_ids'=>$ids,'omitted'=>$paths['omitted'],'outside_points'=>count($xy)-count($ids)];
}
function cms_geodata_overlay_surface(array $review,array $mesh,array $frame,array $bands,string $opacity,string $title,?CmsCoreApiContext $context=null): array {
    $xy=cms_geodata_overlay_project($review,$mesh['vertices'],$context);
    if($xy['frame_sha256']!==$frame['frame_sha256']) throw new LogicException('Map frame mismatch.');
    if(count($mesh['faces'])>1024) throw new InvalidArgumentException('visualizer_overlay_surface_budget');
    $w=$frame['width'];$h=$frame['height'];$vertices=[];$faces=[];$ids=[];$omitted=0;$faceIndices=[];
    foreach($mesh['faces'] as $sourceIndex=>$face) {
        $a=$xy['points'][$face['a']];$b=$xy['points'][$face['b']];$c=$xy['points'][$face['c']];
        if(!cms_geodata_overlay_edge($a,$b,$frame['world_pixels'])||
            !cms_geodata_overlay_edge($b,$c,$frame['world_pixels'])||
            !cms_geodata_overlay_edge($c,$a,$frame['world_pixels'])) {++$omitted;continue;}
        $f=[];
        foreach($face as $corner=>$id) {
            if(!isset($ids[$id])) {
                $p=$xy['points'][$id];$ids[$id]=count($vertices);
                // The shared surface adapter expects an upward y axis.
                $vertices[]=['x'=>$p['x'],'y'=>sprintf('%.17H',$h-(float)$p['y']),
                    'depth'=>null,'value'=>$mesh['vertices'][$id]['height_m']];
            }
            $f[$corner]=$ids[$id];
        }
        $faces[]=$f;$faceIndices[]=$sourceIndex;
    }
    $r=cms_visualizer_surface_scene(['title'=>$title,'description'=>'','width'=>$w,'height'=>$h,
        'projection'=>'EPSG:3857','mode'=>'planar','x_bounds'=>['min'=>'0','max'=>(string)$w],
        'y_bounds'=>['min'=>'0','max'=>(string)$h],'vertices'=>$vertices,'faces'=>$faces,
        'bands'=>$bands,'stroke'=>'none']);
    $layer=$r['scene']['layers'][0];$layer['id']='height-bands';
    $opacity=cms_visualizer_number($opacity,0.0,1.0);
    $faceIds=[];
    foreach($layer['objects'] as &$object) {
        $object['style']['opacity']=$opacity;
        // The common renderer keeps its input face ordinal in the ID,
        // even after discarding a degenerate projected triangle.
        $index=(int)substr($object['id'],5);
        $faceIds[$faceIndices[$index]]=$object['id'];
    }
    unset($object);
    return ['layer'=>$layer,'omitted'=>$omitted,'drawn'=>$r['drawn'],
        'degenerate'=>$r['degenerate'],'missing'=>$r['missing'],'face_ids'=>$faceIds];
}
