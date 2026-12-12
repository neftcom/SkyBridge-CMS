<?php
// SPDX-License-Identifier: MIT
// Coherent bounded display mesh from independently prepared windows of
// the SAME Position regional lattice. No new height interpolation. All
// shared nodes are checked, including nulls and nodes skipped by detail.

// Window-local patch bounds, aligned to the common stride and window
// origin. The viewport is a half-open rectangle of fine cells, NOT
// arbitrary camera pixels. Whole boundary patches are retained.
function cms_position_terrain_region_patch_range(array $w,int $stride,?array $view): ?array {
    $nx=$w['window']['columns']-1;$ny=$w['window']['rows']-1;
    if($view===null) return [0,$nx,0,$ny];
    $x0=max(0,$view['column_start']-$w['column']);$x1=min($nx,$view['column_end']-$w['column']);
    $y0=max(0,$view['row_start']-$w['row']);$y1=min($ny,$view['row_end']-$w['row']);
    if($x0>=$x1||$y0>=$y1) return null;
    return [intdiv($x0,$stride)*$stride,min($nx,intdiv($x1+$stride-1,$stride)*$stride),
        intdiv($y0,$stride)*$stride,min($ny,intdiv($y1+$stride-1,$stride)*$stride)];
}
function cms_position_terrain_region_face_budget(array $windows,int $stride,?array $view=null): int {
    $faces=0;
    foreach($windows as $w) {
        $p=cms_position_terrain_region_patch_range($w,$stride,$view);
        if($p===null) continue;
        [$x0,$x1,$y0,$y1]=$p;
        $faces+=2*intdiv($x1-$x0+$stride-1,$stride)*intdiv($y1-$y0+$stride-1,$stride);
    }
    return $faces;
}
function cms_position_terrain_region_stride(array $windows,int $requested,int $limit,?array $view=null): int {
    $options=[1,2,4,8,16,32,64,128,256];
    if($limit<2||$limit>1024||($requested!==0&&!in_array($requested,$options,true)))
        throw new InvalidArgumentException('position_terrain_region_detail');
    foreach($requested===0?$options:[$requested] as $stride)
        if(cms_position_terrain_region_face_budget($windows,$stride,$view)<=$limit) return $stride;
    throw new InvalidArgumentException('position_terrain_region_mesh_budget');
}
function cms_position_terrain_region_viewport(array $region,array $v): array {
    foreach(['column','row'] as $axis) {
        $a=$v[$axis.'_start']??null;$b=$v[$axis.'_end']??null;
        $max=$region[$axis==='column'?'nx':'ny']-1;
        if(!is_int($a)||!is_int($b)||$a<0||$b>$max||$a>=$b)
            throw new InvalidArgumentException('position_terrain_region_viewport');
    }
    return $v;
}
function cms_position_terrain_region_view_cells(array $w,int $x,int $y,int $x1,int $y1,array $v): int {
    $a=max(0,min($x1+$w['column'],$v['column_end'])-max($x+$w['column'],$v['column_start']));
    $b=max(0,min($y1+$w['row'],$v['row_end'])-max($y+$w['row'],$v['row_start']));
    return $a*$b;
}
function cms_position_terrain_region_mesh_node(array &$mesh,array $region,array $w,array $g,int $x,int $y): int {
    $gx=$w['column']+$x;$gy=$w['row']+$y;$id=$gy*$region['nx']+$gx;
    $value=$g['values'][$y][$x];
    if($value===null) throw new LogicException('Missing regional mesh vertex.');
    if(isset($mesh['index'][$id])) return $mesh['index'][$id];
    $i=count($mesh['vertices']);$mesh['index'][$id]=$i;$mesh['node_indices'][]=$id;
    $mesh['vertices'][]=['latitude'=>cms_position_geodesy_text($region['south']+$gy*$region['dy']),
        'longitude'=>cms_position_geodesy_text(cms_position_geodesy_angle($region['west']+$gx*$region['dx'])),
        'height_m'=>cms_position_geodesy_text($value)];
    return $i;
}
function cms_position_terrain_region_patch_available(array $g,int $x0,int $y0,int $x1,int $y1): bool {
    // All fine nodes of a coarse patch must be known, not just its four
    // corners. Omit an entire coarse patch containing a no-data hole.
    for($y=$y0;$y<=$y1;++$y) for($x=$x0;$x<=$x1;++$x)
        if($g['values'][$y][$x]===null) return false;
    return true;
}
function cms_position_terrain_region_mesh_window(array &$mesh,array $region,array $entry,int $stride,
    ?array $view,int &$viewCells): array {
    $w=$entry['window'];$r=$entry['reference'];$g=$entry['grid'];
    $nx=$g['nx'];$ny=$g['ny'];$available=$entry['available_nodes'];
    $total=($nx-1)*($ny-1);$represented=0;$before=count($mesh['faces']);
    // Preparation has already validated and counted every fine node.
    // Only partially populated windows need a per-patch no-data scan.
    $complete=$available===$nx*$ny;
    // Windows share their entire edge intervals, therefore the same
    // stride and endpoint rule cannot create a T junction along an edge.
    $range=cms_position_terrain_region_patch_range($w,$stride,$view);
    if($range!==null&&$available>0) {
        [$left,$right,$bottom,$top]=$range;
        for($y=$bottom;$y<$top;$y+=$stride) for($x=$left;$x<$right;$x+=$stride) {
        $x1=min($nx-1,$x+$stride);$y1=min($ny-1,$y+$stride);
        if(!$complete&&!cms_position_terrain_region_patch_available($g,$x,$y,$x1,$y1)) continue;
        $a=cms_position_terrain_region_mesh_node($mesh,$region,$w,$g,$x,$y);
        $b=cms_position_terrain_region_mesh_node($mesh,$region,$w,$g,$x1,$y);
        $c=cms_position_terrain_region_mesh_node($mesh,$region,$w,$g,$x,$y1);
        $d=cms_position_terrain_region_mesh_node($mesh,$region,$w,$g,$x1,$y1);
        $mesh['faces'][]=['a'=>$a,'b'=>$b,'c'=>$d];$mesh['face_windows'][]=$w['index'];
        $mesh['faces'][]=['a'=>$a,'b'=>$d,'c'=>$c];$mesh['face_windows'][]=$w['index'];
        $represented+=($x1-$x)*($y1-$y);
        if($view!==null) $viewCells+=cms_position_terrain_region_view_cells($w,$x,$y,$x1,$y1,$view);
        }
    }
    return ['index'=>$w['index'],'reference'=>$r,'total_nodes'=>$nx*$ny,'available_nodes'=>$available,
        'total_cells'=>$total,'represented_cells'=>$represented,'omitted_cells'=>$total-$represented,
        'display_faces'=>count($mesh['faces'])-$before];
}
function cms_position_terrain_region_mesh(array $in): array {
    return cms_position_terrain_region_mesh_run($in,null);
}
function cms_position_terrain_region_view_mesh(array $in): array {
    return cms_position_terrain_region_mesh_run($in,$in['viewport']);
}
function cms_position_terrain_region_mesh_run(array $in,?array $view): array {
    $prepared=cms_position_terrain_region_prepare($in);
    $region=$prepared['region'];$plan=$prepared['plan'];$selected=$prepared['windows'];
    if($view!==null) $view=cms_position_terrain_region_viewport($region,$view);
    $stride=cms_position_terrain_region_stride(array_column($selected,'window'),$in['stride'],$in['face_limit']??1024,$view);
    $mesh=['index'=>[],'vertices'=>[],'node_indices'=>[],'faces'=>[],'face_windows'=>[]];
    $windows=[];$selectedCells=0;$represented=0;$viewCells=0;$visible=0;
    foreach($selected as $entry) {
        if($view!==null&&cms_position_terrain_region_patch_range($entry['window'],$stride,$view)!==null) ++$visible;
        $row=cms_position_terrain_region_mesh_window($mesh,$region,$entry,$stride,$view,$viewCells);
        $windows[]=$row;$selectedCells+=$row['total_cells'];$represented+=$row['represented_cells'];
    }
    if(count($mesh['vertices'])>4096||count($mesh['faces'])>1024)
        throw new LogicException('Regional mesh budget mismatch.');
    $projected=cms_position_terrain_local_project($mesh['vertices'],$in['origin']);
    $total=($region['nx']-1)*($region['ny']-1);
    $out=['algorithm'=>$view===null?'aligned-regional-enu-display-mesh-v1':'aligned-regional-enu-viewport-mesh-v1',
        'state'=>$represented===0?'unavailable':($represented===$total?'complete':'partial'),
        'stride'=>$stride,'total_windows'=>count($plan['windows']),'selected_windows'=>count($windows),
        'region_cells'=>$total,'selected_cells'=>$selectedCells,'represented_cells'=>$represented,
        'omitted_cells'=>$total-$represented,'windows'=>$windows,'geographic_vertices'=>$mesh['vertices']]+
        $projected+['faces'=>$mesh['faces'],'node_indices'=>$mesh['node_indices'],'face_windows'=>$mesh['face_windows']];
    if($view!==null) {
        $cells=($view['column_end']-$view['column_start'])*($view['row_end']-$view['row_start']);
        if($viewCells>$cells) throw new LogicException('Regional viewport coverage mismatch.');
        $out+=['viewport'=>$view,'visible_windows'=>$visible,'viewport_cells'=>$cells,
            'represented_viewport_cells'=>$viewCells,'omitted_viewport_cells'=>$cells-$viewCells,
            'viewport_state'=>$viewCells===0?'unavailable':($viewCells===$cells?'complete':'partial')];
    }
    return $out;
}
