<?php
// SPDX-License-Identifier: MIT
// Plan a regional point-grid using source footprints only. This is not a
// statement about actual terrain availability; the existing mosaic checks
// measured values and conflicts when a particular window is prepared.

function cms_position_terrain_region_rect(array $w,array $g,string $id): ?array {
    $relative=cms_position_terrain_mosaic_relative($w,$g);
    if($relative===null) return null;
    if(abs($g['dx']/$w['dx']-1)>1e-10||abs($g['dy']/$w['dy']-1)>1e-10)
        throw new InvalidArgumentException('position_terrain_mosaic_alignment');
    [$x,$y]=$relative;
    $i=cms_position_terrain_mosaic_offset($x,$g['dx']/$w['dx'],$g['nx']);
    $j=cms_position_terrain_mosaic_offset($y,$g['dy']/$w['dy'],$g['ny']);
    return ['id'=>$id,'x0'=>$i,'x1'=>$i+$g['nx']-1,'y0'=>$j,'y1'=>$j+$g['ny']-1,
        'source_nodes'=>$g['nx']*$g['ny']];
}
function cms_position_terrain_region_clip(array $rects,int $x,int $y,int $nx,int $ny): array {
    $out=[];
    foreach($rects as $r) {
        $a=max($r['x0'],$x);$b=min($r['x1'],$x+$nx-1);
        $c=max($r['y0'],$y);$d=min($r['y1'],$y+$ny-1);
        if($a<=$b&&$c<=$d)
            $out[]=array_replace($r,['x0'=>$a-$x,'x1'=>$b-$x,'y0'=>$c-$y,'y1'=>$d-$y]);
    }
    return $out;
}
// Count the union of closed integer node rectangles, without allocating
// one element per node or double counting overlapping source footprints.
function cms_position_terrain_region_coverage(array $rects,int $rows): int {
    $total=0;
    for($y=0;$y<$rows;++$y) {
        $intervals=[];
        foreach($rects as $r) if($r['y0']<=$y&&$r['y1']>=$y)
            $intervals[]=[$r['x0'],$r['x1']];
        sort($intervals,SORT_REGULAR);
        $end=-1;
        foreach($intervals as [$a,$b]) {
            if($b<=$end) continue;
            $total+=$b-max($a,$end+1)+1;$end=$b;
        }
    }
    return $total;
}
function cms_position_terrain_region_state(int $covered,int $total): string {
    return $covered===0?'unavailable':($covered===$total?'complete-footprint':'partial-footprint');
}
function cms_position_terrain_region_plan(array $in): array {
    $anchor=cms_position_geodesy_angle(cms_position_geodesy_number($in['anchor_longitude'],180.0));
    $w=cms_position_terrain_mosaic_window($in['region'],$anchor,1024,262144);
    $wr=$in['window_rows'];$wc=$in['window_columns'];
    if($wr<2||$wc<2||$wr>256||$wc>256||$wr*$wc>16384||count($in['sources'])>32)
        throw new InvalidArgumentException('position_terrain_region_budget');
    $wx=(int)ceil(($w['nx']-1)/($wc-1));$wy=(int)ceil(($w['ny']-1)/($wr-1));
    if($wx*$wy>64) throw new InvalidArgumentException('position_terrain_region_windows');
    $rects=[];$rejected=[];$seen=[];
    foreach($in['sources'] as $s) {
        $id=$s['id'];
        if(!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:-]{0,63}$/D',$id)||isset($seen[$id]))
            throw new InvalidArgumentException('position_terrain_region_source_id');
        $seen[$id]=true;
        if($s['periodic_longitude']) {$rejected[]=['id'=>$id,'reason'=>'unsupported-grid'];continue;}
        try {$g=cms_position_terrain_mosaic_window($s['window'],$anchor,256,16384,true);}
        catch(InvalidArgumentException $e) {$rejected[]=['id'=>$id,'reason'=>'unsupported-grid'];continue;}
        try {$r=cms_position_terrain_region_rect($w,$g,$id);}
        catch(InvalidArgumentException $e) {$rejected[]=['id'=>$id,'reason'=>'misaligned'];continue;}
        if($r===null) {$rejected[]=['id'=>$id,'reason'=>'outside-region'];continue;}
        $rects[]=$r;
    }
    usort($rects,static fn($a,$b)=>strcmp($a['id'],$b['id']));
    usort($rejected,static fn($a,$b)=>strcmp($a['id'],$b['id']));
    $windows=[];
    // Adjacent windows share exactly one node column or row. All origins
    // are derived from the same region lattice, not accumulated rounding.
    for($j=0;$j<$wy;++$j) for($i=0;$i<$wx;++$i) {
        $x=$i*($wc-1);$y=$j*($wr-1);
        $nx=min($wc,$w['nx']-$x);$ny=min($wr,$w['ny']-$y);
        $parts=cms_position_terrain_region_clip($rects,$x,$y,$nx,$ny);
        $n=cms_position_terrain_region_coverage($parts,$ny);
        $nodes=array_sum(array_column($parts,'source_nodes'));
        $windows[]=['index'=>count($windows),'row'=>$y,'column'=>$x,
            'window'=>['latitude_south'=>cms_position_geodesy_text($w['south']+$y*$w['dy']),
                'longitude_west'=>cms_position_geodesy_text(cms_position_geodesy_angle($w['west']+$x*$w['dx'])),
                'latitude_step'=>cms_position_geodesy_text($w['dy']),'longitude_step'=>cms_position_geodesy_text($w['dx']),
                'rows'=>$ny,'columns'=>$nx],
            'sources'=>array_column($parts,'id'),'total_nodes'=>$nx*$ny,'footprint_nodes'=>$n,
            'source_nodes'=>$nodes,'state'=>cms_position_terrain_region_state($n,$nx*$ny),
            'within_node_budget'=>$nodes<=131072];
    }
    $total=$w['nx']*$w['ny'];
    $covered=cms_position_terrain_region_coverage(cms_position_terrain_region_clip($rects,0,0,$w['nx'],$w['ny']),$w['ny']);
    return ['algorithm'=>'aligned-regional-footprint-plan-v1','state'=>cms_position_terrain_region_state($covered,$total),
        'total_nodes'=>$total,'footprint_nodes'=>$covered,'windows'=>$windows,'rejected'=>$rejected];
}
