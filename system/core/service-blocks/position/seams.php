<?php
// SPDX-License-Identifier: MIT
// Geographic polyline seam cutting in longitude/latitude coordinates.
// This is linear interpolation of caller-supplied sampled paths, not a
// geodesic intersection or a polygon topology solver.
function cms_position_geodesy_split_antimeridian(array $in,?string $ellipsoid=null): array {
    $m=$ellipsoid===null?null:cms_position_geodesy_ellipsoid($ellipsoid);
    $points=$in['points'];if(count($points)<2||count($points)>($m===null?2048:256)) throw new InvalidArgumentException('position_line_size');
    $raw=[];
    foreach($points as $p) {
        [$lat,$lon]=cms_position_geodesy_latlon($p);
        if(abs($lat)===90.0) throw new InvalidArgumentException('position_line_pole');
        $q=[$lon,$lat];
        if(!$raw||$raw[count($raw)-1]!==$q) $raw[]=$q;
    }
    if(count($raw)<2) throw new InvalidArgumentException('position_line_size');
    $parts=[];
    $emit=static function(array $a,array $b)use(&$parts):void {
        if($a===$b) return;
        $n=count($parts)-1;
        if($n>=0&&$parts[$n][count($parts[$n])-1]===$a) $parts[$n][]=$b;
        else $parts[]=[$a,$b];
    };
    for($i=1;$i<count($raw);++$i) {
        [$a,$y]=$raw[$i-1];[$b,$z]=$raw[$i];$d=$b-$a;
        if(abs($d)===180.0) throw new InvalidArgumentException('position_line_ambiguous');
        if($m!==null) [$dist,$az,]=cms_position_geodesy_edge($ellipsoid,$y,$a,$z,$b);
        if($d>180.0) $b-=360.0;elseif($d< -180.0) $b+=360.0;
        // A vertex already on the seam belongs to the side of this segment.
        if($a===-180.0&&$b< -180.0) {$a=180.0;$b+=360.0;}
        if($b>180.0||$b< -180.0) {
            $cut=$b>180.0?180.0:-180.0;
            $mid=$m===null?$y+($z-$y)*(($cut-$a)/($b-$a)):
                cms_position_geodesy_seam_latitude($m,$y,$az,$dist,$cut-$a);
            $emit([$a,$y],[$cut,$mid]);
            $emit([-$cut,$mid],[$raw[$i][0],$z]);
        } else {
            // Preserve the original point bits, except for a seam-side label.
            $end=abs($b)===180.0?$b:$raw[$i][0];
            $emit([$a,$y],[$end,$z]);
        }
    }
    return ['parts'=>array_map(static fn(array $part):array=>array_map(
        static fn(array $p):array=>['longitude'=>cms_position_geodesy_text($p[0]),'latitude'=>cms_position_geodesy_text($p[1])],$part),$parts)];
}
