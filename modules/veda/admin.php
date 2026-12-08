<?php
// SPDX-License-Identifier: MIT
if(!defined('DR')||($status??null)!=='admin'||!Module::enabled('veda')){http_response_code(403);return;}
require_once __DIR__.'/model.php';
require_once DR.'/system/core/module-api.php';
require_once DR.'/system/admin-session.php';
header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
$db=cms_db();
if(!defined('HTTPS')||!HTTPS||!sps_admin_transport_allowed(HTTPS,$_SERVER)||
    cms_current_origin()!==cms_primary_origin()||!cms_module_owner_session($db)) {http_response_code(403);return;}
$url=sps_admin_module_url('veda');$h='cms_h';
$t=static fn(string $k): string=>cms_h(cms_mt('veda',$k,$k));
$ct=static fn(string $k): string=>cms_h(cms_t($k));
$fields=['sky_start'=>gmdate('Y-m-d\TH:i'),'sky_hours'=>'24','sky_minutes'=>'60','sky_latitude'=>'',
    'sky_longitude'=>'','sky_height_m'=>'','sky_mode'=>'topocentric-geometric','sky_bodies'=>['sun','moon'],
    'sky_terrain_sha256'=>'','sky_terrain_radius'=>'5000','sky_map_source'=>''];
$names=[];foreach(cms_visualizer_sky_bodies() as $body)$names[$body]=cms_t('visualizer_sky_'.$body);
$maps=['sha256'=>'','sources'=>[]];$result=null;$visualizerTimeline=null;$error='';$cut=null;$cutError=false;
$cutFields=['cut_mode'=>'','cut_sha256'=>'','cut_latitude'=>'','cut_longitude'=>'','cut_step'=>'100',
    'cut_width'=>'100','cut_samples'=>'8','cut_index'=>'1'];
try {$maps=cms_geodata_site_map_inventory($db,time());}catch(Throwable $e){error_log('Veda: reviewed maps unavailable: '.get_class($e));}
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    try {
        sps_admin_post();
        if(($act??null)!=='preview')throw new InvalidArgumentException('Observation action.');
        // Only exact, validated form fields survive the request. No durable storage.
        $input=cms_visualizer_sky_request($_POST);
        cms_visualizer_sky_terrain_request($_POST,$input);
        cms_visualizer_sky_map_request($_POST);
        $fields=array_replace($fields,array_intersect_key($_POST,$fields));
        $titles=['sky_title'=>cms_t('visualizer_sky'),'description'=>cms_t('visualizer_sky_help'),
            'altitude_title'=>cms_t('visualizer_sky_altitude'),'elapsed_seconds'=>cms_t('visualizer_sky_elapsed'),
            'cardinal_labels'=>explode('|',cms_t('visualizer_sky_cardinals'))];
        // A cut is independent of ephemeris availability. Both use the same validated observer.
        foreach($cutFields as $key=>$default)if(is_string($_POST[$key]??null)&&strlen($_POST[$key])<=128)$cutFields[$key]=$_POST[$key];
        try {$cut=veda_observation_cut($db,$input,$_POST);}
        catch(Throwable $e){$cutError=true;error_log('Veda: reviewed profile unavailable: '.get_class($e));}
        $result=veda_observation($db,$_POST,$titles,$names,$visualizerTimeline);
    } catch(InvalidArgumentException $e){$error='request_rejected';http_response_code(422);}
    catch(Throwable $e){$error='visualizer_sky_unavailable';error_log('Veda: observation failed: '.get_class($e));}
}
require DR.'/templates/admin/modules/veda/panel.php';
