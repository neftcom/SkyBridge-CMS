<?php
// SPDX-License-Identifier: MIT
// One aligned regional input boundary for physical samples and display meshes.
// Validate even hidden/shared nodes; a missing window is never interpolated.
function cms_position_terrain_region_prepare(array $in): array {
    // Exact, calculation-local reuse across API operations in the same PHP
    // request. No IO, authorization change, caller digest or mutable cache
    // key. Only one validated region is retained; PHP arrays are COW.
    static $previous=null,$result=null;
    $key=array_intersect_key($in,array_flip(['region','anchor_longitude','window_rows','window_columns','tiles']));
    if($previous!==null&&$key===$previous) return $result;
    $prepared=cms_position_terrain_region_prepare_uncached($in);
    $previous=$key;$result=$prepared;
    return $prepared;
}
function cms_position_terrain_region_prepare_uncached(array $in): array {
    $tiles=$in['tiles'];
    if(!$tiles||count($tiles)>16) throw new InvalidArgumentException('position_terrain_region_mesh_windows');
    $anchor=cms_position_geodesy_angle(cms_position_geodesy_number($in['anchor_longitude'],180.0));
    $region=cms_position_terrain_mosaic_window($in['region'],$anchor,1024,262144);
    $plan=cms_position_terrain_region_plan(['region'=>$in['region'],'anchor_longitude'=>$in['anchor_longitude'],
        'window_rows'=>$in['window_rows'],'window_columns'=>$in['window_columns'],'sources'=>[]]);
    $selected=[];$nodes=0;
    foreach($tiles as $tile) {
        $id=$tile['index'];$w=$plan['windows'][$id]??null;
        if(!is_int($id)||$id<0||$w===null||isset($selected[$id]))
            throw new InvalidArgumentException('position_terrain_region_mesh_index');
        if(($nodes+=$w['total_nodes'])>131072)
            throw new InvalidArgumentException('position_terrain_region_mesh_source_budget');
        $selected[$id]=['window'=>$w,'terrain'=>$tile['terrain']];
    }
    ksort($selected,SORT_NUMERIC);$common=null;$seams=[];$windows=[];
    foreach($selected as $id=>$item) {
        $w=$item['window'];[$r,$g]=cms_position_terrain_prepare($item['terrain']);
        if($r['vertical_reference']!=='ellipsoidal'||$g['periodic'])
            throw new InvalidArgumentException('position_terrain_mosaic_reference');
        $identity=[$r['model_id'],$r['source_kind'],$r['horizontal_frame'],$r['vertical_reference'],$r['vertical_datum']];
        if($common===null) $common=$identity;
        elseif($identity!==$common) throw new InvalidArgumentException('position_terrain_region_mesh_reference');
        $rect=cms_position_terrain_region_rect($region,$g,(string)$id);
        $nx=$g['nx'];$ny=$g['ny'];
        if($rect===null||$rect['x0']!==$w['column']||$rect['y0']!==$w['row']||
            $nx!==$w['window']['columns']||$ny!==$w['window']['rows'])
            throw new InvalidArgumentException('position_terrain_region_mesh_window');
        $available=0;
        foreach($g['values'] as $y=>$line) foreach($line as $x=>$v) {
            if($v!==null) ++$available;
            if($x!==0&&$y!==0&&$x!==$nx-1&&$y!==$ny-1) continue;
            $node=($w['row']+$y)*$region['nx']+$w['column']+$x;
            if(array_key_exists($node,$seams)&&$seams[$node]!==$v)
                throw new InvalidArgumentException('position_terrain_region_mesh_seam');
            $seams[$node]=$v;
        }
        $windows[$id]=['window'=>$w,'reference'=>$r,'grid'=>$g,'available_nodes'=>$available];
    }
    $layout=['step_x'=>$in['window_columns']-1,'step_y'=>$in['window_rows']-1,
        'columns'=>intdiv($region['nx']-2,$in['window_columns']-1)+1,
        'rows'=>intdiv($region['ny']-2,$in['window_rows']-1)+1];
    return compact('region','plan','windows','layout');
}

// Convert once to canonical lattice coordinates (longitude span <180 degrees).
// The same fractions on a shared edge go to the common bilinear kernel.
// Snap numerical residue using the existing lattice alignment tolerance.
function cms_position_terrain_region_axis(float $f,int $n): ?float {
    if($f< -1e-7||$f>$n-1+1e-7) return null;
    if(abs($f-round($f))<=1e-7) $f=round($f);
    return max(0.0,min((float)($n-1),$f));
}
// A regular subdivision can cover a sample by at most two windows per
// axis. At a shared node/edge both owners must be considered, in the
// planner's row-major order. The axis has already snapped lattice residue.
function cms_position_terrain_region_axis_windows(float $f,int $step,int $count): array {
    $i=(int)floor($f/$step);$out=[];
    if($i>0&&$i-1<$count&&$f===(float)($i*$step)) $out[]=$i-1;
    if($i<$count) $out[]=$i;
    return $out;
}
function cms_position_terrain_region_window_indices(array $layout,float $fx,float $fy): array {
    $xs=cms_position_terrain_region_axis_windows($fx,$layout['step_x'],$layout['columns']);
    $ys=cms_position_terrain_region_axis_windows($fy,$layout['step_y'],$layout['rows']);
    $out=[];foreach($ys as $y) foreach($xs as $x) $out[]=$y*$layout['columns']+$x;
    return $out;
}
function cms_position_terrain_region_sample(array $prepared,array $point,float $distance): array {
    [$lat,$lon]=cms_position_geodesy_latlon($point);$r=$prepared['region'];
    $fx=cms_position_terrain_region_axis(cms_position_geodesy_angle($lon-$r['west'])/$r['dx'],$r['nx']);
    $fy=cms_position_terrain_region_axis(($lat-$r['south'])/$r['dy'],$r['ny']);
    $state='outside';$height=null;$indices=[];
    if($fx!==null&&$fy!==null) {
        $state='unavailable-window';
        foreach(cms_position_terrain_region_window_indices($prepared['layout'],$fx,$fy) as $id) {
            $entry=$prepared['windows'][$id]??null;
            if($entry===null) continue;
            $w=$entry['window'];$g=$entry['grid'];$x=$fx-$w['column'];$y=$fy-$w['row'];
            if($x<0.0||$y<0.0||$x>$g['nx']-1||$y>$g['ny']-1) continue;
            // A shared edge has the same fine nodes (including null) on
            // both sides; do not use a coarser mesh or pick a better value.
            if(!$indices) [$state,$height]=cms_position_geodesy_regular_grid_interpolate($g,$x,$y);
            $indices[]=$id;
        }
    }
    return ['distance_m'=>cms_position_geodesy_text($distance),'latitude'=>$point['latitude'],
        'longitude'=>$point['longitude'],'state'=>$state,'height_m'=>$height===null?null:cms_position_geodesy_text($height),
        'window_indices'=>$indices];
}
function cms_position_terrain_region_references(array $prepared): array {
    $out=[];foreach($prepared['windows'] as $id=>$entry) $out[]=['index'=>$id,'reference'=>$entry['reference']];
    return $out;
}

// Measured-sample statistics only. Never accumulate ascent, descent or
// distance across unavailable samples. These are not continuous extrema.
function cms_position_terrain_profile_metrics(array $samples): array {
    $ok=0;$pairs=0;$up=0.0;$down=0.0;$distance=0.0;$min=null;$max=null;$previous=null;
    $gradeUp=null;$gradeDown=null;$steepest=null;$from=null;$to=null;
    foreach($samples as $i=>$s) {
        if($s['state']!=='ok') {$previous=null;continue;}
        ++$ok;$h=(float)$s['height_m'];$d=(float)$s['distance_m'];
        if($min===null||$h<(float)$samples[$min]['height_m']) $min=$i;
        if($max===null||$h>(float)$samples[$max]['height_m']) $max=$i;
        if($previous!==null) {
            $run=$d-$previous[1];
            if($run<=0.0) throw new LogicException('Non-increasing terrain sample chainage.');
            ++$pairs;$delta=$h-$previous[0];$up+=max(0.0,$delta);$down+=max(0.0,-$delta);
            $distance+=$run;
            // Profile grade uses geodesic chainage or signed transverse
            // offsets, never screen-space distance or vertical exaggeration.
            $grade=100.0*$delta/$run;$angle=rad2deg(atan2($delta,$run));
            $gradeUp=max($gradeUp??0.0,$grade,0.0);
            $gradeDown=max($gradeDown??0.0,-$grade,0.0);
            if($steepest===null||abs($angle)>abs($steepest)) {
                $steepest=$angle;$from=$previous[2];$to=$i;
            }
        }
        $previous=[$h,$d,$i];
    }
    return ['total_samples'=>count($samples),'available_samples'=>$ok,'adjacent_available_pairs'=>$pairs,
        'adjacent_sample_distance_m'=>cms_position_geodesy_text($distance),
        'sampled_ascent_m'=>cms_position_geodesy_text($up),'sampled_descent_m'=>cms_position_geodesy_text($down),
        'minimum_sample_index'=>$min,'maximum_sample_index'=>$max,
        'minimum_height_m'=>$min===null?null:$samples[$min]['height_m'],
        'maximum_height_m'=>$max===null?null:$samples[$max]['height_m'],
        'maximum_ascent_grade_percent'=>$gradeUp===null?null:cms_position_geodesy_text($gradeUp),
        'maximum_descent_grade_percent'=>$gradeDown===null?null:cms_position_geodesy_text($gradeDown),
        'steepest_slope_degrees'=>$steepest===null?null:cms_position_geodesy_text($steepest),
        'steepest_from_sample_index'=>$from,'steepest_to_sample_index'=>$to];
}
function cms_position_terrain_region_route_section(array $in): array {
    $prepared=cms_position_terrain_region_prepare($in);
    $out=cms_position_terrain_route_sample($in,static fn($p,$d)=>cms_position_terrain_region_sample($prepared,$p,$d));
    return ['algorithm'=>'sampled-aligned-regional-wgs84-route-v1',
        'references'=>cms_position_terrain_region_references($prepared)]+$out+
        ['metrics'=>cms_position_terrain_profile_metrics($out['samples'])];
}
function cms_position_terrain_region_cross_sections(array $in): array {
    $prepared=cms_position_terrain_region_prepare($in);
    $out=cms_position_terrain_cross_sample($in,static fn($p,$d)=>cms_position_terrain_region_sample($prepared,$p,$d));
    foreach($out['sections'] as &$section) $section['metrics']=cms_position_terrain_profile_metrics($section['samples']);
    unset($section);
    return ['algorithm'=>'sampled-aligned-regional-wgs84-cross-sections-v1',
        'references'=>cms_position_terrain_region_references($prepared)]+$out;
}
