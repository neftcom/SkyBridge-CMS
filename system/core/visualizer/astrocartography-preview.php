<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/tile-preview.php';
require_once __DIR__.'/geographic-frame.php';
// The Astronomy operation supplies physical loci and analytic seam parts.
// Reuse the Position XYZ frame and the same geographic run adapter as
// terrain maps. Do not invent missing lines from raw vertices.
function cms_visualizer_astrocartography_layers(array $review,array $maps,array $styles): array {
    $schema=cms_core_block_api_definitions()['block.astronomy.astrocartography']['result']['maps']??null;
    if($schema===null||!cms_core_api_type($maps,$schema)||count($maps)>10)
        throw new InvalidArgumentException('visualizer_astrocartography_maps');
    $by=[];$seen=[];
    foreach(cms_visualizer_list($styles,40) as $style) {
        cms_visualizer_keys($style,['body','kind','color','stroke_width']);
        $one=[];$body=cms_visualizer_id($style['body'],$one);
        if(!in_array($style['kind'],['rise','set','upper_meridian','lower_meridian'],true))
            throw new InvalidArgumentException('visualizer_astrocartography_kind');
        $key=$body.':'.$style['kind'];
        if(isset($by[$key])) throw new InvalidArgumentException('visualizer_astrocartography_style');
        $color=cms_visualizer_color($style['color']);
        if($color==='none') throw new InvalidArgumentException('visualizer_astrocartography_color');
        $by[$key]=cms_visualizer_chart_style('none',$color,cms_visualizer_number($style['stroke_width'],0.1,16));
    }
    $points=[];$entries=[];$bodySeen=[];$used=[];
    foreach($maps as $m) {
        $body=cms_visualizer_id($m['body'],$bodySeen);
        if($m['map']['coordinate_frame']!=='WGS84-geodetic'||$m['map']['seam_policy']!=='analytic-physical-seam-v1')
            throw new InvalidArgumentException('visualizer_astrocartography_frame');
        foreach($m['map']['lines'] as $line) {
            $kind=$line['kind'];$key=$body.':'.$kind;
            if(isset($used[$key])||!isset($by[$key])) throw new InvalidArgumentException('visualizer_astrocartography_style');
            $used[$key]=true;$parts=[];
            if(in_array($line['seam_state'],['exact','coincident'],true)) foreach($line['parts'] as $part) {
                if(count($part)<2||count($points)+count($part)>4096)
                    throw new InvalidArgumentException('visualizer_astrocartography_budget');
                $parts[]=['offset'=>count($points),'count'=>count($part)];
                foreach($part as $p) $points[]=$p;
            }
            $entries[]=['id'=>'astro-'.$body.'-'.$kind,'body'=>$body,'kind'=>$kind,'style'=>$by[$key],
                'parts'=>$parts,'state'=>$line['state'],'seam_state'=>$line['seam_state'],'sampling_state'=>$line['sampling_state']];
        }
    }
    if(count($used)!==count($by)||count($entries)>40) throw new InvalidArgumentException('visualizer_astrocartography_style');
    $frame=cms_geodata_overlay_project($review,$points);$layers=[];$coverage=[];
    foreach($entries as $entry) {
        $features=[];$omitted=0;
        foreach($entry['parts'] as $j=>$part) {
            $xy=array_slice($frame['points'],$part['offset'],$part['count']);
            $r=cms_geodata_overlay_path_runs($xy,$frame['world_pixels']);$omitted+=$r['omitted'];
            foreach($r['runs'] as $k=>$run)
                $features[]=['id'=>$entry['id'].'-p'.$j.'-r'.$k,'kind'=>'path','style'=>$entry['style'],'points'=>$run];
        }
        $layers[]=['id'=>$entry['id'],'role'=>'overlay','visible'=>true,'features'=>$features];
        $coverage[]=['body'=>$entry['body'],'kind'=>$entry['kind'],'source_state'=>$entry['state'],
            'seam_state'=>$entry['seam_state'],'sampling_state'=>$entry['sampling_state'],
            'source_parts'=>count($entry['parts']),'drawn_runs'=>count($features),'omitted_segments'=>$omitted];
    }
    return ['frame_sha256'=>$frame['frame_sha256'],'width'=>$frame['width'],'height'=>$frame['height'],
        'layers'=>$layers,'coverage'=>$coverage];
}
// Read only the already verified raster cache; the renderer never downloads
// or calculates celestial positions. The trusted operator passes typed data.
function cms_geodata_astrocartography_preview(array $review,string $directory,array $sample,array $styles): array {
    if(PHP_SAPI!=='cli') throw new DomainException('Operator CLI required.');
    $schema=cms_core_block_api_definitions()['block.astronomy.astrocartography']['result']??null;
    if($schema===null||!cms_core_api_type($sample,$schema))
        throw new InvalidArgumentException('visualizer_astrocartography_sample');
    $base=cms_geodata_tile_map_input($review,$directory);
    $overlay=cms_visualizer_astrocartography_layers($review,$sample['maps'],$styles);
    if($overlay['width']!==$base['map_width']||$overlay['height']!==$base['map_height'])
        throw new LogicException('Raster/overlay frame mismatch.');
    $input=$base['input'];
    array_splice($input['layers'],1,0,$overlay['layers']);
    $map=cms_visualizer_map_scene($input);
    return cms_visualizer_svg($map['scene'])+['scene'=>$map['scene'],'map_sha256'=>$map['map_sha256'],
        'frame_sha256'=>$overlay['frame_sha256'],'review_sha256'=>$base['review_sha256'],
        'engine'=>$sample['engine'],'utc'=>$sample['utc'],'equatorial_frame'=>$sample['equatorial_frame'],
        'coverage'=>$overlay['coverage']];
}
