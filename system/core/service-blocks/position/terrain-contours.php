<?php
// SPDX-License-Identifier: MIT
// Height isolines on the exact piecewise-linear sampled terrain mesh.
// No interpolation across a missing corner, smoothing or continuous DEM bound.
function cms_position_terrain_contour_edge(array $vertices,int $a,int $b,float $level): ?array {
    if($a>$b) [$a,$b]=[$b,$a];
    $p=$vertices[$a];$q=$vertices[$b];$h=(float)$p['height_m'];$k=(float)$q['height_m'];
    if(($h<$level)===($k<$level)) return null;
    // Lower-side boundary convention: an equal-level vertex is above.
    if($h===$level) return ['key'=>'v'.$a,'point'=>['latitude'=>$p['latitude'],'longitude'=>$p['longitude']]];
    if($k===$level) return ['key'=>'v'.$b,'point'=>['latitude'=>$q['latitude'],'longitude'=>$q['longitude']]];
    $t=($level-$h)/($k-$h);
    return ['key'=>'e'.$a.'-'.$b,'point'=>[
        'latitude'=>cms_position_geodesy_text((float)$p['latitude']+$t*((float)$q['latitude']-(float)$p['latitude'])),
        'longitude'=>cms_position_geodesy_text((float)$p['longitude']+$t*((float)$q['longitude']-(float)$p['longitude']))]];
}
function cms_position_terrain_contours(array $in): array {
    $mesh=cms_position_terrain_mesh(['terrain'=>$in['terrain']]);$v=$mesh['vertices'];$faces=$mesh['faces'];
    $levels=$in['levels_m'];$count=count($levels);
    if($count<1||$count>32||count($faces)*$count>131072)
        throw new InvalidArgumentException('position_terrain_contour_budget');
    $out=[];$last=null;$total=0;
    foreach($levels as $raw) {
        $level=cms_position_geodesy_number($raw,12000.0);
        if($last!==null&&$level<=$last) throw new InvalidArgumentException('position_terrain_contour_levels');
        $last=$level;$seen=[];$segments=[];$plateaus=0;
        foreach($faces as $face) {
            [$a,$b,$c]=[$face['a'],$face['b'],$face['c']];
            if((float)$v[$a]['height_m']===$level&&(float)$v[$b]['height_m']===$level&&
                (float)$v[$c]['height_m']===$level) {++$plateaus;continue;}
            $hits=[];
            foreach([[$a,$b],[$b,$c],[$c,$a]] as [$i,$j]) {
                $hit=cms_position_terrain_contour_edge($v,$i,$j,$level);
                if($hit!==null) $hits[$hit['key']]=$hit['point'];
            }
            if(count($hits)<2) continue;
            if(count($hits)!==2) throw new LogicException('Invalid triangle contour topology');
            ksort($hits,SORT_STRING);$key=implode(':',array_keys($hits));
            if(isset($seen[$key])) continue;
            $seen[$key]=true;$points=array_values($hits);
            if(++$total>8192) throw new InvalidArgumentException('position_terrain_contour_budget');
            $segments[]=['a'=>$points[0],'b'=>$points[1]];
        }
        $out[]=['height_m'=>cms_position_geodesy_text($level),'plateau_faces'=>$plateaus,'segments'=>$segments];
    }
    return ['algorithm'=>'regional-sampled-triangle-lower-boundary-v1','reference'=>$mesh['reference'],
        'state'=>$mesh['state'],'missing_cells'=>$mesh['missing_cells'],'levels'=>$out];
}
