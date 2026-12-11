<?php
// SPDX-License-Identifier: MIT
// Invoked by the section provider qualification against an isolated catalogue.
// Data sources, derivation and attribution are in docs/veda/data/README.md.
if(PHP_SAPI!=='cli'||!isset($root))exit(2);
require_once $root.'/system/core/geodata-observer-normalize.php';
require_once $root.'/modules/veda/model.php';
function veda_check_furka_section(string $root,string $fixture,string $digest,int $side): array {
    $db=cms_db_connect(':memory:');
    cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
    $dem=file_get_contents($root.'/tests/fixtures/'.$fixture);
    $geoid=file_get_contents($root.'/tests/fixtures/furka-geoid.json');
    $normalized=cms_geodata_observer_normalize($db,$dem,$digest,
        $geoid,'91ee8b3d8d79efef326a31f0220e6e683e35ae00e6e1bbf658176f999590fc43');
    section_check($normalized['receipt']['counts']['converted']===$side*$side,'All Furka stations use WGS84 ellipsoidal heights');
    $raw=$normalized['envelope_bytes'];$dataset=hash('sha256',$raw);
    cms_block_dataset_install($db,$raw,$dataset);
    $catalogue=['format'=>1,'sources'=>[['id'=>'furka','kind'=>'terrain-heights','valid_until'=>2000,'allow_display'=>true,
        'dataset_sha256'=>$dataset,'license'=>'CC BY 4.0','attribution'=>'OpenGeoHub GEDTM30 via OpenTopography; NGA EGM2008']]];
    $raw=json_encode($catalogue,JSON_THROW_ON_ERROR);
    cms_geodata_catalog_replace($db,$raw,hash('sha256',$raw),hash('sha256',''));
    $post=array_replace(veda_observer_site_defaults(0),['sky_start'=>'2026-03-20T05:30','sky_hours'=>'2','sky_minutes'=>'10',
        'sky_bodies'=>['sun'],'sky_latitude'=>'46.575','sky_longitude'=>'8.415','sky_section_solar_timeline'=>'1']);
    $request=veda_observer_site_request($post,true);
    $input=$request['input'];$ctx=CmsCoreApiContext::session($db);$bearing=90;
    $review=cms_visualizer_sky_catalogue_observation($db,$input,'1000',$post['sky_ground_offset'],1000,
        ['azimuth'=>$bearing,'utc'=>$input['start_utc']]);
    section_check($review!==null&&$review['source']['dataset_sha256']===$dataset,'Local catalogue selected Furka');
    $input=veda_observer_site_resolve($request,$review);
    $track=cms_core_api_call('block.astronomy.observer_track',$input,$ctx,1);
    $options=cms_visualizer_sky_owner_options($input,['sky_title'=>'Furka','description'=>'Section','altitude_title'=>'Altitude',
        'elapsed_seconds'=>'Seconds','cardinal_labels'=>['N','E','S','W']],['sun'=>'Sun']);
    $fallback=null;
    $scene=cms_visualizer_spatial_sky($track,$review['profile'],$options['options'],$options['labels'],'1000000',
        $ctx,$fallback,false,$review['terrain'],$review['section']);
    $packet=veda_observer_section_solar($db,$review,$scene,'1000',1000,$bearing);
    section_check(($packet['state']??null)==='ready','Actual terrain and ephemeris section ready');
    $distances=array_column($packet['points'],'distance_m');
    section_check(count($distances)===17&&$distances[0]==='-1000'&&end($distances)==='1000'&&
        count($packet['frames'])===13&&$track['engine']['provider']!=='fixture','Two kilometres, thirteen exact ephemeris frames');
    // Independent source checks at the observer: orthometric 2548.3 m and EGM2008 undulation 52.253 m.
    $ground=(float)$packet['points'][8]['height_m'];
    section_check(abs($ground-2600.553)<0.02&&abs((float)$input['observer']['height_m']-$ground-1.6)<1e-8,
        'Observer offset applied only to the observer');
    $heights=array_map('floatval',array_column($packet['points'],'height_m'));
    section_check(max($heights)-min($heights)>440,'Non-flat measured profile');
    $station=array_search('-500',$distances,true);
    section_check($station!==false,'West station in exact section');
    $early=$packet['frames'][1];$late=$packet['frames'][5];
    section_check(gmdate('H:i',$early['epoch'])==='05:40'&&gmdate('H:i',$late['epoch'])==='06:20','Frame identity');
    $shade=$early['rows'][$station];$sun=$late['rows'][$station];
    section_check($shade['solar_state']==='sampled-obstructed'&&(float)$shade['solar_altitude_degrees']>0&&
        (float)$shade['maximum_sampled_altitude_degrees']>(float)$shade['solar_altitude_degrees']&&
        $shade['peak_distance_m']==='200','Terrain blocks a Sun already above the horizontal');
    section_check($sun['solar_state']==='sampled-clear'&&(float)$sun['sampled_clearance_degrees']>0&&
        $sun['available_samples']===count($packet['distances_m']),'Same station illuminated after the Sun exceeds its terrain horizon');
    section_check($early['boundaries']===[[3,4],[14,15]]&&$late['boundaries']===[[1,2],[14,15]],
        'The western light-shadow bracket moves along the same geographic profile');
    return ['height'=>$ground,'early_horizon'=>(float)$shade['maximum_sampled_altitude_degrees'],
        'at_six'=>$packet['frames'][3]['boundaries']];
}
$coarse=veda_check_furka_section($root,'furka-terrain.json',
    '58e7367a4d117656a53f85b3796d0ec6a35379a165330a8cc34b8a33348f17a0',33);
$fine=veda_check_furka_section($root,'furka-terrain-90m.json',
    'bec98a94a588317086a161c2759a1a59972f5959c31aff04b10c54d36c8d4dc8',65);
section_check(abs($fine['height']-$coarse['height'])<0.001,'Coincident observer on both source lattices');
section_check(abs($coarse['early_horizon']-6.33)<0.02&&abs($fine['early_horizon']-6.49)<0.02,
    'Native 90 m samples change the computed terrain horizon');
section_check($coarse['at_six']===[[1,2],[2,3],[3,4],[14,15]]&&$fine['at_six']===[[1,2],[14,15]],
    'At 06:00 UTC a short shadow interval depends on source resolution');
echo "FURKA_SOLAR_SECTION=PASS 33x33 and 65x65 source samples, 17 stations, 13 epochs, resolution-dependent shadow at 06:00 UTC\n";
