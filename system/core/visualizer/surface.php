<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/chart.php';
// Generic projected surface preview. Coordinates and optional camera depth
// come from the authoritative source; the visualizer only maps display
// extents and selects an explicit colour band. No elevation interpolation.
function cms_visualizer_surface_scene(array $in,?array $illumination=null): array {
    cms_visualizer_keys($in,['title','description','width','height','projection','mode',
        'x_bounds','y_bounds','vertices','faces','bands','stroke']);
    $w=$in['width'];$h=$in['height'];
    if(!is_int($w)||!is_int($h)||$w<32||$h<32||$w>8192||$h>8192||
        !in_array($in['mode'],['planar','depth-preview'],true)||
        !is_string($in['projection'])||!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:-]{0,95}$/D',$in['projection']))
        throw new InvalidArgumentException('visualizer_surface_options');
    $xb=cms_visualizer_chart_bounds($in['x_bounds']);$yb=cms_visualizer_chart_bounds($in['y_bounds']);
    $stroke=cms_visualizer_color($in['stroke']);$bands=[];$last=null;
    foreach(cms_visualizer_list($in['bands'],32) as $band) {
        if(!is_array($band)) throw new InvalidArgumentException('visualizer_surface_band');
        cms_visualizer_keys($band,['upper','color']);
        $upper=(float)cms_visualizer_dataset_number($band['upper']);$color=cms_visualizer_color($band['color']);
        if(($last!==null&&$upper<=$last)||$color==='none') throw new InvalidArgumentException('visualizer_surface_band');
        $last=$upper;$bands[]=[$upper,$color];
    }
    if(!$bands) throw new InvalidArgumentException('visualizer_surface_band');
    $v=[];
    foreach(cms_visualizer_list($in['vertices'],4096) as $row) {
        if(!is_array($row)) throw new InvalidArgumentException('visualizer_surface_vertex');
        cms_visualizer_keys($row,['x','y','depth','value']);
        $x=cms_visualizer_chart_value($row['x'],$xb);$y=cms_visualizer_chart_value($row['y'],$yb);
        if($x===null||$y===null||($in['mode']==='planar'&&$row['depth']!==null)||
            ($in['mode']==='depth-preview'&&$row['depth']===null))
            throw new InvalidArgumentException('visualizer_surface_vertex');
        $v[]=['point'=>['x'=>cms_visualizer_chart_coordinate(cms_visualizer_chart_project($x,$xb,0,$w)),
            'y'=>cms_visualizer_chart_coordinate(cms_visualizer_chart_project($y,$yb,$h,0))],
            'value'=>$row['value']===null?null:(float)cms_visualizer_dataset_number($row['value']),
            'depth'=>$row['depth']===null?0.0:(float)cms_visualizer_dataset_number($row['depth'])];
    }
    $faces=cms_visualizer_list($in['faces'],1024);$seen=[];$draw=[];$missing=0;$degenerate=0;
    $light=null;
    if($illumination!==null) {
        $light=cms_visualizer_list($illumination,1024);
        if(count($light)!==count($faces)) throw new InvalidArgumentException('visualizer_surface_light');
        foreach($light as &$vLight) {
            if($vLight===null) continue;
            $vLight=(float)cms_visualizer_dataset_number($vLight);
            if($vLight<0.0||$vLight>1.0) throw new InvalidArgumentException('visualizer_surface_light');
        }
        unset($vLight);
    }
    foreach($faces as $i=>$face) {
        if(!is_array($face)) throw new InvalidArgumentException('visualizer_surface_face');
        cms_visualizer_keys($face,['a','b','c']);$ids=[$face['a'],$face['b'],$face['c']];
        foreach($ids as $id) if(!is_int($id)||$id<0||$id>=count($v)) throw new InvalidArgumentException('visualizer_surface_face');
        if(count(array_unique($ids))!==3) throw new InvalidArgumentException('visualizer_surface_face');
        $key=$ids;sort($key,SORT_NUMERIC);$key=implode(':',$key);
        if(isset($seen[$key])) throw new InvalidArgumentException('visualizer_surface_face_duplicate');
        $seen[$key]=true;$rows=array_map(static fn($id)=>$v[$id],$ids);
        if(in_array(null,array_column($rows,'value'),true)) {++$missing;continue;}
        [$a,$b,$c]=array_column($rows,'point');
        $area=((float)$b['x']-(float)$a['x'])*((float)$c['y']-(float)$a['y'])-
            ((float)$b['y']-(float)$a['y'])*((float)$c['x']-(float)$a['x']);
        if($area===0.0||($light!==null&&$light[$i]===null)) {++$degenerate;continue;}
        $value=array_sum(array_column($rows,'value'))/3;
        $color=null;foreach($bands as [$upper,$fill]) if($value<=$upper) {$color=$fill;break;}
        if($color===null) throw new InvalidArgumentException('visualizer_surface_band_coverage');
        if($light!==null) {
            // Display-only modulation of RGB channels. The numeric normal
            // and diffuse factor have already been calculated by Geometry.
            $color=sprintf('#%02x%02x%02x',(int)round(hexdec(substr($color,1,2))*$light[$i]),
                (int)round(hexdec(substr($color,3,2))*$light[$i]),(int)round(hexdec(substr($color,5,2))*$light[$i]));
        }
        $draw[]=['index'=>$i,'depth'=>array_sum(array_column($rows,'depth'))/3,
            'object'=>['id'=>'face-'.$i,'type'=>'polygon','style'=>cms_visualizer_chart_style($color,$stroke),
                'points'=>[$a,$b,$c]]];
    }
    // Larger input depth is farther from the supplied camera. This bounded
    // painter preview is not a z-buffer; overlapping triangles may be wrong.
    if($in['mode']==='depth-preview')
        usort($draw,static fn($a,$b)=>($b['depth']<=>$a['depth'])?:($a['index']<=>$b['index']));
    $scene=cms_visualizer_scene(['format'=>1,'title'=>$in['title'],'description'=>$in['description'],
        'width'=>$w,'height'=>$h,'layers'=>[['id'=>'surface','visible'=>true,'objects'=>array_column($draw,'object')]]]);
    return ['scene'=>$scene,'projection'=>$in['projection'],'mode'=>$in['mode'],
        'drawn'=>count($draw),'missing'=>$missing,'degenerate'=>$degenerate,
        'scene_sha256'=>hash('sha256',cms_visualizer_scene_bytes($scene))];
}
