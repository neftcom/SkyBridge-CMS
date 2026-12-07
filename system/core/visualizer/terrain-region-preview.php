<?php
// SPDX-License-Identifier: MIT
// Owner-only view of installed, individually reviewed regional windows.
// All alignment, surface and coordinate calculations belong to Position.
require_once __DIR__.'/terrain-preview.php';
require_once __DIR__.'/terrain-region-navigation.php';
require_once __DIR__.'/terrain-region-profile.php';
require_once __DIR__.'/terrain-region-selection.php';
require_once __DIR__.'/terrain-region-metric-view.php';

function cms_visualizer_region_request(array $post): array {
    $raw=$post['region_spec']??null;$list=$post['region_tiles']??null;
    if(!is_string($raw)||strlen($raw)>4096||!is_string($list)||strlen($list)>2048)
        throw new InvalidArgumentException('visualizer_region_request');
    $spec=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
    if(!is_array($spec)) throw new InvalidArgumentException('visualizer_region_spec');
    cms_visualizer_keys($spec,['region','anchor_longitude','window_rows','window_columns']);
    $def=cms_core_block_api_definitions()['block.position.terrain_region_mesh']??null;
    if(!$def) throw new DomainException('Position regional mesh unavailable.');
    foreach($spec as $k=>$v) if(!cms_core_api_type($v,$def['fields'][$k]))
        throw new InvalidArgumentException('visualizer_region_spec');
    $lines=preg_split('/\r\n|\r|\n/',trim($list));
    if(!$lines||count($lines)>16) throw new InvalidArgumentException('visualizer_region_windows');
    $tiles=[];$seen=[];
    foreach($lines as $line) {
        if(!preg_match('/^(0|[1-9][0-9]?):([a-f0-9]{64})$/D',trim($line),$m)||
            (int)$m[1]>=64||isset($tiles[(int)$m[1]])||isset($seen[$m[2]]))
            throw new InvalidArgumentException('visualizer_region_window');
        $tiles[(int)$m[1]]=['index'=>(int)$m[1],'sha256'=>$m[2]];$seen[$m[2]]=true;
    }
    ksort($tiles,SORT_NUMERIC);
    $decimal=static fn(string $key,float $min,float $max):string=>
        cms_visualizer_number($post['region_'.$key]??null,$min,$max);
    $stride=$post['region_stride']??null;
    if(!in_array($stride,['0','1','2','4','8','16','32','64','128','256'],true))
        throw new InvalidArgumentException('visualizer_region_detail');
    $id=$post['region_map_source']??'';$revision=$post['region_map_catalogue']??'';
    if(!is_string($id)||!is_string($revision)) throw new InvalidArgumentException('visualizer_region_map');
    $map=null;
    if($id!=='') {
        cms_geodata_catalog_id($id);
        if(!preg_match('/^[a-f0-9]{64}$/D',$revision)) throw new InvalidArgumentException('visualizer_region_map');
        $map=['id'=>$id,'catalogue_sha256'=>$revision];
    }
    $metric=$post['region_surface_metric']??'';
    if(!is_string($metric)||!in_array($metric,['','slope','aspect','solar-incidence','solar-shadow','solar-duration'],true)) throw new InvalidArgumentException('visualizer_region_metric');
    $solar=cms_visualizer_region_solar_options($post,$metric);
    $viewport=cms_visualizer_region_viewport_request($post,$spec);
    if(($post['region_navigation']??'')!=='') $stride='0';
    return ['spec'=>$spec,'tiles'=>array_values($tiles),'stride'=>(int)$stride,
        'viewport'=>$viewport,'profile'=>cms_visualizer_region_profile_request($post),'surface_metric'=>$metric,'solar'=>$solar,
        'origin'=>['latitude'=>$decimal('latitude',-90,90),'longitude'=>$decimal('longitude',-180,180),
            'height_m'=>$decimal('height_m',-10000,100000)],
        'display'=>['azimuth_degrees'=>$decimal('azimuth',-360,360),'elevation_degrees'=>$decimal('elevation',0,90),
            'vertical_scale'=>$decimal('scale',0.1,50)],'map'=>$map];
}
// Reserve actual base scene object capacity and a conservative byte
// allowance for polygon objects, before requesting a physical mesh.
function cms_visualizer_region_base(PDO $db,array $map,int $now,array $samples=[]): array {
    $source=cms_geodata_site_map_select_inside($db,$map['id'],$map['catalogue_sha256'],$now);
    $base=cms_geodata_tile_map_from_plan($source['plan'],'cms_geodata_site_tile_read');
    $input=$base['input'];
    if($samples) {
        $frame=cms_geodata_overlay_project($source['review'],$samples,CmsCoreApiContext::session($db));
        if($frame['width']!==$base['map_width']||$frame['height']!==$base['map_height'])
            throw new LogicException('Map frame mismatch.');
        $paths=cms_geodata_overlay_route($samples,$frame);
        array_splice($input['layers'],1,0,$paths['layers']);
    }
    $scene=cms_visualizer_map_scene($input)['scene'];
    $objects=0;foreach($scene['layers'] as $layer) $objects+=count($layer['objects']);
    $limit=min(1024-$objects,intdiv(max(0,1048576-strlen(cms_visualizer_scene_bytes($scene))-4096),512));
    if($limit<2) throw new InvalidArgumentException('visualizer_region_map_budget');
    return ['source'=>$source,'base'=>$base,'scene'=>$scene,'face_limit'=>$limit];
}
function cms_visualizer_region_link_map(PDO $db,array $base,array $mesh,array $surface,int $now): array {
    $source=$base['source'];$review=$source['review'];$context=CmsCoreApiContext::session($db);
    $frame=cms_geodata_overlay_project($review,[],$context);
    if($frame['width']!==$base['base']['map_width']||$frame['height']!==$base['base']['map_height'])
        throw new LogicException('Map frame mismatch.');
    $overlay=cms_geodata_overlay_surface($review,['vertices'=>$mesh['geographic_vertices'],'faces'=>$mesh['faces']],
        $frame,cms_visualizer_terrain_elevation_bands(),'0.4',$base['scene']['title'],$context);
    $mapScene=$base['scene'];array_splice($mapScene['layers'],1,0,[$overlay['layer']]);
    $mapScene=cms_visualizer_scene($mapScene);
    $cameraIds=cms_visualizer_link_object_layers($surface['scene']);$links=[];
    foreach($overlay['face_ids'] as $i=>$target) {
        $id='face-'.$i;
        if(isset($cameraIds[$id])) $links[]=['key'=>$id,'source_id'=>$id,'target_id'=>$target];
    }
    $binding=['source_sha256'=>$surface['scene_sha256'],
        'target_sha256'=>hash('sha256',cms_visualizer_scene_bytes($mapScene)),'links'=>$links];
    $pair=cms_visualizer_browser_link_models($surface['scene'],array_column($surface['scene']['layers'],'id'),
        $mapScene,array_column($mapScene['layers'],'id'),$binding);
    if(PHP_SAPI!=='cli'&&time()>=$source['valid_until']) throw new DomainException('Map source review expired.');
    return ['pair'=>$pair,'source'=>$source['id'],'catalogue_sha256'=>$source['catalogue_sha256'],
        'frame_sha256'=>$frame['frame_sha256'],'review_sha256'=>$base['base']['review_sha256'],
        'attribution'=>$review['attribution'],'license'=>$review['license'],
        'drawn_faces'=>$overlay['drawn'],'omitted_faces'=>$overlay['omitted'],
        'degenerate_faces'=>$overlay['degenerate'],'linked_faces'=>count($links)];
}
function cms_visualizer_region_owner_model(PDO $db,array $request,array $labels,int $now): array {
    if($now<1) throw new InvalidArgumentException('visualizer_region_time');
    return cms_transaction($db,static function(PDO $db)use($request,$labels,$now):array {
        cms_geodata_site_map_guard($db);
        $tiles=[];$receipts=[];$bytes=0;$seen=[];
        foreach(cms_visualizer_list($request['tiles'],16) as $t) {
            if(isset($seen[$t['sha256']])) throw new InvalidArgumentException('visualizer_region_window');
            $seen[$t['sha256']]=true;
            $review=cms_block_dataset_load($db,'block.position.terrain_heights',$t['sha256']);
            $receipt=$review['receipt'];
            if(($bytes+=$receipt['bytes'])>8388608)
                throw new LengthException('visualizer_region_source_bytes');
            $tiles[]=['index'=>$t['index'],'terrain'=>$review['record']['data']['terrain']];
            $receipts[]=['index'=>$t['index'],'dataset'=>$receipt];
            unset($review,$receipt);
        }
        $shared=$request['spec']+['tiles'=>$tiles];
        $profile=($request['profile']??null)===null?null:cms_visualizer_region_profile($db,$shared,$request['profile'],$labels);
        $context=CmsCoreApiContext::session($db);
        $samples=$profile['samples']??[];
        $base=$request['map']===null?null:cms_visualizer_region_base($db,$request['map'],$now,$samples);
        $markers=cms_visualizer_region_camera_points($samples,$request['origin'],$context);
        // Reserve capacity for actual known camera markers and map objects
        // before LOD selects the mesh. No partial scene beyond its budget.
        $limit=min($base['face_limit']??1024,1024-count($markers));
        $input=$shared+['origin'=>$request['origin'],'stride'=>$request['stride'],'face_limit'=>$limit];
        $operation='block.position.terrain_region_mesh';
        if(($request['viewport']??null)!==null) {
            $operation='block.position.terrain_region_view_mesh';$input['viewport']=$request['viewport'];
        }
        $mesh=cms_core_api_call($operation,$input,CmsCoreApiContext::session($db),1);
        $analysis=cms_visualizer_region_metric_model($shared,$request,$base,$context,$labels);
        unset($tiles,$input,$shared);
        $surface=cms_visualizer_terrain_mesh($mesh,$request['display'],$labels,$context,$markers);
        $map=$base===null?null:cms_visualizer_region_link_map($db,$base,$mesh,$surface,$now);
        $selection=$profile===null?null:cms_visualizer_region_selection($surface,$map,$profile);
        $summary=array_intersect_key($mesh,array_fill_keys(['algorithm','state','stride','total_windows','selected_windows',
            'region_cells','selected_cells','represented_cells','omitted_cells','windows','origin',
            'viewport','visible_windows','viewport_cells','represented_viewport_cells','omitted_viewport_cells','viewport_state'],true));
        return ['mesh'=>$summary,'result_sha256'=>cms_calculation_digest($mesh),'datasets'=>$receipts,
            'source_bytes'=>$bytes,'display_faces'=>$surface['drawn'],'map'=>$map,'profile'=>$profile,'selection'=>$selection,'analysis'=>$analysis,
            'browser'=>$map===null&&$selection===null?cms_visualizer_browser_model($surface['scene'],array_column($surface['scene']['layers'],'id')):null];
    });
}
