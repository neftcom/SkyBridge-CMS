<?php
// SPDX-License-Identifier: MIT
// Differential of the bilinear source height at each native cell centre.
// Horizontal distances are in the WGS84 reference ellipsoid's local
// east/north metric, not projected map pixels or exaggerated mesh heights.
function cms_position_terrain_region_cell_scale(array $m,array $r,int $row): array {
    $latitude=$r['south']+($row+0.5)*$r['dy'];$phi=deg2rad($latitude);
    $s=sin($phi);$q=1-$m['e2']*$s*$s;
    $n=$m['a']/sqrt($q);$meridian=$m['a']*(1-$m['e2'])/($q*sqrt($q));
    $east=$n*cos($phi)*deg2rad($r['dx']);$north=$meridian*deg2rad($r['dy']);
    if($east<=0.0||$north<=0.0||!is_finite($east)||!is_finite($north))
        throw new InvalidArgumentException('position_terrain_region_metric_scale');
    return ['east_m'=>$east,'north_m'=>$north];
}
function cms_position_terrain_region_cell_gradient(array $h,array $scale): array {
    [$sw,$se,$ne,$nw]=$h;
    $east=(($se-$sw)+($ne-$nw))/(2*$scale['east_m']);
    $north=(($nw-$sw)+($ne-$se))/(2*$scale['north_m']);
    $grade=hypot($east,$north);
    // Flat at this sample means no defined downhill direction, even when
    // bilinear curvature away from the centre is nonzero.
    $aspect=$grade===0.0?null:cms_position_geodesy_text(
        cms_position_geodesy_angle(rad2deg(atan2(-$east,-$north)),false));
    return ['center_height_m'=>cms_position_geodesy_text(array_sum($h)/4),
        'east_gradient'=>cms_position_geodesy_text($east),'north_gradient'=>cms_position_geodesy_text($north),
        'slope_degrees'=>cms_position_geodesy_text(rad2deg(atan($grade))),
        'aspect_degrees'=>$aspect];
}
function cms_position_terrain_region_cell_point(array $r,float $x,float $y): array {
    return ['latitude'=>cms_position_geodesy_text($r['south']+$y*$r['dy']),
        'longitude'=>cms_position_geodesy_text(cms_position_geodesy_angle($r['west']+$x*$r['dx']))];
}
function cms_position_terrain_region_metric_cell(array $prepared,int $x,int $y,array $scale): array {
    $r=$prepared['region'];$layout=$prepared['layout'];
    // A native cell (unlike a node) belongs to one planned window.
    $id=intdiv($y,$layout['step_y'])*$layout['columns']+intdiv($x,$layout['step_x']);
    $entry=$prepared['windows'][$id]??null;
    $cell=['row'=>$y,'column'=>$x,'window_index'=>$id,'state'=>'unavailable-window',
        'center'=>cms_position_terrain_region_cell_point($r,$x+0.5,$y+0.5),
        'corners'=>[cms_position_terrain_region_cell_point($r,$x,$y),
            cms_position_terrain_region_cell_point($r,$x+1,$y),
            cms_position_terrain_region_cell_point($r,$x+1,$y+1),
            cms_position_terrain_region_cell_point($r,$x,$y+1)],
        'corner_heights_m'=>[null,null,null,null],'center_height_m'=>null,
        'east_gradient'=>null,'north_gradient'=>null,'slope_degrees'=>null,'aspect_degrees'=>null];
    if($entry===null) return $cell;
    $w=$entry['window'];$g=$entry['grid'];$i=$x-$w['column'];$j=$y-$w['row'];
    if($i<0||$i+1>=$g['nx']||$j<0||$j+1>=$g['ny'])
        throw new LogicException('Regional cell routing mismatch.');
    $heights=[$g['values'][$j][$i],$g['values'][$j][$i+1],
        $g['values'][$j+1][$i+1],$g['values'][$j+1][$i]];
    $cell['corner_heights_m']=array_map(static fn($h)=>$h===null?null:cms_position_geodesy_text($h),$heights);
    if(in_array(null,$heights,true)) {$cell['state']='nodata';return $cell;}
    $cell['state']='ok';
    return array_replace($cell,cms_position_terrain_region_cell_gradient($heights,$scale));
}
function cms_position_terrain_region_surface_metrics(array $in): array {
    $prepared=cms_position_terrain_region_prepare($in);$r=$prepared['region'];
    $v=cms_position_terrain_region_viewport($r,$in['viewport']);
    $count=($v['column_end']-$v['column_start'])*($v['row_end']-$v['row_start']);
    if($count>256) throw new InvalidArgumentException('position_terrain_region_metric_budget');
    $m=cms_position_geodesy_ellipsoid('WGS84');$cells=[];$available=0;$flat=0;$lo=null;$hi=null;
    for($y=$v['row_start'];$y<$v['row_end'];++$y) {
        $scale=cms_position_terrain_region_cell_scale($m,$r,$y);
        for($x=$v['column_start'];$x<$v['column_end'];++$x) {
            $c=cms_position_terrain_region_metric_cell($prepared,$x,$y,$scale);$cells[]=$c;
            if($c['state']!=='ok') continue;
            ++$available;if($c['aspect_degrees']===null) ++$flat;
            $s=(float)$c['slope_degrees'];
            $lo=$lo===null?$s:min($lo,$s);$hi=$hi===null?$s:max($hi,$s);
        }
    }
    return ['algorithm'=>'bilinear-centre-wgs84-ellipsoid-gradient-v1',
        'coverage'=>'native-cell-centres-only','aspect_reference'=>'downhill-geodetic-north-clockwise',
        'viewport'=>$v,'references'=>cms_position_terrain_region_references($prepared),
        'total_cells'=>$count,'available_cells'=>$available,'flat_cells'=>$flat,
        'state'=>$available===0?'unavailable':($available===$count?'complete':'partial'),
        'minimum_slope_degrees'=>$lo===null?null:cms_position_geodesy_text($lo),
        'maximum_slope_degrees'=>$hi===null?null:cms_position_geodesy_text($hi),'cells'=>$cells];
}
