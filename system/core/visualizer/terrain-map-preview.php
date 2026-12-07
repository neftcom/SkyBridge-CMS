<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/tile-preview.php';
require_once __DIR__.'/terrain-map-layers.php';
require_once __DIR__.'/link.php';
// Operator-only composition over reviewed inputs. Use the existing data
// operations, one neutral renderer and the common linked-chart contract.
// No provider request, DB mutation, extra store or public transport.
function cms_geodata_terrain_preview(array $review,string $directory,array $request): array {
    if(PHP_SAPI!=='cli') throw new DomainException('Operator CLI required.');
    cms_visualizer_keys($request,['terrain','waypoints','max_step_m','levels_m','bands',
        'surface_opacity','profile_title','distance_label','height_label','profile_y_bounds']);
    $base=cms_geodata_tile_map_input($review,$directory);
    $terrain=$request['terrain'];
    $jobs=['mesh'=>['operation'=>'block.position.terrain_mesh','input'=>['terrain'=>$terrain]],
        'contours'=>['operation'=>'block.position.terrain_contours','input'=>['terrain'=>$terrain,'levels_m'=>$request['levels_m']]],
        'route'=>['operation'=>'block.position.terrain_route_section','input'=>[
            'terrain'=>$terrain,'waypoints'=>$request['waypoints'],'max_step_m'=>$request['max_step_m']]]];
    $r=cms_core_api_read_jobs(['terrain-preview'=>$jobs]);
    if($r['failed']) throw reset($r['failed']);
    $data=$r['results']['terrain-preview'];$mesh=$data['mesh'];$route=$data['route'];
    if($mesh['reference']!==$route['reference']||$mesh['reference']!==$data['contours']['reference'])
        throw new LogicException('Terrain reference mismatch.');
    $frame=cms_geodata_overlay_project($review,$route['samples']);
    if($frame['width']!==$base['map_width']||$frame['height']!==$base['map_height'])
        throw new LogicException('Raster/overlay frame mismatch.');
    $contours=cms_geodata_overlay_contours($review,$data['contours'],$frame);
    $paths=cms_geodata_overlay_route($route['samples'],$frame);
    $surface=cms_geodata_overlay_surface($review,$mesh,$frame,$request['bands'],$request['surface_opacity'],$base['input']['title']);
    $mapInput=$base['input'];
    array_splice($mapInput['layers'],1,0,[$contours['layer'],...$paths['layers']]);
    $map=cms_visualizer_map_scene($mapInput);$scene=$map['scene'];
    // Combine the existing neutral surface layer with the same map scene.
    array_splice($scene['layers'],1,0,[$surface['layer']]);
    $scene=cms_visualizer_scene($scene);
    $mapSvg=cms_visualizer_svg($scene);
    $columns=[['id'=>'distance','label'=>$request['distance_label'],'kind'=>'number','field'=>'distance_m'],
        ['id'=>'height','label'=>$request['height_label'],'kind'=>'number','field'=>'height_m']];
    $projected=cms_core_api_call('visualizer.project_rows',['rows'=>$route['samples'],'columns'=>$columns],null,1);
    $chart=cms_core_api_call('visualizer.chart_link_scene',['dataset'=>$projected['dataset'],
        'kind'=>'line','x_column'=>'distance','series'=>[['column'=>'height','color'=>'#165da8']],
        'width'=>720,'height'=>360,'title'=>$request['profile_title'],'description'=>'',
        'axis_color'=>'#243642','x_bounds'=>['min'=>'0','max'=>$route['length_m']],
        'y_bounds'=>$request['profile_y_bounds'],'ticks'=>4],null,1);
    $links=[];
    foreach($chart['links'] as $link) if(isset($paths['marker_ids'][$link['row']]))
        $links[]=['key'=>'row-'.$link['row'],'source_id'=>$link['object_id'],'target_id'=>$paths['marker_ids'][$link['row']]];
    $profileSvg=cms_visualizer_svg($chart['scene']);
    $binding=['source_sha256'=>$profileSvg['scene_sha256'],'target_sha256'=>$mapSvg['scene_sha256'],'links'=>$links];
    // Validate the link set with the same shared synchronization contract.
    cms_visualizer_link_views(['source_scene'=>$chart['scene'],'target_scene'=>$scene,
        'source_view'=>cms_visualizer_default_view($chart['scene']),'target_view'=>cms_visualizer_default_view($scene),
        'binding'=>$binding]);
    return ['format'=>1,'review_sha256'=>$base['review_sha256'],'frame_sha256'=>$frame['frame_sha256'],
        'terrain_reference'=>$route['reference'],'terrain_state'=>$mesh['state'],'route_state'=>$route['state'],
        'route_length_m'=>$route['length_m'],'map'=>$mapSvg+['scene'=>$scene],
        'profile'=>$profileSvg+['scene'=>$chart['scene'],'dataset_sha256'=>$chart['dataset_sha256']],
        'binding'=>$binding,'coverage'=>['missing_terrain_cells'=>$mesh['missing_cells'],
            'omitted_surface_faces'=>$surface['omitted'],'drawn_surface_faces'=>$surface['drawn'],
            'degenerate_surface_faces'=>$surface['degenerate'],'omitted_contour_segments'=>$contours['omitted'],
            'omitted_route_segments'=>$paths['omitted'],'outside_route_points'=>$paths['outside_points'],
            'missing_profile_points'=>$chart['missing'],'linked_points'=>count($links)]];
}
