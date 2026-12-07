<?php
// SPDX-License-Identifier: MIT
// Web Mercator XYZ selection via the existing EPSG:3857 projection.
function cms_position_tile_y(float $lat,int $n): float {
    [$a,$e,$min,$max]=cms_position_geodesy_projection_spec('EPSG:3857');
    if($lat<$min||$lat>$max) throw new InvalidArgumentException('position_web_tile_latitude');
    $y=cms_position_geodesy_mercator_y(deg2rad($lat),$a,$e);
    return max(0.0,min((float)$n,($a*M_PI-$y)/(2*$a*M_PI)*$n));
}
function cms_position_web_map_window(array $in): array {
    $z=$in['zoom'];
    if(!is_int($z)||$z<0||$z>22) throw new InvalidArgumentException('position_web_tile_zoom');
    $n=1<<$z;
    $south=cms_position_geodesy_number($in['south'],90.0);$north=cms_position_geodesy_number($in['north'],90.0);
    // Preserve +180 as the east boundary instead of normalizing it to -180.
    $west=cms_position_geodesy_number($in['west'],180.0);$east=cms_position_geodesy_number($in['east'],180.0);
    if($south>=$north||$west===$east||$west===180.0||$east===-180.0)
        throw new InvalidArgumentException('position_web_tile_extent');
    $wrap=$west>$east;
    $x0=($west+180.0)/360.0*$n;$x1=($east+180.0)/360.0*$n+($wrap?$n:0);
    $y0=cms_position_tile_y($north,$n);$y1=cms_position_tile_y($south,$n);
    $snap=static fn(float $v):float=>abs($v-round($v))<=1e-10?round($v):$v;
    [$x0,$x1,$y0,$y1]=array_map($snap,[$x0,$x1,$y0,$y1]);
    if($x0>=$x1||$y0>=$y1) throw new InvalidArgumentException('position_web_tile_extent');
    $xa=(int)floor($x0);$xb=(int)ceil($x1)-1;
    $ya=(int)floor($y0);$yb=(int)ceil($y1)-1;
    if(($xb-$xa+1)*($yb-$ya+1)>64) throw new InvalidArgumentException('position_web_tile_budget');
    return compact('z','n','wrap','xa','xb','ya','yb','x0','x1');
}
function cms_position_web_map_tiles(array $in): array {
    $window=cms_position_web_map_window($in);
    ['z'=>$z,'n'=>$n,'wrap'=>$wrap,'xa'=>$xa,'xb'=>$xb,'ya'=>$ya,'yb'=>$yb]=$window;
    $tiles=[];
    // Wrapped coarse windows can place the same physical tile twice.
    for($y=$ya;$y<=$yb;++$y) for($x=$xa;$x<=$xb;++$x)
        $tiles[]=['x'=>$x%$n,'y'=>$y,'column'=>$x-$xa,'row'=>$y-$ya];
    return ['crs'=>'EPSG:3857','scheme'=>'xyz','zoom'=>$z,'crosses_antimeridian'=>$wrap,'tiles'=>$tiles];
}

// One common geographic-to-tile frame for raster, vector and terrain views.
// Pick the longitude representative nearest the requested extent centre;
// ties choose the lower x. Whole-tile padding is included in the viewport.
function cms_position_web_map_project_points(array $in): array {
    $f=cms_position_web_map_window($in['extent']);$p=$in['tile_pixels'];
    if(!in_array($p,[256,512],true)||count($in['points'])>4096)
        throw new InvalidArgumentException('position_web_map_points_budget');
    ['z'=>$z,'n'=>$n,'xa'=>$xa,'xb'=>$xb,'ya'=>$ya,'yb'=>$yb,'x0'=>$x0,'x1'=>$x1]=$f;
    $w=($xb-$xa+1)*$p;$h=($yb-$ya+1)*$p;$center=$x0+($x1-$x0)/2;
    $hash=hash('sha256',json_encode([$z,$xa,$xb,$ya,$yb,$p,cms_position_geodesy_text($center)],JSON_THROW_ON_ERROR));
    [,, $min,$max]=cms_position_geodesy_projection_spec('EPSG:3857');
    $points=[];
    foreach($in['points'] as $point) {
        $lat=cms_position_geodesy_number($point['latitude'],90.0);
        // Existing regional meshes/contours carry explicitly unwrapped longitudes.
        $lon=cms_position_geodesy_angle(cms_position_geodesy_number($point['longitude'],540.0));
        if($lat<$min||$lat>$max) {$points[]=['state'=>'projection-domain','x'=>null,'y'=>null];continue;}
        $x=($lon+180.0)/360.0*$n;
        $x+=$n*ceil(($center-$x)/$n-0.5);
        $x=($x-$xa)*$p;$y=(cms_position_tile_y($lat,$n)-$ya)*$p;
        if($x< -1e-7||$x>$w+1e-7||$y< -1e-7||$y>$h+1e-7) {
            $points[]=['state'=>'outside','x'=>null,'y'=>null];continue;
        }
        $points[]=['state'=>'ok','x'=>cms_position_geodesy_text(max(0.0,min((float)$w,$x))),
            'y'=>cms_position_geodesy_text(max(0.0,min((float)$h,$y)))];
    }
    return ['crs'=>'EPSG:3857','frame_sha256'=>$hash,'width'=>$w,'height'=>$h,'world_pixels'=>$n*$p,'points'=>$points];
}
