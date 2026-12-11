<?php
// SPDX-License-Identifier: MIT
// CLI qualification: the optional provider is installed only in a separate
// verified test tree. No live site, user data or terrain source is required.
if(PHP_SAPI!=='cli'||!in_array(array_slice($argv,1),[[],['--provider']],true))exit(2);
require dirname(__DIR__).'/modules/veda/model.php';
function sky_reference_check(bool $ok,string $label): void {
    if(!$ok)throw new LogicException($label);
}
function sky_reference_reject(callable $fn,string $code): void {
    try {$fn();}catch(InvalidArgumentException|LogicException $e){
        sky_reference_check($e->getMessage()===$code,'Unexpected reference rejection');return;
    }
    throw new LogicException('Expected reference rejection');
}
$defaults=veda_observer_site_defaults(946728000);
sky_reference_check($defaults['sky_start']==='2000-01-01T00:00'&&$defaults['sky_hours']==='24'&&$defaults['sky_minutes']==='30'&&
    $defaults['sky_height_mode']==='ellipsoid'&&$defaults['sky_bodies']===cms_visualizer_sky_bodies(),'Bounded complete UTC day, all bodies');
$post=array_replace($defaults,['sky_latitude'=>'55.75','sky_longitude'=>'37.62']);
foreach([true,false] as $owner) {
    $request=veda_observer_site_request($post,$owner);
    sky_reference_check($request['height_mode']==='ellipsoid'&&!$request['allow_terrain'],'Opening reference sky needs no DEM');
    $in=veda_observer_site_resolve($request,null);
    sky_reference_check((float)$in['observer']['height_m']===0.0&&count($in['bodies'])===10,'Explicit reference surface');
    sky_reference_check($in===veda_observer_site_request(array_replace($post,['sky_height_m'=>'123.45']),$owner)['input'],'Reference does not reuse device elevation');
    sky_reference_check($in['end_utc']-$in['start_utc']===86400&&$in['step_seconds']===1800,'Exact full UTC day');
    sky_reference_check($in===veda_observer_site_request(array_replace($post,['veda_display_clock'=>'observer','veda_display_zone'=>'Europe/Berlin']),$owner)['input'],'Display zone never changes physical calculation');
}
$request=veda_observer_site_request($post,true);
sky_reference_reject(fn()=>veda_observer_site_resolve($request,['input'=>$in]),'Unexpected observer terrain result.');
sky_reference_reject(fn()=>veda_observer_site_request(array_replace($post,['sky_height_mode'=>'absolute']),true),'observer_height_missing');
$absolute=veda_observer_site_request(array_replace($post,['sky_height_mode'=>'absolute','sky_height_m'=>'37.5']),true);
sky_reference_check($absolute['allow_terrain']&&(float)veda_observer_site_resolve($absolute,null)['observer']['height_m']===37.5,'Absolute mode does not invent height');
$terrain=veda_observer_site_request(array_replace($post,['sky_height_mode'=>'terrain']),true);
foreach([['sky_section_solar_timeline'=>'1'],['sky_terrain_solar'=>'frames'],['sky_terrain_solar'=>'duration']] as $analysis){
    $ground=veda_observer_site_request($post+$analysis,true);
    sky_reference_check($ground['height_mode']==='terrain'&&$ground['allow_terrain'],'Explicit analysis requests ground');
    sky_reference_reject(fn()=>veda_observer_site_resolve($ground,null),'observer_terrain_required');
    $known=veda_observer_site_request(array_replace($post,$analysis,['sky_height_mode'=>'absolute','sky_height_m'=>'37.5']),true);
    sky_reference_check($known['height_mode']==='absolute'&&$known['allow_terrain'],'Explicit altitude retained');
    $public=veda_observer_site_request($post+$analysis,false);
    sky_reference_check(!$public['allow_terrain']&&!$public['section_solar']&&$public['solar_mode']==='off','Public form cannot request catalogue analysis');
    sky_reference_reject(fn()=>veda_observer_site_request(array_replace($post,$analysis,['sky_mode'=>'geocentric']),true),'observer_terrain_mode');
}
sky_reference_reject(fn()=>veda_observer_site_resolve($terrain,null),'observer_terrain_required');
$review=$terrain['input'];$review['observer']['height_m']='38.25';
sky_reference_check(veda_observer_site_resolve($terrain,['input'=>$review])===$review,'Reviewed DEM resolves exact height');
$review['observer']['latitude']='0';
sky_reference_reject(fn()=>veda_observer_site_resolve($terrain,['input'=>$review]),'Observer identity changed during terrain resolution.');
sky_reference_reject(fn()=>veda_observer_site_request(array_replace($post,['sky_height_mode'=>'terrain']),false),'visualizer_sky_observer');
sky_reference_reject(fn()=>veda_observer_site_request(array_replace($post,['sky_height_mode'=>'terrain','sky_mode'=>'geocentric']),true),'observer_terrain_mode');
echo "VEDA_REFERENCE_SKY_REQUEST=PASS\n";
if(($argv[1]??'')==='--provider') {
    // Real pinned ephemerides, common model, dated physical rings and the
    // thematic projection, without synthetic positions or a DEM.
    $input=veda_observer_site_resolve($request,null);
    $track=cms_core_api_call('block.astronomy.observer_track',$input,null,1);
    sky_reference_check($track['engine']['provider']!=='fixture'&&count($track['tracks'])===10&&$track['epochs']===49,'Real ephemerides for complete day and all bodies');
    $titles=['sky_title'=>'Reference sky','description'=>'WGS84 reference surface',
        'altitude_title'=>'Altitude','elapsed_seconds'=>'Seconds','cardinal_labels'=>['N','E','S','W']];
    $names=array_combine($input['bodies'],$input['bodies']);
    $p=cms_visualizer_sky_owner_options($input,$titles,$names);$fallback=null;
    $model=cms_visualizer_spatial_sky($track,null,$p['options'],$p['labels'],'5000',null,$fallback,true);
    sky_reference_check(count($model['samples'])===$track['epochs']*10&&$model['observation']['terrain_sha256']===null,'Complete sky without DEM');
    sky_reference_check(isset($model['observation']['reference_rings']),'Dated equator and ecliptic');
    sky_reference_check(count($model['chart']['series'])===10&&
        count($fallback['altitude']['links'])===$track['epochs']*10&&
        count($model['timeline']['frames'])===$track['epochs'],'All ten series survive 2D and 3D presentation');
    foreach($model['chart']['series'] as $s)
        sky_reference_check(count($s['points'])===$track['epochs']&&
            !in_array(null,array_column($s['points'],'object_id'),true),'Every measured altitude retains its selection identity');
    $astro=veda_astrology_layer($model);
    sky_reference_check(count($astro['frames'])===$track['epochs'],'Shared astrology time grid');
    foreach($astro['frames'] as $frame)
        sky_reference_check(count($frame['positions'])===10&&isset($frame['ring'],$frame['houses'],$frame['whole_sign_houses']),'Real zodiac and houses');
    echo "VEDA_REFERENCE_SKY_PROVIDER=PASS\n";
}
