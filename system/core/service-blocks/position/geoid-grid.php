<?php
// SPDX-License-Identifier: MIT
// One bounded regular geographic point-grid kernel for scalar heights.
// No implicit download, extrapolation or vertical datum transformation.
function cms_position_geodesy_regular_grid(array $g,float $limit,string $kind,?float $minimum=null): array {
    $south=cms_position_geodesy_number($g['latitude_south'],90.0);
    $west=cms_position_geodesy_angle(cms_position_geodesy_number($g['longitude_west'],180.0));
    $dy=cms_position_geodesy_number($g['latitude_step'],180.0);
    $dx=cms_position_geodesy_number($g['longitude_step'],360.0);
    $rows=$g['values_m'];$ny=count($rows);$nx=count($rows[0]??[]);
    if($dx<1e-9||$dy<1e-9||$nx<2||$ny<2||$nx>256||$ny>256||$nx*$ny>16384||
        $south+$dy*($ny-1)>90.0+1e-10) throw new InvalidArgumentException('position_'.$kind.'_grid');
    $periodic=$g['periodic_longitude'];$span=$dx*($periodic?$nx:$nx-1);
    if($periodic?abs($span-360.0)>1e-9:($span>=360.0)) throw new InvalidArgumentException('position_'.$kind.'_longitude_span');
    $values=[];
    foreach($rows as $j=>$row) {
        if(count($row)!==$nx) throw new InvalidArgumentException('position_'.$kind.'_grid');
        $line=array_map(static fn($v)=>$v===null?null:cms_position_geodesy_number($v,$limit),$row);
        if($minimum!==null) foreach($line as $v) if($v!==null&&$v<$minimum)
            throw new InvalidArgumentException('position_'.$kind.'_height_range');
        if(abs(abs($south+$j*$dy)-90.0)<=1e-10) {
            // Longitude has no distinct physical meaning at an exact pole.
            foreach($line as $v) if($v!==$line[0]) throw new InvalidArgumentException('position_'.$kind.'_pole');
        }
        $values[]=$line;
    }
    return compact('south','west','dx','dy','nx','ny','periodic','span','values');
}
function cms_position_geodesy_regular_grid_sample(array $g,float $lat,float $lon): array {
    $fy=($lat-$g['south'])/$g['dy'];$top=$g['ny']-1;
    if($fy< -1e-10||$fy>$top+1e-10) return ['outside',null];
    $fy=max(0.0,min((float)$top,$fy));
    // Snap only numerical residue at exact grid nodes. A zero-weight no-data
    // corner must not invalidate an otherwise available sample.
    if(abs($fy-round($fy))<1e-10) $fy=round($fy);
    if(abs($lat)===90.0) {
        $v=$g['values'][(int)$fy][0];return [$v===null?'nodata':'ok',$v];
    }
    $d=$lon-$g['west'];if($d<0) $d+=360.0;
    $fx=$d/$g['dx'];
    if(!$g['periodic']&&$fx>$g['nx']-1+1e-10) return ['outside',null];
    if(abs($fx-round($fx))<1e-10) $fx=round($fx);
    if($g['periodic']&&$fx>=$g['nx']) $fx=0.0;
    if(!$g['periodic']) $fx=min((float)($g['nx']-1),$fx);
    return cms_position_geodesy_regular_grid_interpolate($g,$fx,$fy);
}
// The caller has validated/clamped the fractional grid indices.
function cms_position_geodesy_regular_grid_interpolate(array $g,float $fx,float $fy): array {
    $i=min($g['nx']-1,(int)floor($fx));$j=min($g['ny']-1,(int)floor($fy));
    $i1=$g['periodic']?($i+1)%$g['nx']:min($g['nx']-1,$i+1);$j1=min($g['ny']-1,$j+1);
    $x=$fx-$i;$y=$fy-$j;$n=0.0;
    foreach([[$j,$i,(1-$x)*(1-$y)],[$j,$i1,$x*(1-$y)],[$j1,$i,(1-$x)*$y],[$j1,$i1,$x*$y]] as [$r,$c,$w]) {
        if($w==0.0) continue;
        $v=$g['values'][$r][$c];if($v===null) return ['nodata',null];
        $n+=$w*$v;
    }
    return ['ok',$n];
}
function cms_position_geodesy_geoid_prepare(array $in): array {
    $reference=[];
    foreach(['model_id','revision','horizontal_frame','vertical_datum'] as $key)
        $reference[$key]=cms_position_geodesy_id($in[$key]);
    $tide=$in['tide_system'];
    if(!in_array($tide,['tide_free','zero_tide','mean_tide'],true)) throw new InvalidArgumentException('position_geoid_tide');
    $reference['tide_system']=$tide;
    return [$reference,cms_position_geodesy_regular_grid($in['grid'],1000.0,'geoid')];
}
function cms_position_geodesy_geoid_heights(array $in): array {
    $mode=$in['direction'];
    if(!in_array($mode,['sample','to_orthometric','to_ellipsoidal'],true)) throw new InvalidArgumentException('position_height_direction');
    [$reference,$g]=cms_position_geodesy_geoid_prepare($in);
    if(!$in['points']||count($in['points'])>512) throw new InvalidArgumentException('position_geoid_batch');
    $samples=[];
    foreach($in['points'] as $p) {
        [$lat,$lon]=cms_position_geodesy_latlon($p);$h=$p['height_m'];
        if(($mode==='sample')!==($h===null)) throw new InvalidArgumentException('position_height_input');
        if($h!==null) $h=cms_position_geodesy_number($h,1e6);
        [$state,$n]=cms_position_geodesy_regular_grid_sample($g,$lat,$lon);
        $row=['state'=>$state,'undulation_m'=>null,'ellipsoidal_m'=>null,'orthometric_m'=>null];
        if($state==='ok') {
            $row['undulation_m']=cms_position_geodesy_text($n);
            if($mode==='to_orthometric') {
                $row['ellipsoidal_m']=cms_position_geodesy_text($h);$row['orthometric_m']=cms_position_geodesy_text($h-$n);
            } elseif($mode==='to_ellipsoidal') {
                $row['orthometric_m']=cms_position_geodesy_text($h);$row['ellipsoidal_m']=cms_position_geodesy_text($h+$n);
            }
        }
        $samples[]=$row;
    }
    return $reference+['samples'=>$samples];
}
