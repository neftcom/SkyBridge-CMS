<?php
// SPDX-License-Identifier: MIT
// Optional owner-only map of the same observer and DEM. Render only reviewed,
// staged bytes; no remote URLs, network acquisition or public asset route.
require_once __DIR__.'/terrain-preview.php';
function cms_visualizer_sky_map_request(array $post): ?array {
    $id=$post['sky_map_source']??'';$expected=$post['sky_map_catalogue']??'';
    if(!is_string($id)||!is_string($expected)) throw new InvalidArgumentException('visualizer_sky_map_request');
    if($id==='')return null;
    cms_geodata_catalog_id($id);
    if(!preg_match('/^[a-f0-9]{64}$/D',$expected))throw new InvalidArgumentException('visualizer_sky_map_revision');
    return ['id'=>$id,'catalogue_sha256'=>$expected];
}
function cms_visualizer_sky_map(PDO $db,array $observer,array $selection,?array $terrain,int $now): array {
    return cms_transaction($db,static function(PDO $db)use($observer,$selection,$terrain,$now):array {
        $chosen=cms_geodata_site_map_select_inside($db,$selection['id'],$selection['catalogue_sha256'],$now);
        $review=$chosen['review'];$context=CmsCoreApiContext::session($db);
        $base=cms_geodata_tile_map_from_plan($chosen['plan'],'cms_geodata_site_tile_read');
        $frame=cms_geodata_overlay_project($review,[$observer],$context);
        if($frame['width']!==$base['map_width']||$frame['height']!==$base['map_height'])
            throw new LogicException('Observation map frame mismatch.');
        $input=$base['input'];$point=$frame['points'][0];$markers=[];
        if($point['state']==='ok')$markers[]=['id'=>'observer','kind'=>'point',
            'style'=>cms_visualizer_chart_style('#f4ba45','#222222','2'),
            'point'=>cms_geodata_overlay_display_point($point),'radius'=>'5'];
        array_splice($input['layers'],1,0,[['id'=>'observation','role'=>'markers','visible'=>true,'features'=>$markers]]);
        $scene=cms_visualizer_map_scene($input)['scene'];
        $state='none';$drawn=0;$omitted=0;$terrainHash=null;
        if($terrain!==null) {
            $mesh=$terrain['mesh'];
            $contract=cms_core_block_api_definitions()['block.position.terrain_region_mesh']['result']??null;
            if($contract===null||!cms_core_api_type($mesh,$contract)||$mesh['algorithm']!=='aligned-regional-enu-display-mesh-v1')
                throw new InvalidArgumentException('visualizer_sky_map_mesh');
            foreach(['latitude','longitude','height_m'] as $key)
                if((float)$mesh['origin'][$key] !== (float)$observer[$key])
                    throw new InvalidArgumentException('visualizer_sky_map_origin');
            $terrainHash=hash('sha256',cms_visualizer_dataset_bytes($mesh));
            // Never replace DEM values or silently downsample another surface.
            $count=count($mesh['faces']);
            $limit=min(1024-count($chosen['plan']['coverage']['tiles'])-2,
                intdiv(max(0,1048576-strlen(cms_visualizer_scene_bytes($scene))-4096),512));
            $state=$count===0?'empty':'budget';$omitted=$count;
            if($count>0&&$count<=$limit) {
                try {
                    $overlay=cms_geodata_overlay_surface($review,['vertices'=>$mesh['geographic_vertices'],'faces'=>$mesh['faces']],
                        $frame,cms_visualizer_terrain_elevation_bands(),'0.4',$input['title'],$context);
                    $candidate=$scene;array_splice($candidate['layers'],1,0,[$overlay['layer']]);
                    $scene=cms_visualizer_scene($candidate);
                    $drawn=$overlay['drawn'];$omitted=$count-$drawn;
                    $state=$drawn===0?'outside':($omitted?'partial':'complete');
                } catch(InvalidArgumentException $e) {
                    if(!in_array($e->getMessage(),['visualizer_object_budget','visualizer_scene_budget'],true))throw $e;
                }
            }
        }
        if(PHP_SAPI!=='cli'&&time()>=$chosen['valid_until'])throw new DomainException('Map source review expired.');
        return cms_visualizer_svg($scene)+['browser'=>cms_visualizer_browser_model($scene,array_column($scene['layers'],'id')),
            'source'=>$chosen['id'],'catalogue_sha256'=>$chosen['catalogue_sha256'],
            'review_sha256'=>$base['review_sha256'],'frame_sha256'=>$frame['frame_sha256'],'observer_state'=>$point['state'],
            'terrain_sha256'=>$terrainHash,'terrain_state'=>$state,'drawn_faces'=>$drawn,'omitted_faces'=>$omitted,
            'attribution'=>$review['attribution'],'license'=>$review['license']];
    });
}
