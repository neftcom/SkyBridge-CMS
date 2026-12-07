<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
function track_check(bool $ok,string $label): void {if(!$ok) throw new LogicException($label);}
function track_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException $e){return;}throw new LogicException('Expected track input rejection');}
$polar=['center_x'=>'100','center_y'=>'100','points'=>[['angle_degrees'=>'90','radius'=>'20'],
    ['angle_degrees'=>'0','radius'=>'50'],['angle_degrees'=>'-90','radius'=>'40'],['angle_degrees'=>'180','radius'=>'0']]];
$r=cms_core_api_call('block.geometry.polar_points',$polar,null,1);
track_check($r['points']===[['x'=>'100','y'=>'80'],['x'=>'150','y'=>'100'],['x'=>'100','y'=>'140'],
    ['x'=>'100','y'=>'100']],'Shared variable-radius polar display geometry');
$bad=$polar;$bad['points'][0]['radius']='-1';
track_reject(fn()=>cms_core_api_call('block.geometry.polar_points',$bad,null,1));
$in=['start_utc'=>946728000,'end_utc'=>946728000+7201,'step_seconds'=>3600,
    'bodies'=>['sun','moon'],'mode'=>'topocentric-geometric',
    'observer'=>['latitude'=>'51.5','longitude'=>'0','height_m'=>'20']];
track_reject(fn()=>cms_core_api_call('block.astronomy.observer_track',array_replace($in,['step_seconds'=>1]),null,1));
track_reject(fn()=>cms_core_api_call('block.astronomy.observer_track',array_replace($in,['end_utc'=>$in['start_utc']]),null,1));
track_reject(fn()=>cms_core_api_call('block.astronomy.observer_track',array_replace($in,['bodies'=>['sun','sun']]),null,1));
require_once dirname(__DIR__).'/system/core/visualizer/sky-request.php';
$form=['sky_start'=>'2000-01-01T12:00','sky_hours'=>'2','sky_minutes'=>'60','sky_latitude'=>'51.5',
    'sky_longitude'=>'0','sky_height_m'=>'20','sky_mode'=>'topocentric-geometric','sky_bodies'=>['sun','moon']];
$parsed=cms_visualizer_sky_request($form);
track_check($parsed['start_utc']===946728000&&$parsed['end_utc']===946735200&&$parsed['step_seconds']===3600&&
    $parsed['observer']===$in['observer'],'Explicit UTC and observer request');
foreach([['sky_start'=>'2000-02-30T12:00'],['sky_start'=>'2000-01-01T12:00+02:00'],['sky_latitude'=>'91'],
    ['sky_longitude'=>[]],['sky_height_m'=>'-10001'],['sky_bodies'=>['moon','moon']],
    ['sky_bodies'=>['earth']],['sky_hours'=>'24','sky_minutes'=>'10','sky_bodies'=>cms_visualizer_sky_bodies()]] as $bad)
    track_reject(fn()=>cms_visualizer_sky_request(array_replace($form,$bad)));
$digest=str_repeat('a',64);
track_check(cms_visualizer_sky_terrain_request($form,$parsed)===null,'Ideal horizon is explicit default');
$selection=cms_visualizer_sky_terrain_request($form+['sky_terrain_sha256'=>$digest,'sky_terrain_radius'=>'1000'],$parsed);
track_check($selection===['sha256'=>$digest,'radius_m'=>'1000'],'Select installed terrain by digest');
$grid=cms_visualizer_sky_terrain_grid('20000');
track_check(count($grid['azimuths_degrees'])===72&&count($grid['distances_m'])===16&&
    end($grid['distances_m'])==='20000','Bounded sampling budget');
foreach([['sky_terrain_sha256'=>'../terrain.json'],['sky_terrain_sha256'=>[$digest]],
    ['sky_terrain_sha256'=>$digest,'sky_terrain_radius'=>'500000']] as $bad)
    track_reject(fn()=>cms_visualizer_sky_terrain_request($form+$bad,$parsed));
track_reject(fn()=>cms_visualizer_sky_terrain_request($form+['sky_terrain_sha256'=>$digest],
    array_replace($parsed,['mode'=>'geocentric'])));
track_reject(fn()=>cms_visualizer_sky_terrain_request($form+['sky_terrain_sha256'=>$digest],
    array_replace($parsed,['observer'=>['latitude'=>'90','longitude'=>'0','height_m'=>'20']])));
echo "ASTRO_OBSERVER_TRACK_CONTRACT=PASS\n";
(static function():void {require __DIR__.'/astro-sky-visualizer.php';})();
if(($argv[1]??'')==='provider') {
    $r=cms_core_api_call('block.astronomy.observer_track',$in,null,1);
    track_check($r['epochs']===3&&count($r['tracks'])===2&&$r['tracks'][0]['id']==='sun'&&$r['tracks'][1]['id']==='moon',
        'Two ordered tracks, shared sample epochs');
    foreach([0,1,2] as $i) {
        $utc=$in['start_utc']+$i*3600;
        $single=cms_core_api_call('block.astronomy.observer_directions',['utc'=>$utc,'bodies'=>$in['bodies'],
            'mode'=>$in['mode'],'observer'=>$in['observer']],null,1);
        foreach($r['tracks'] as $j=>$track) {
            $row=$single['local']['directions'][$j];unset($row['id']);
            track_check($track['samples'][$i]===['utc'=>$utc]+$row,'Exact local direction parity');
        }
        track_check($r['engine']===$single['engine'],'One verified ephemeris identity');
    }
    $options=['title'=>'Actual sampled sky','description'=>'Verified provider','size'=>400,
        'minimum_altitude_degrees'=>'-60','maximum_horizon_gap_degrees'=>'10','cardinal_labels'=>['N','E','S','W'],
        'series'=>[['id'=>'sun','label'=>'Sun','color'=>'#bb7722'],['id'=>'moon','label'=>'Moon','color'=>'#3344aa']]];
    $view=cms_visualizer_sky_preview($r,null,$options);
    track_check(count($view['links'])+$view['body_points_omitted']===6&&$view['engine']===$r['engine'],'Real sky display evidence');
    require_once dirname(__DIR__).'/system/core/visualizer/astrocartography-preview.php';
    $map=cms_core_api_call('block.astronomy.astrocartography',['utc'=>$in['start_utc'],'bodies'=>['sun'],
        'mode'=>'geocentric','latitude_limit_degrees'=>'80','samples_per_arc'=>24],null,2);
    $styles=[];foreach(['rise','set','upper_meridian','lower_meridian'] as $kind)
        $styles[]=['body'=>'sun','kind'=>$kind,'color'=>'#1166aa','stroke_width'=>'2'];
    $world=['extent'=>['south'=>'-80','north'=>'80','west'=>'-180','east'=>'180','zoom'=>0],'tile_pixels'=>256];
    $layers=cms_visualizer_astrocartography_layers($world,$map['maps'],$styles);
    track_check(count($layers['layers'])===4&&array_sum(array_column($layers['coverage'],'drawn_runs'))>0,
        'Verified provider physical loci feed shared map layers');
    $timeline=cms_visualizer_sky_timeline($r,null,$options,
        ['altitude_title'=>'Altitude (degrees)','elapsed_seconds'=>'Elapsed seconds','description'=>'Verified provider']);
    track_check(count($timeline['timeline']['frames'])===3&&$timeline['engine']===$r['engine'],'Verified provider shared time cursor');
    echo "ASTRO_OBSERVER_TRACK_PROVIDER=PASS\n";
}
