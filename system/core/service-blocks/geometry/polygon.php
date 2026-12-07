<?php
// SPDX-License-Identifier: MIT

// Planar polygon topology and directed slab clipping. Units are supplied
// by the caller; no geographic, projection or rendering policy here.
// Predicates use a scale-relative boundary band, not exact arithmetic.
function cms_geometry_polygon_eps(array $rings): float {
    $xs=[];$ys=[];
    foreach($rings as $ring) foreach($ring as $p) {$xs[]=$p[0];$ys[]=$p[1];}
    $span=max(max($xs)-min($xs),max($ys)-min($ys));
    $mag=max(abs(min($xs)),abs(max($xs)),abs(min($ys)),abs(max($ys)));
    if($span==0.0) throw new InvalidArgumentException('geometry_polygon_degenerate');
    return max(1e-110,$span*1e-12,$mag*PHP_FLOAT_EPSILON*32);
}
function cms_geometry_polygon_turn(array $a,array $b,array $p,float $eps): int {
    $u=cms_geometry_subtract($b,$a);$len=cms_geometry_norm($u);
    if($len<=$eps) throw new InvalidArgumentException('geometry_polygon_short_edge');
    $d=cms_geometry_det2(cms_geometry_scale($u,1/$len),cms_geometry_subtract($p,$a));
    return $d>$eps?1:($d<-$eps?-1:0);
}
function cms_geometry_polygon_box(array $a,array $b,array $p,float $eps): bool {
    return $p[0]>=min($a[0],$b[0])-$eps&&$p[0]<=max($a[0],$b[0])+$eps&&
        $p[1]>=min($a[1],$b[1])-$eps&&$p[1]<=max($a[1],$b[1])+$eps;
}
function cms_geometry_polygon_edges_touch(array $a,array $b,array $c,array $d,float $eps): bool {
    if(max(min($a[0],$b[0]),min($c[0],$d[0]))>min(max($a[0],$b[0]),max($c[0],$d[0]))+$eps||
        max(min($a[1],$b[1]),min($c[1],$d[1]))>min(max($a[1],$b[1]),max($c[1],$d[1]))+$eps) return false;
    $s=cms_geometry_polygon_turn($a,$b,$c,$eps);$t=cms_geometry_polygon_turn($a,$b,$d,$eps);
    $u=cms_geometry_polygon_turn($c,$d,$a,$eps);$v=cms_geometry_polygon_turn($c,$d,$b,$eps);
    return ($s*$t<0&&$u*$v<0)||($s===0&&cms_geometry_polygon_box($a,$b,$c,$eps))||
        ($t===0&&cms_geometry_polygon_box($a,$b,$d,$eps))||($u===0&&cms_geometry_polygon_box($c,$d,$a,$eps))||
        ($v===0&&cms_geometry_polygon_box($c,$d,$b,$eps));
}
function cms_geometry_polygon_orientation(array $ring,float $eps): string {
    $o=$ring[0];$sum=0.0;$span=0.0;
    for($i=1;$i<count($ring);++$i) $span=max($span,cms_geometry_norm(cms_geometry_subtract($ring[$i],$o)));
    if($span<=$eps) throw new InvalidArgumentException('geometry_polygon_degenerate');
    for($i=1;$i+1<count($ring);++$i) {
        $a=cms_geometry_scale(cms_geometry_subtract($ring[$i],$o),1/$span);
        $b=cms_geometry_scale(cms_geometry_subtract($ring[$i+1],$o),1/$span);
        $sum+=cms_geometry_det2($a,$b);
    }
    if(abs($sum)<=8*$eps/$span) throw new InvalidArgumentException('geometry_polygon_degenerate_area');
    return $sum>0?'ccw':'cw';
}
function cms_geometry_polygon_ring_state(array $ring,array $p,float $eps): string {
    $inside=false;$n=count($ring);
    for($i=0;$i<$n;++$i) {
        $a=$ring[$i];$b=$ring[($i+1)%$n];
        $s=cms_geometry_polygon_turn($a,$b,$p,$eps);
        if($s===0&&cms_geometry_polygon_box($a,$b,$p,$eps)) return 'boundary';
        if(($a[1]>$p[1])!==($b[1]>$p[1])) {
            // Half-open winding parity. The side test avoids division by
            // an almost horizontal edge.
            if(($b[1]>$a[1]&&$s>0)||($b[1]<$a[1]&&$s<0)) $inside=!$inside;
            elseif($s===0) return 'boundary';
        }
    }
    return $inside?'inside':'outside';
}
function cms_geometry_polygon_rings_touch(array $a,array $b,float $eps): bool {
    for($i=0;$i<count($a);++$i) for($j=0;$j<count($b);++$j)
        if(cms_geometry_polygon_edges_touch($a[$i],$a[($i+1)%count($a)],$b[$j],$b[($j+1)%count($b)],$eps)) return true;
    return false;
}
function cms_geometry_polygon_validate(array $rings,float $eps): array {
    $orient=[];
    foreach($rings as $ring) {
        $n=count($ring);if($n<3) throw new InvalidArgumentException('geometry_polygon_ring_size');
        for($i=0;$i<$n;++$i) {
            $a=$ring[$i];$b=$ring[($i+1)%$n];$c=$ring[($i+2)%$n];
            $u=cms_geometry_subtract($b,$a);$v=cms_geometry_subtract($c,$b);
            if(cms_geometry_norm($u)<=$eps||cms_geometry_norm($v)<=$eps) throw new InvalidArgumentException('geometry_polygon_short_edge');
            if(cms_geometry_polygon_turn($a,$b,$c,$eps)===0&&cms_geometry_dot($u,$v)<=0)
                throw new InvalidArgumentException('geometry_polygon_backtrack');
            for($j=$i+2;$j<$n;++$j) {
                if($i===0&&$j===$n-1) continue;
                if(cms_geometry_polygon_edges_touch($a,$b,$ring[$j],$ring[($j+1)%$n],$eps))
                    throw new InvalidArgumentException('geometry_polygon_self_intersection');
            }
        }
        $orient[]=cms_geometry_polygon_orientation($ring,$eps);
    }
    // First ring is shell; all subsequent rings are holes. No touching,
    // crossing, nested holes or holes outside the shell.
    for($i=1;$i<count($rings);++$i) {
        if(cms_geometry_polygon_ring_state($rings[0],$rings[$i][0],$eps)!=='inside'||
            cms_geometry_polygon_rings_touch($rings[0],$rings[$i],$eps)) throw new InvalidArgumentException('geometry_polygon_hole');
        for($j=1;$j<$i;++$j)
            if(cms_geometry_polygon_rings_touch($rings[$i],$rings[$j],$eps)||
                cms_geometry_polygon_ring_state($rings[$i],$rings[$j][0],$eps)!=='outside'||
                cms_geometry_polygon_ring_state($rings[$j],$rings[$i][0],$eps)!=='outside')
                throw new InvalidArgumentException('geometry_polygon_holes_overlap');
    }
    return $orient;
}
function cms_geometry_polygon_input(array $raw): array {
    if(!$raw||count($raw)>16) throw new InvalidArgumentException('geometry_polygon_size');
    $rings=[];$n=0;
    foreach($raw as $ring) {
        if(count($ring)<3||count($ring)>257) throw new InvalidArgumentException('geometry_polygon_size');
        $ring=array_map(static fn($v)=>cms_geometry_vector($v,2),$ring);
        if($ring[0]===$ring[count($ring)-1]) array_pop($ring);
        $n+=count($ring);if(count($ring)<3||$n>256) throw new InvalidArgumentException('geometry_polygon_size');
        $rings[]=$ring;
    }
    $eps=cms_geometry_polygon_eps($rings);
    return [$rings,$eps,cms_geometry_polygon_validate($rings,$eps)];
}
function cms_geometry_polygon_state(array $rings,array $p,float $eps): string {
    $s=cms_geometry_polygon_ring_state($rings[0],$p,$eps);
    if($s!=='inside') return $s;
    for($i=1;$i<count($rings);++$i) {
        $s=cms_geometry_polygon_ring_state($rings[$i],$p,$eps);
        if($s==='boundary') return $s;
        if($s==='inside') return 'outside';
    }
    return 'inside';
}
function cms_geometry_polygon_topology(array $in): array {
    [$rings,$eps,$orient]=cms_geometry_polygon_input($in['rings']);
    if(count($in['points'])>512) throw new InvalidArgumentException('geometry_polygon_query_size');
    return ['orientations'=>$orient,'classifications'=>array_map(
        static fn($p)=>cms_geometry_polygon_state($rings,cms_geometry_vector($p,2),$eps),$in['points'])];
}
function cms_geometry_polygon_clip_edge(array $a,array $b,float $lo,float $hi): ?array {
    if($a[0]===$b[0]) {
        if($a[0]<$lo||$a[0]>$hi) return null;
        // Interior lies left of directed boundary. Coincident edges
        // pointing out of the retained slab have no retained area.
        if(($a[0]===$lo&&$b[1]>$a[1])||($a[0]===$hi&&$b[1]<$a[1])) return null;
        return [$a,$b];
    }
    if(max($a[0],$b[0])<$lo||min($a[0],$b[0])>$hi) return null;
    $at=static fn(float $x):array=>[$x,$a[1]+($b[1]-$a[1])*(($x-$a[0])/($b[0]-$a[0]))];
    $start=$a[0]<$lo?$at($lo):($a[0]>$hi?$at($hi):$a);
    $end=$b[0]<$lo?$at($lo):($b[0]>$hi?$at($hi):$b);
    // Return the identical original vertex at a zero-length tangent.
    if($a[0]<$lo&&$b[0]===$lo||$a[0]>$hi&&$b[0]===$hi) $start=$b;
    if($b[0]<$lo&&$a[0]===$lo||$b[0]>$hi&&$a[0]===$hi) $end=$a;
    return [$start,$end];
}
function cms_geometry_polygon_node(array $p): string {
    return implode(',',cms_geometry_vector_text($p));
}
function cms_geometry_polygon_clip_slab(array $in): array {
    [$rings,$eps,$orient]=cms_geometry_polygon_input($in['rings']);
    $lo=cms_geometry_spatial_number($in['min_x']);$hi=cms_geometry_spatial_number($in['max_x']);
    if($hi-$lo<=$eps) throw new InvalidArgumentException('geometry_polygon_slab');
    $nodes=[];$next=[];$prev=[];
    $add=static function(array $a,array $b)use(&$nodes,&$next,&$prev,$eps):void {
        if($a===$b) return;
        if(cms_geometry_norm(cms_geometry_subtract($b,$a))<=$eps) throw new DomainException('geometry_polygon_clip_conditioning');
        $x=cms_geometry_polygon_node($a);$y=cms_geometry_polygon_node($b);
        if(isset($next[$x])||isset($prev[$y])) throw new DomainException('geometry_polygon_clip_branch');
        $nodes[$x]=$a;$nodes[$y]=$b;$next[$x]=$y;$prev[$y]=$x;
    };
    foreach($rings as $i=>$ring) {
        if($orient[$i]!==($i===0?'ccw':'cw')) $ring=array_reverse($ring);
        foreach($ring as $p) foreach([$lo,$hi] as $x)
            if($p[0]!==$x&&abs($p[0]-$x)<=$eps) throw new DomainException('geometry_polygon_clip_conditioning');
        for($j=0;$j<count($ring);++$j) {
            $edge=cms_geometry_polygon_clip_edge($ring[$j],$ring[($j+1)%count($ring)],$lo,$hi);
            if($edge!==null) $add($edge[0],$edge[1]);
        }
    }
    // Close cut chains along the slab boundaries in interior-left order.
    foreach([$lo,$hi] as $side=>$x) {
        $ends=[];
        foreach($nodes as $id=>$p) if($p[0]===$x&&(isset($next[$id])!==isset($prev[$id]))) $ends[]=$id;
        usort($ends,static fn($a,$b)=>($side===0?-1:1)*($nodes[$a][1]<=>$nodes[$b][1]));
        if(count($ends)%2) throw new DomainException('geometry_polygon_clip_open');
        for($i=0;$i<count($ends);$i+=2) {
            [$a,$b]=[$ends[$i],$ends[$i+1]];
            if(!isset($prev[$a])||isset($next[$a])||!isset($next[$b])||isset($prev[$b]))
                throw new DomainException('geometry_polygon_clip_orientation');
            $add($nodes[$a],$nodes[$b]);
        }
    }
    $seen=[];$shells=[];$holes=[];
    foreach($nodes as $id=>$p) {
        if(isset($seen[$id])) continue;
        $ring=[];$v=$id;
        do {
            if(isset($seen[$v])||!isset($next[$v],$prev[$v])) throw new DomainException('geometry_polygon_clip_open');
            $seen[$v]=true;$ring[]=$nodes[$v];$v=$next[$v];
        } while($v!==$id);
        if(count($ring)<3) throw new DomainException('geometry_polygon_clip_degenerate');
        if(cms_geometry_polygon_orientation($ring,$eps)==='ccw') $shells[]=[$ring];else $holes[]=$ring;
    }
    foreach($holes as $ring) {
        $owners=[];
        foreach($shells as $i=>$poly) if(cms_geometry_polygon_ring_state($poly[0],$ring[0],$eps)==='inside') $owners[]=$i;
        if(count($owners)!==1) throw new DomainException('geometry_polygon_clip_hole');
        $shells[$owners[0]][]=$ring;
    }
    // Validate the result too. A cut through an unresolved touching
    // vertex or a numerically degenerate component fails explicitly.
    foreach($shells as $i=>$poly) {
        cms_geometry_polygon_validate($poly,$eps);
        for($j=0;$j<$i;++$j) {
            if(cms_geometry_polygon_rings_touch($poly[0],$shells[$j][0],$eps)||
                cms_geometry_polygon_ring_state($poly[0],$shells[$j][0][0],$eps)!=='outside'||
                cms_geometry_polygon_ring_state($shells[$j][0],$poly[0][0],$eps)!=='outside')
                throw new DomainException('geometry_polygon_clip_components');
        }
    }
    return ['polygons'=>array_map(static fn($poly)=>array_map(
        static fn($ring)=>array_map('cms_geometry_vector_text',$ring),$poly),$shells)];
}
