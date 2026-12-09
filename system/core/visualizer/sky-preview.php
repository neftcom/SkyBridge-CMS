<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/sky-projection.php';
require_once __DIR__.'/svg.php';
// Optional composition adapter over Astronomy/Position results. The
// common visualizer and SVG renderer remain usable without those blocks.
function cms_visualizer_sky_preview(array $track,?array $profile,array $options,?CmsCoreApiContext $context=null): array {
    cms_visualizer_keys($options,['title','description','size','minimum_altitude_degrees',
        'maximum_horizon_gap_degrees','cardinal_labels','series']);
    $defs=cms_core_block_api_definitions();
    $contract=$defs['block.astronomy.observer_track']['result']??null;
    if($contract===null||!cms_core_api_type($track,$contract)||$track['algorithm']!=='sampled-observer-enu-track-v1'||
        $track['coordinate_frame']!=='WGS84-geodetic-ENU'||
        !in_array($track['mode'],['geocentric','topocentric-geometric'],true))
        throw new InvalidArgumentException('visualizer_sky_track');
    if($profile!==null) {
        $op=match($profile['algorithm']??null) {
            'sampled-geodesic-ecef-enu-horizon-v1'=>'block.position.terrain_horizon',
            'sampled-aligned-regional-geodesic-ecef-enu-horizon-v1'=>'block.position.terrain_region_horizon',
            default=>''
        };
        $pc=$defs[$op]['result']??null;
        if($pc===null||!cms_core_api_type($profile,$pc)||$track['mode']!=='topocentric-geometric')
            throw new InvalidArgumentException('visualizer_sky_horizon');
    }
    $size=$options['size'];
    if(!is_int($size)||$size<320||$size>1024) throw new InvalidArgumentException('visualizer_sky_size');
    $minimum=cms_visualizer_sky_number($options['minimum_altitude_degrees'],-60,0);
    $gap=cms_visualizer_sky_number($options['maximum_horizon_gap_degrees'],0.000001,10);
    $cardinal=cms_visualizer_list($options['cardinal_labels'],4);
    if(count($cardinal)!==4) throw new InvalidArgumentException('visualizer_sky_cardinals');
    $styles=[];$seen=[];
    foreach(cms_visualizer_list($options['series'],10) as $s) {
        cms_visualizer_keys($s,['id','label','color']);
        $id=cms_visualizer_id($s['id'],$seen);$color=cms_visualizer_color($s['color']);
        if($color==='none') throw new InvalidArgumentException('visualizer_sky_color');
        $styles[$id]=['label'=>cms_plain_text($s['label'],128),'color'=>$color];
    }
    $center=$size/2;$radius=$center-30;$axis='#334155';
    $grid=[];$levels=$minimum===0.0?[0,30,60]:[$minimum,0,30,60];
    foreach($levels as $i=>$level) {
        $r=$radius*(90-$level)/(90-$minimum);
        $grid[]=['id'=>'sky-ring-'.$i,'type'=>'circle',
            'style'=>cms_visualizer_chart_style('none',$axis,$level===0?'2':'0.6'),
            'cx'=>cms_visualizer_chart_coordinate($center),'cy'=>cms_visualizer_chart_coordinate($center),
            'r'=>cms_visualizer_chart_coordinate($r)];
    }
    $labelPoints=[[$center,16],[$size-14,$center+4],[$center,$size-8],[14,$center+4]];
    foreach($cardinal as $i=>$label) $grid[]=cms_visualizer_chart_text('sky-cardinal-'.$i,
        $labelPoints[$i][0],$labelPoints[$i][1],cms_plain_text($label,16),$axis,'middle','12');
    $layers=[['id'=>'sky-grid','visible'=>true,'objects'=>$grid]];
    $horizonCount=0;
    if($profile!==null) {
        $rows=cms_visualizer_sky_horizon($profile,$track['observer'],$gap);
        $pts=cms_visualizer_sky_project($rows,$minimum,$size,$context);
        $horizonCount=count(array_filter($pts,static fn($p)=>$p['y']!==null));
        $layers[]=['id'=>'terrain-horizon','visible'=>true,
            'objects'=>cms_visualizer_line_objects($pts,'#855c35','terrain-horizon-run')];
    }
    $links=[];$omitted=0;$total=0;$seen=[];$legend=[];
    foreach(cms_visualizer_list($track['tracks'],10) as $j=>$series) {
        $id=cms_visualizer_id($series['id'],$seen);$style=$styles[$id]??throw new InvalidArgumentException('visualizer_sky_series');
        $samples=$series['samples'];$total+=count($samples);
        if(count($samples)!==$track['epochs']||$total>512) throw new InvalidArgumentException('visualizer_sky_samples');
        $last=null;$rows=[];
        foreach($samples as $row) {
            if($row['utc']<$track['start_utc']||$row['utc']>=$track['end_utc_exclusive']||
                ($last!==null&&$row['utc']<=$last)) throw new InvalidArgumentException('visualizer_sky_epoch');
            $last=$row['utc'];$rows[]=['altitude_degrees'=>$row['altitude_degrees'],'azimuth_degrees'=>$row['azimuth_degrees']];
        }
        $pts=cms_visualizer_sky_project($rows,$minimum,$size,$context);
        $objects=cms_visualizer_line_objects($pts,$style['color'],'sky-track-'.$j.'-run');
        foreach($pts as $i=>$p) {
            if($p['y']===null) {++$omitted;continue;}
            $objectId='sky-point-'.$j.'-'.$i;
            $objects[]=cms_visualizer_chart_dot($objectId,(float)$p['x'],(float)$p['y'],$style['color']);
            $links[]=['body'=>$id,'utc'=>$samples[$i]['utc'],'object_id'=>$objectId,
                'altitude_degrees'=>$samples[$i]['altitude_degrees'],'azimuth_degrees'=>$samples[$i]['azimuth_degrees']];
        }
        $layers[]=['id'=>'sky-track-'.$j,'visible'=>true,'objects'=>$objects];
        $legend[]=cms_visualizer_chart_dot('sky-key-'.$j,$size+10,20+$j*22,$style['color']);
        $legend[]=cms_visualizer_chart_text('sky-label-'.$j,$size+20,24+$j*22,$style['label'],$axis,'start','12');
    }
    if(count($styles)!==count($seen)) throw new InvalidArgumentException('visualizer_sky_series');
    $layers[]=['id'=>'sky-legend','visible'=>true,'objects'=>$legend];
    $scene=cms_visualizer_scene(['format'=>1,'title'=>$options['title'],'description'=>$options['description'],
        'width'=>$size+240,'height'=>$size,'layers'=>$layers]);
    return ['scene'=>$scene,'scene_sha256'=>hash('sha256',cms_visualizer_scene_bytes($scene)),
        'projection'=>'azimuthal-equidistant-zenith-v1','mode'=>$track['mode'],'observer'=>$track['observer'],
        'engine'=>$track['engine'],'terrain_reference'=>$profile['reference']??null,'terrain_state'=>$profile['state']??null,
        'horizon_points_drawn'=>$horizonCount,'body_points_omitted'=>$omitted,'links'=>$links];
}
