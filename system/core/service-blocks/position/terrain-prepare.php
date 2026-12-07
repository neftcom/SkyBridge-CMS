<?php
// SPDX-License-Identifier: MIT

// Convert an explicitly reviewed orthometric terrain grid into the same
// WGS84 ellipsoidal height domain used by the radial horizon solver.
// Input digests identify declared source bytes, not verified authenticity.
function cms_position_terrain_normalize(array $in): array {
    [$reference,$terrain]=cms_position_terrain_prepare($in['terrain']);
    [$geoidReference,$geoid]=cms_position_geodesy_geoid_prepare($in['geoid']);
    if($reference['vertical_reference']!=='orthometric'||
        $reference['vertical_datum']!==$geoidReference['vertical_datum']||
        !in_array($geoidReference['horizontal_frame'],['WGS84','EPSG:4326','EPSG:4979'],true)||
        $in['terrain_tide_system']!==$geoidReference['tide_system'])
        throw new InvalidArgumentException('position_terrain_geoid_reference');
    if(!preg_match('/^[a-f0-9]{64}$/D',$in['geoid_source_sha256']))
        throw new InvalidArgumentException('position_terrain_geoid_digest');
    // Reduce longitude once per column; at a geographic pole all
    // columns identify the same physical point. Preserve no-data.
    $longitudes=[];
    for($i=0;$i<$terrain['nx'];++$i)
        $longitudes[]=cms_position_geodesy_angle($terrain['west']+$i*$terrain['dx']);
    $values=[];$counts=['converted'=>0,'terrain_nodata'=>0,'geoid_nodata'=>0,'geoid_outside'=>0,'height_outside'=>0];
    foreach($terrain['values'] as $j=>$row) {
        $lat=$terrain['south']+$j*$terrain['dy'];
        if(abs(abs($lat)-90.0)<=1e-10) $lat=$lat<0.0?-90.0:90.0;
        $line=[];
        foreach($row as $i=>$height) {
            $value=null;
            if($height===null) ++$counts['terrain_nodata'];
            else {
                [$state,$n]=cms_position_geodesy_regular_grid_sample($geoid,$lat,$longitudes[$i]);
                if($state==='outside') ++$counts['geoid_outside'];
                elseif($state==='nodata') ++$counts['geoid_nodata'];
                else {
                    $h=$height+$n;
                    if($h< -10000.0||$h>12000.0) ++$counts['height_outside'];
                    else {$value=cms_position_geodesy_text($h);++$counts['converted'];}
                }
            }
            $line[]=$value;
        }
        $values[]=$line;
    }
    $grid=$in['terrain']['grid'];$grid['values_m']=$values;
    // A prepared tile identity derives from the exact normalized input
    // values and provenance, not from a guessed aggregate error.
    $encoding=JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES;
    $inputHash=hash('sha256',json_encode([$reference,$terrain,$geoidReference,$geoid,
        $in['geoid_source_sha256']],$encoding));
    $tile=$reference;
    $tile['revision']='normalized-sha256:'.$inputHash;
    $tile['vertical_reference']='ellipsoidal';$tile['vertical_datum']='WGS84-ellipsoid';
    // No geoid uncertainty model is supplied. Do not retain the old
    // terrain-only accuracy as if it were the transformed accuracy.
    $tile['vertical_accuracy_m']=null;$tile['grid']=$grid;
    cms_position_terrain_prepare($tile);
    $total=$terrain['nx']*$terrain['ny'];
    return ['algorithm'=>'orthometric-plus-reviewed-geoid-point-grid-v1',
        'coverage'=>'sampled-vertical-normalization-only','state'=>$counts['converted']===0?'unavailable':
            ($counts['converted']===$total?'complete':'partial'),
        'source_terrain'=>$reference,'geoid_reference'=>$geoidReference,
        'geoid_source_sha256'=>$in['geoid_source_sha256'],'input_sha256'=>$inputHash,
        'normalized_tile_sha256'=>hash('sha256',json_encode($tile,$encoding)),
        'total_nodes'=>$total,'counts'=>$counts,'terrain'=>$tile];
}

// Join aligned point grids without resampling. An optional explicit window
// lets the same regional inventory supply small independent output grids.
// Longitudes are unwrapped only for indexing, never for a new projection.
function cms_position_terrain_mosaic_window(array $w,float $anchor,int $maxAxis=256,int $maxNodes=16384,bool $allowPolar=false): array {
    $nx=$w['columns'];$ny=$w['rows'];
    $dx=cms_position_geodesy_number($w['longitude_step'],360.0);
    $dy=cms_position_geodesy_number($w['latitude_step'],180.0);
    $south=cms_position_geodesy_number($w['latitude_south'],90.0);
    $west=$anchor+cms_position_geodesy_angle(cms_position_geodesy_number($w['longitude_west'],180.0)-$anchor);
    // A regional nonpolar window has exactly one longitude branch.
    if($nx<2||$ny<2||$nx>$maxAxis||$ny>$maxAxis||$nx*$ny>$maxNodes||
        $dx<1e-9||$dy<1e-9||($nx-1)*$dx>=180.0||
        ($allowPolar?($south+($ny-1)*$dy>90.0+1e-10):($south<=-90.0||$south+($ny-1)*$dy>=90.0)))
        throw new InvalidArgumentException('position_terrain_mosaic_window');
    return compact('nx','ny','dx','dy','south','west');
}
function cms_position_terrain_mosaic_offset(float $x,float $stepRatio,int $nodes): int {
    $i=round($x);
    // Check both ends of a tile. A tiny step mismatch must not silently
    // accumulate into an off-lattice edge. Tolerance is in grid cells.
    if(abs($x-$i)>1e-7||abs($x-$i+($nodes-1)*($stepRatio-1.0))>1e-7)
        throw new InvalidArgumentException('position_terrain_mosaic_alignment');
    return (int)$i;
}
// Relative node origin in the unique regional longitude branch. Both
// the footprint planner and the numerical mosaic use this same lattice.
function cms_position_terrain_mosaic_relative(array $w,array $g): ?array {
    $span=($g['nx']-1)*$g['dx'];
    if($span>=180.0) throw new InvalidArgumentException('position_terrain_mosaic_window_span');
    $center=$w['west']+($w['nx']-1)*$w['dx']/2;
    $left=$center+cms_position_geodesy_angle($g['west']+$span/2-$center)-$span/2;
    $x=($left-$w['west'])/$w['dx'];$y=($g['south']-$w['south'])/$w['dy'];
    if($x>$w['nx']-1+1e-7||$y>$w['ny']-1+1e-7||
        $x+$span/$w['dx']< -1e-7||$y+($g['ny']-1)*$g['dy']/$w['dy']< -1e-7) return null;
    return [$x,$y];
}
function cms_position_terrain_mosaic_fill(array &$values,int &$filled,array $g,int $i,int $j,int $nx,int $ny): void {
    // Intersect in integer index space; outside nodes are never copied.
    $x0=max(0,-$i);$x1=min($g['nx'],$nx-$i);
    $y0=max(0,-$j);$y1=min($g['ny'],$ny-$j);
    for($y=$y0;$y<$y1;++$y) for($x=$x0;$x<$x1;++$x) {
        $v=$g['values'][$y][$x];if($v===null) continue;
        $a=$j+$y;$c=$i+$x;
        if($values[$a][$c]!==null) {
            if((float)$values[$a][$c]!==$v) throw new InvalidArgumentException('position_terrain_mosaic_overlap');
        } else {++$filled;$values[$a][$c]=cms_position_geodesy_text($v);}
    }
}
function cms_position_terrain_mosaic(array $in): array {
    $tiles=$in['tiles'];$window=$in['window']??null;
    if(!$tiles||count($tiles)>($window===null?16:32))
        throw new InvalidArgumentException('position_terrain_mosaic_budget');
    $anchor=cms_position_geodesy_angle(cms_position_geodesy_number($in['anchor_longitude'],180.0));
    $parts=[];$references=[];$minX=0;$maxX=0;$minY=0;$maxY=0;$filled=0;$sourceNodes=0;
    if($window!==null) {
        $w=cms_position_terrain_mosaic_window($window,$anchor);
        ['nx'=>$nx,'ny'=>$ny,'dx'=>$dx,'dy'=>$dy,'south'=>$south,'west'=>$west]=$w;
        $values=array_fill(0,$ny,array_fill(0,$nx,null));
    }
    foreach($tiles as $tile) {
        [$r,$g]=cms_position_terrain_prepare($tile);
        if($r['vertical_reference']!=='ellipsoidal'||$g['periodic'])
            throw new InvalidArgumentException('position_terrain_mosaic_reference');
        if(($sourceNodes+=$g['nx']*$g['ny'])>($window===null?262144:131072))
            throw new InvalidArgumentException('position_terrain_mosaic_source_budget');
        if(!$references) {
            $first=$r;
            if($window===null) {
                $dx=$g['dx'];$dy=$g['dy'];$south=$g['south'];
                $west=$anchor+cms_position_geodesy_angle($g['west']-$anchor);
            }
        }
        if($r['model_id']!==$first['model_id']||$r['source_kind']!==$first['source_kind']||
            abs($g['dx']/$dx-1)>1e-10||abs($g['dy']/$dy-1)>1e-10)
            throw new InvalidArgumentException('position_terrain_mosaic_alignment');
        $references[]=$r;
        if($window!==null) {
            $relative=cms_position_terrain_mosaic_relative($w,$g);
            if($relative===null) continue;
            [$x,$y]=$relative;
        } else {
            $left=$anchor+cms_position_geodesy_angle($g['west']-$anchor);
            $x=($left-$west)/$dx;$y=($g['south']-$south)/$dy;
            if(abs($x)>256||abs($y)>256)
                throw new InvalidArgumentException('position_terrain_mosaic_alignment');
        }
        $i=cms_position_terrain_mosaic_offset($x,$g['dx']/$dx,$g['nx']);
        $j=cms_position_terrain_mosaic_offset($y,$g['dy']/$dy,$g['ny']);
        if($window!==null) {
            cms_position_terrain_mosaic_fill($values,$filled,$g,$i,$j,$nx,$ny);
        } else {
            $minX=min($minX,$i);$minY=min($minY,$j);
            $maxX=max($maxX,$i+$g['nx']);$maxY=max($maxY,$j+$g['ny']);
            $parts[]=[$i,$j,$g];
        }
    }
    if($window===null) {
        $nx=$maxX-$minX;$ny=$maxY-$minY;
        if($nx>256||$ny>256||$nx*$ny>16384||($nx-1)*$dx>=180.0)
            throw new InvalidArgumentException('position_terrain_mosaic_budget');
        $values=array_fill(0,$ny,array_fill(0,$nx,null));
        foreach($parts as [$i,$j,$g])
            cms_position_terrain_mosaic_fill($values,$filled,$g,$i-$minX,$j-$minY,$nx,$ny);
    }
    $grid=['latitude_south'=>cms_position_geodesy_text($south+$minY*$dy),
        'longitude_west'=>cms_position_geodesy_text(cms_position_geodesy_angle($west+$minX*$dx)),
        'latitude_step'=>cms_position_geodesy_text($dy),'longitude_step'=>cms_position_geodesy_text($dx),
        'periodic_longitude'=>false,'values_m'=>$values];
    // Hash the same JSON identity incrementally (one tile at a time).
    // For ordinary mosaics this preserves the original digest format.
    $flags=JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES;
    $hash=hash_init('sha256');hash_update($hash,'['.json_encode($in['anchor_longitude'],$flags).',[');
    foreach($tiles as $k=>$tile) hash_update($hash,($k===0?'':',').json_encode($tile,$flags));
    hash_update($hash,']');
    if($window!==null) hash_update($hash,','.json_encode($window,$flags));
    hash_update($hash,']');$digest=hash_final($hash);
    $terrain=array_replace($first,['revision'=>'mosaic-sha256:'.$digest,'source_sha256'=>$digest,
        'vertical_accuracy_m'=>null,'grid'=>$grid]);
    cms_position_terrain_prepare($terrain);
    return ['algorithm'=>$window===null?'aligned-ellipsoidal-point-mosaic-v1':'aligned-ellipsoidal-point-window-v1',
        'state'=>$filled===0?'unavailable':($filled===$nx*$ny?'complete':'partial'),
        'input_sha256'=>$digest,'source_tiles'=>$references,
        'total_nodes'=>$nx*$ny,'available_nodes'=>$filled,'terrain'=>$terrain];
}
