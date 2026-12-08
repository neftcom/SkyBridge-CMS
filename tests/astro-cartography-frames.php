<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('ac_check')) exit(2);
// Direction conversion through the Position ENU basis.
$local=['observer'=>['latitude'=>'0','longitude'=>'0','height_m'=>'0'],'mode'=>'geocentric','gast_degrees'=>'0',
    'directions'=>[
        ['id'=>'zenith','right_ascension_degrees'=>'0','declination_degrees'=>'0','distance_km'=>null],
        ['id'=>'east','right_ascension_degrees'=>'90','declination_degrees'=>'0','distance_km'=>null],
        ['id'=>'north','right_ascension_degrees'=>'0','declination_degrees'=>'90','distance_km'=>null],
        ['id'=>'west','right_ascension_degrees'=>'270','declination_degrees'=>'0','distance_km'=>null],
        ['id'=>'nadir','right_ascension_degrees'=>'180','declination_degrees'=>'0','distance_km'=>null]]];
$localRun=static fn($x)=>cms_core_api_call('block.astronomy.local_directions',$x,null,1);
$r=array_column($localRun($local)['directions'],null,'id');
foreach(['east'=>90,'north'=>0,'west'=>270] as $id=>$az) {
    ac_near((float)$r[$id]['altitude_degrees'],0,1e-9,'Cardinal altitude');
    ac_near((float)$r[$id]['azimuth_degrees'],$az,1e-9,'Cardinal azimuth');
}
ac_check($r['zenith']['azimuth_degrees']===null&&$r['nadir']['azimuth_degrees']===null,'Vertical azimuth undefined');
// Mixed vertical and nonvertical directions preserve exact order and output
// bytes when azimuth normalization changes from scalar to dependency batch.
foreach($local['directions'] as $direction) {
    $single=$localRun(array_replace($local,['directions'=>[$direction]]))['directions'][0];
    ac_check($r[$direction['id']]===$single,'Mixed forward batch equals scalar direction');
}
ac_near((float)$r['zenith']['altitude_degrees'],90,1e-9,'Zenith altitude');
ac_near((float)$r['nadir']['altitude_degrees'],-90,1e-9,'Nadir altitude');
$moon=$local['directions'][1];$moon['distance_km']='384400';
$r=$localRun(array_replace($local,['mode'=>'topocentric-geometric','directions'=>[$moon]]))['directions'][0];
ac_near((float)$r['altitude_degrees'],-rad2deg(atan(6378.137/384400)),1e-9,'Lunar parallax at geometric equatorial horizon');
ac_near((float)$r['distance_km'],hypot(6378.137,384400),1e-6,'Topocentric range');
ac_reject(fn()=>$localRun(array_replace($local,['directions'=>[$moon,$moon]])));
ac_reject(fn()=>$localRun(array_replace($local,['mode'=>'topocentric-geometric'])));
echo "ASTRO_LOCAL_DIRECTIONS=PASS\n";

// Distance estimates from physical vertices; sampled curve is clipped to
// the declared map band. Exact geodesic inverse remains Position-owned.
$distanceRun=static fn($in)=>cms_core_api_call('block.astronomy.angular_locus_distances',$in,null,1);
$r=$distanceRun($base+['observer'=>['latitude'=>'0','longitude'=>'-90']]);
$d=array_column($r['distances'],null,'kind');
ac_check($d['rise']['state']==='sampled-estimate'&&count($d['rise']['nearest_vertex'])===1,'Sampled nearest vertex');
ac_near((float)$d['rise']['distance_m'],0,0.001,'Observer on rising line');
ac_check((float)$d['rise']['sampling_gap_bound_m']>0&&(float)$d['rise']['lower_estimate_m']===0.0,'Explicit sampling interval');
$r=$distanceRun($base+['observer'=>['latitude'=>'0','longitude'=>'-89'],'max_arc_step_m'=>'100000']);
$d=array_column($r['distances'],null,'kind');
ac_near((float)$d['rise']['distance_m'],111319.49079327357,0.01,'Equatorial one-degree nearest estimate');
ac_check((float)$d['rise']['lower_estimate_m']<=(float)$d['rise']['distance_m'],'Distance interval ordering');
echo "ASTRO_ANGULAR_DISTANCE_ESTIMATES=PASS\n";


// Fixed axes must operate without loading any ephemeris provider. ERFA
// eraIcrs2g numerical reference (degrees converted from its radian fixture).
$ct=static fn(array $in):array=>cms_core_api_call('block.astronomy.celestial_transform',$in,null,1);
$cf=['source_frame'=>'icrs','target_frame'=>'galactic','utc'=>null,
    'directions'=>[['id'=>'reference','longitude_degrees'=>'339.9821221951305','latitude_degrees'=>'-67.522334826587979']]];
$r=$ct($cf);$v=$r['directions'][0];
ac_near((float)$v['longitude_degrees'],320,2e-11,'Independent ERFA galactic longitude');
ac_near((float)$v['latitude_degrees'],-45,2e-11,'Independent ERFA galactic latitude');
ac_check($r['orientation']===[],'Fixed axes do not invent a date or ephemeris dependency');
$back=$ct(array_replace($cf,['source_frame'=>'galactic','target_frame'=>'icrs',
    'directions'=>[['id'=>'reference','longitude_degrees'=>$v['longitude_degrees'],'latitude_degrees'=>$v['latitude_degrees']]]]));
ac_near((float)$back['directions'][0]['longitude_degrees'],339.9821221951305,2e-11,'Galactic inverse');
ac_near((float)$back['directions'][0]['latitude_degrees'],-67.522334826587979,2e-11,'Galactic inverse latitude');
$r=$ct(array_replace($cf,['target_frame'=>'mean-equatorial-j2000',
    'directions'=>[['id'=>'basis','longitude_degrees'=>'0','latitude_degrees'=>'0']]]));
foreach([0.9999999999999942498,0.7078279477857337206e-7,-0.8056217380986972157e-7] as $i=>$want)
    ac_near((float)$r['directions'][0]['vector'][$i],$want,1e-15,'ERFA frame bias basis');
$r=$ct(array_replace($cf,['target_frame'=>'icrs',
    'directions'=>[['id'=>'north','longitude_degrees'=>null,'latitude_degrees'=>'90'],
        ['id'=>'south','longitude_degrees'=>'117','latitude_degrees'=>'-90']]]));
foreach($r['directions'] as $v) ac_check($v['state']==='axial'&&$v['longitude_degrees']===null,'Undefined polar longitude');
foreach([['source_frame'=>'unknown'],['target_frame'=>'true-equatorial-of-date'],['directions'=>[]],
    ['directions'=>[['id'=>'bad','longitude_degrees'=>null,'latitude_degrees'=>'0']]],
    ['directions'=>array_fill(0,513,$cf['directions'][0])]] as $bad) ac_reject(fn()=>$ct(array_replace($cf,$bad)));
echo "ASTRO_FIXED_CELESTIAL_FRAMES=PASS\n";

$inverse=static fn(array $in):array=>cms_core_api_call('block.astronomy.local_to_equatorial',$in,null,1);
$roundTrips=0;
foreach(['geocentric','topocentric-geometric'] as $mode) foreach([
    ['latitude'=>'0','longitude'=>'0','height_m'=>'0'],
    ['latitude'=>'51.4779','longitude'=>'-179.75','height_m'=>'1234.5'],
    ['latitude'=>'90','longitude'=>'87','height_m'=>'100']] as $obs) {
    $in=['observer'=>$obs,'mode'=>$mode,'gast_degrees'=>'123.456','directions'=>[
        ['id'=>'moon','right_ascension_degrees'=>'123.789','declination_degrees'=>'-27.5','distance_km'=>'384400'],
        ['id'=>'sun','right_ascension_degrees'=>'359.9','declination_degrees'=>'23.4','distance_km'=>'149597870.7'],
        ['id'=>'distant','right_ascension_degrees'=>'0.001','declination_degrees'=>'73','distance_km'=>$mode==='geocentric'?null:'1e10']]];
    $forward=$localRun($in);
    $reverse=$inverse(array_replace($in,['directions'=>array_map(static fn($v)=>[
        'id'=>$v['id'],'altitude_degrees'=>$v['altitude_degrees'],'azimuth_degrees'=>$v['azimuth_degrees'],
        'distance_km'=>$v['distance_km']],$forward['directions'])]));
    foreach($reverse['directions'] as $i=>$v) {
        $want=$in['directions'][$i];
        $dra=deg2rad((float)$v['right_ascension_degrees']-(float)$want['right_ascension_degrees']);
        ac_near(rad2deg(atan2(sin($dra),cos($dra))),0,2e-9,'Local inverse RA');
        ac_near((float)$v['declination_degrees'],(float)$want['declination_degrees'],2e-9,'Local inverse declination');
        if($want['distance_km']===null) ac_check($v['distance_km']===null,'No invented range');
        else ac_near((float)$v['distance_km']/(float)$want['distance_km'],1,1e-12,'Local inverse range');
        ++$roundTrips;
    }
}
$inv=['observer'=>$local['observer'],'mode'=>'geocentric','gast_degrees'=>'0',
    'directions'=>[['id'=>'zenith','altitude_degrees'=>'90','azimuth_degrees'=>null,'distance_km'=>null]]];
$r=$inverse($inv)['directions'][0];
ac_near((float)$r['right_ascension_degrees'],0,1e-10,'Local inverse zenith RA');
ac_near((float)$r['declination_degrees'],0,1e-10,'Local inverse zenith declination');
$mixed=array_replace($inv,['directions'=>[
    ['id'=>'east','altitude_degrees'=>'0','azimuth_degrees'=>'90','distance_km'=>null],
    ['id'=>'north','altitude_degrees'=>'0','azimuth_degrees'=>'0','distance_km'=>null],
    ['id'=>'west','altitude_degrees'=>'0','azimuth_degrees'=>'270','distance_km'=>null],
    ['id'=>'south','altitude_degrees'=>'0','azimuth_degrees'=>'180','distance_km'=>null]]]);
$mixedRows=$inverse($mixed)['directions'];
foreach($mixed['directions'] as $i=>$direction) {
    $single=$inverse(array_replace($mixed,['directions'=>[$direction]]))['directions'][0];
    ac_check($mixedRows[$i]===$single,'Mixed inverse batch equals scalar direction');
}
ac_check($mixedRows[1]['right_ascension_degrees']===null&&$mixedRows[3]['right_ascension_degrees']===null,'Axial inverse RA remains null');
$bad=$inv;$bad['directions'][0]['altitude_degrees']='0';ac_reject(fn()=>$inverse($bad));
ac_reject(fn()=>$inverse(array_replace($inv,['mode'=>'topocentric-geometric'])));
echo "ASTRO_LOCAL_EQUATORIAL_ROUNDTRIPS=PASS cases=$roundTrips\n";
foreach(['earth_orientation','celestial_transform','local_to_equatorial','visibility_sample'] as $name)
    ac_check(cms_core_api_definitions()['block.astronomy.'.$name]['version']===1&&
        !isset(cms_core_api_definitions()['block.astronomy.'.$name]['calculation']),'Private physical operation version');
