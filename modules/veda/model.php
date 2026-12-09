<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__,2).'/system/core/visualizer/sky-request.php';
require_once dirname(__DIR__,2).'/system/core/visualizer/sky-map.php';
require_once dirname(__DIR__,2).'/system/core/visualizer/sky-spatial.php';
require_once __DIR__.'/renderer.php';
require_once __DIR__.'/astrology-layer.php';

// The composition never calculates physical coordinates in the renderer.
// One exact track is reused for every panel and the deterministic fallback.
function veda_observation(PDO $db,array $post,array $titles,array $names,?array &$fallback=null): array {
    $input=cms_visualizer_sky_request($post);
    $selection=cms_visualizer_sky_terrain_request($post,$input);
    $mapSelection=cms_visualizer_sky_map_request($post);
    $ctx=CmsCoreApiContext::owner($db);
    $profile=$selection===null?null:cms_visualizer_sky_installed_horizon($db,$input,$selection);
    $terrain=null;$map=null;$surfaceUnavailable=false;$mapUnavailable=false;$rendererUnavailable=false;
    if($selection!==null) {
        try {$terrain=cms_visualizer_sky_installed_surface($db,$input,$selection);}
        catch(Throwable $e){$surfaceUnavailable=true;error_log('Veda: reviewed surface unavailable: '.get_class($e));}
    }
    if($mapSelection!==null) {
        try {$map=cms_visualizer_sky_map($db,$input['observer'],$mapSelection,$terrain,time());}
        catch(Throwable $e){$mapUnavailable=true;error_log('Veda: reviewed map unavailable: '.get_class($e));}
    }
    $projection=veda_observation_projection($input,$titles,$names,$ctx,$fallback,$profile,$terrain);
    return $projection+compact('input','map','surfaceUnavailable','mapUnavailable');
}

// Both the site workspace and owner administration use the SAME validated
// astronomy track, display model and fallback. Caller authorizes the actor.
function veda_observation_projection(array $input,array $titles,array $names,CmsCoreApiContext $ctx,
    ?array &$fallback=null,?array $profile=null,?array $terrain=null,?array $section=null): array {
    $options=cms_visualizer_sky_owner_options($input,$titles,$names);
    $track=cms_core_api_call('block.astronomy.observer_track',$input,$ctx,1);
    $model=null;$rendererUnavailable=false;
    if(veda_renderer_ready(DR)) {
        try {
            // The sky sphere is schematic; the terrain remains in real ENU
            // metres. Avoid hiding a local mesh inside a million-metre globe.
            $radius=$profile===null?5000.0:max(1000.0,(float)$profile['maximum_distance_m']);
            if(isset($terrain['display_radius_m'])) {
                $radius=cms_visualizer_sky_number($terrain['display_radius_m'],1000,10000000);
            } elseif($terrain!==null) {
                foreach($terrain['mesh']['vertices'] as $v)
                    $radius=max($radius,hypot(hypot((float)$v[0],(float)$v[1]),(float)$v[2]));
            }
            $model=cms_visualizer_spatial_sky($track,$profile,$options['options'],$options['labels'],
                sprintf('%.17H',$radius),$ctx,$fallback,true,$terrain,$section);
        } catch(Throwable $e){$rendererUnavailable=true;error_log('Veda: spatial presentation unavailable: '.get_class($e));}
    } else $rendererUnavailable=true;
    if($model!==null) {
        // A thematic failure never invalidates the authorized physical scene.
        try {$model['astrology']=veda_astrology_layer($model,$ctx);}
        catch(Throwable $e){error_log('Veda: astrology overlay unavailable: '.get_class($e));}
    }
    $fallback??=cms_visualizer_sky_timeline($track,$profile,$options['options'],$options['labels'],$ctx);
    return compact('model','rendererUnavailable');
}

// The source must have a reviewed route/cross-section operation receipt.
// Its start is exactly the same observation point; no new sampler.
function veda_observation_cut(PDO $db,array $input,array $post): ?array {
    $mode=$post['cut_mode']??'';
    if($mode==='')return null;
    if(!in_array($mode,['route','cross'],true))throw new InvalidArgumentException('Invalid profile mode.');
    $lat=cms_visualizer_number($post['cut_latitude']??null,-90,90);
    $lon=cms_visualizer_number($post['cut_longitude']??null,-180,180);
    $request=['terrain_mode'=>$mode,'terrain_sha256'=>$post['cut_sha256']??null,
        'terrain_waypoints'=>$input['observer']['latitude'].','.$input['observer']['longitude']."\n".$lat.','.$lon,
        'terrain_step'=>$post['cut_step']??null,'terrain_half_width'=>$post['cut_width']??null,
        'terrain_side'=>$post['cut_samples']??null,'terrain_section'=>$post['cut_index']??null,
        'terrain_map_source'=>$post['sky_map_source']??'','terrain_map_catalogue'=>$post['sky_map_catalogue']??'',
        'terrain_map_relief'=>'','terrain_map_levels'=>''];
    $labels=['title'=>cms_t($mode==='cross'?'visualizer_terrain_cross':'visualizer_terrain_route'),
        'description'=>cms_t('visualizer_terrain_help'),'distance'=>cms_t('visualizer_terrain_distance'),
        'height'=>cms_t('visualizer_terrain_height'),'latitude'=>cms_t('visualizer_sky_latitude'),
        'longitude'=>cms_t('visualizer_sky_longitude'),'state'=>cms_t('visualizer_terrain_state')];
    return cms_visualizer_terrain_owner_model($db,cms_visualizer_terrain_request($request),$labels);
}
