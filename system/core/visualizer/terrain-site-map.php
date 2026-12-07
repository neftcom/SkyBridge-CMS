<?php
// SPDX-License-Identifier: MIT
// Bind a reviewed site map to the SAME sampled profile, never calculate
// another route for display. Elevation/contour layers are optional.
require_once dirname(__DIR__).'/geodata-site-map.php';
require_once __DIR__.'/tile-preview.php';
require_once __DIR__.'/terrain-map-layers.php';
require_once __DIR__.'/browser-linked.php';

function cms_visualizer_terrain_map_request(array $post,string $mode): ?array {
    $id=$post['terrain_map_source']??'';
    $expected=$post['terrain_map_catalogue']??'';
    $relief=$post['terrain_map_relief']??'';
    $raw=$post['terrain_map_levels']??'';
    if(!is_string($id)||!is_string($expected)||!is_string($relief)||!is_string($raw)||
        !in_array($relief,['','1'],true)||strlen($raw)>512)
        throw new InvalidArgumentException('visualizer_terrain_map_request');
    if($id==='') {
        if($relief!==''||trim($raw)!=='') throw new InvalidArgumentException('Select a reviewed map first.');
        return null;
    }
    if(!in_array($mode,['route','cross'],true)||!preg_match('/^[a-f0-9]{64}$/D',$expected))
        throw new InvalidArgumentException('visualizer_terrain_map_request');
    cms_geodata_catalog_id($id);
    $levels=[];
    if(trim($raw)!=='') {
        $last=null;
        foreach(explode(',',$raw) as $v) {
            $level=cms_visualizer_number(trim($v),-12000,12000);
            if(count($levels)>=16||($last!==null&&(float)$level<=$last))
                throw new InvalidArgumentException('visualizer_terrain_map_levels');
            $levels[]=$level;$last=(float)$level;
        }
    }
    return ['id'=>$id,'catalogue_sha256'=>$expected,'relief'=>$relief==='1','levels_m'=>$levels];
}
function cms_visualizer_terrain_map_inside(PDO $db,array $selection,array $tile,array $reference,array $samples,
    array $profile,int $now): array {
    $chosen=cms_geodata_site_map_select_inside($db,$selection['id'],$selection['catalogue_sha256'],$now);
    $context=CmsCoreApiContext::session($db);$review=$chosen['review'];
    $base=cms_geodata_tile_map_from_plan($chosen['plan'],'cms_geodata_site_tile_read');
    $frame=cms_geodata_overlay_project($review,$samples,$context);
    if($frame['width']!==$base['map_width']||$frame['height']!==$base['map_height'])
        throw new LogicException('Raster/overlay frame mismatch.');
    $paths=cms_geodata_overlay_route($samples,$frame);
    $input=$base['input'];$overlays=[];$surface=null;
    $coverage=['outside_points'=>$paths['outside_points'],'omitted_path_segments'=>$paths['omitted'],
        'missing_cells'=>null,'drawn_faces'=>null,'omitted_faces'=>null,'degenerate_faces'=>null,'omitted_contours'=>null];
    if($selection['relief']) {
        $mesh=cms_core_api_call('block.position.terrain_mesh',['terrain'=>$tile],$context,1);
        if($mesh['reference']!==$reference) throw new LogicException('Terrain reference mismatch.');
        $surface=cms_geodata_overlay_surface($review,$mesh,$frame,cms_visualizer_terrain_elevation_bands(),'0.4',$input['title'],$context);
        $coverage['missing_cells']=$mesh['missing_cells'];$coverage['drawn_faces']=$surface['drawn'];
        $coverage['omitted_faces']=$surface['omitted'];$coverage['degenerate_faces']=$surface['degenerate'];
    }
    if($selection['levels_m']) {
        $contours=cms_core_api_call('block.position.terrain_contours',['terrain'=>$tile,'levels_m'=>$selection['levels_m']],$context,1);
        if($contours['reference']!==$reference) throw new LogicException('Terrain reference mismatch.');
        $layer=cms_geodata_overlay_contours($review,$contours,$frame,$context);
        $overlays[]=$layer['layer'];$coverage['omitted_contours']=$layer['omitted'];
    }
    array_splice($input['layers'],1,0,[...$overlays,...$paths['layers']]);
    $map=cms_visualizer_map_scene($input);$scene=$map['scene'];
    if($surface!==null) {
        array_splice($scene['layers'],1,0,[$surface['layer']]);$scene=cms_visualizer_scene($scene);
    }
    $layers=array_column($scene['layers'],'id');$pair=null;$browser=null;$links=[];
    if($profile['chart']!==null) {
        $chart=$profile['chart'];$chartScene=$chart['scene'];
        foreach($chart['links'] as $link) if(isset($paths['marker_ids'][$link['row']]))
            $links[]=['key'=>'row-'.$link['row'],'source_id'=>$link['object_id'],'target_id'=>$paths['marker_ids'][$link['row']]];
        $binding=['source_sha256'=>$chart['scene_sha256'],'target_sha256'=>hash('sha256',cms_visualizer_scene_bytes($scene)),'links'=>$links];
        $pair=cms_visualizer_browser_link_models($chartScene,array_column($chartScene['layers'],'id'),$scene,$layers,$binding);
    } else $browser=cms_visualizer_browser_model($scene,$layers);
    // Check expiry again after reading files and computing the view. A
    // cached image is never a durable authorization for future display.
    if(PHP_SAPI!=='cli'&&time()>=$chosen['valid_until']) throw new DomainException('Map source review expired.');
    return ['pair'=>$pair,'browser'=>$browser,'source'=>$chosen['id'],'catalogue_sha256'=>$chosen['catalogue_sha256'],
        'review_sha256'=>$base['review_sha256'],'frame_sha256'=>$frame['frame_sha256'],
        'attribution'=>$review['attribution'],'license'=>$review['license'],'coverage'=>$coverage+['linked_points'=>count($links)]];
}
