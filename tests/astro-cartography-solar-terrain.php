<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('ac_check')) exit(2);
// Exact periodic triangular altitude fixture, with threshold contacts at
// epoch and epoch+43200. The period derives from crossings, not civil hours.
$epoch=946728000;
$triangle=static function(int $utc)use($epoch):float {
    $p=(($utc-$epoch)%86400+86400)%86400;
    return $p<=43200?min($p,43200-$p)/3600.0:-min($p-43200,86400-$p)/3600.0;
};
foreach([21600=>'day',64800=>'night'] as $offset=>$period) {
    $seen=[];
    $solar=cms_astronomy_solar_period_scan(static function(int $utc)use($triangle,&$seen):float {
        if(isset($seen[$utc])) throw new LogicException('Duplicate solar period sample');
        $seen[$utc]=true;return $triangle($utc);
    },$epoch+$offset,0.0);
    $lo=$epoch+($period==='day'?0:43200);$hi=$lo+43200;
    ac_check($solar['state']==='bounded'&&$solar['coverage']==='sampled-crossings-only'&&
        $solar['evaluations']===count($seen)&&$solar['intervals']===[['period'=>$period,
            'start_bracket'=>['from_epoch'=>$lo,'to_epoch'=>$lo],
            'end_bracket'=>['from_epoch'=>$hi,'to_epoch'=>$hi]]],'Solar period from adjacent contacts');
}
foreach([0,43200] as $offset) {
    $r=cms_astronomy_solar_period_scan($triangle,$epoch+$offset,0.0);
    ac_check($r['state']==='boundary-indeterminate'&&$r['intervals']===[],'Exact solar contact withheld');
}
foreach([10.0,-10.0] as $alt) {
    $r=cms_astronomy_solar_period_scan(static fn(int $utc):float=>$alt,$epoch,0.0);
    ac_check($r['state']==='unbounded'&&$r['intervals']===[],'Polar or missing boundaries withheld');
}
$r=cms_astronomy_solar_period_scan(static fn(int $utc):float=>$utc<$epoch?-1.0:1.0,$epoch+100,0.0);
ac_check($r['state']==='unbounded'&&$r['intervals']===[],'One crossing is insufficient');
ac_reject(fn()=>cms_astronomy_solar_period_scan(static fn(int $utc):float=>NAN,$epoch,0.0));
ac_check(!isset(cms_core_api_definitions()['block.astronomy.solar_period']['calculation']),'Private solar period');
echo "ASTRO_SOLAR_PERIOD=PASS\n";

// A synthetic common-epoch alignment and a clear offset. This is a
// boundary preview, not a closed footprint or a physical eclipse claim.
$fixture=$shadow;$fixture['positions'][1]['distance_km']='370000';
$preview=cms_astronomy_solar_shadow_contours_from_sample($fixture,695700000.0,1737400.0,24);
ac_check($preview['coverage']==='boundary-preview-only'&&$preview['surface']['samples_per_cone']===24,'Solar contour model identity');
foreach($preview['surface']['contours'] as $cone) foreach($cone['rays'] as $ray) {
    ac_check($ray['state']==='hit'&&count($ray['points'])===1,'Aligned solar boundary sample');
    ac_near((float)$ray['points'][0]['height_m'],0.0,0.001,'Solar boundary surface residual');
}
$fixture['positions'][1]['right_ascension_degrees']='90';
$miss=cms_astronomy_solar_shadow_contours_from_sample($fixture,695700000.0,1737400.0,24);
foreach($miss['surface']['contours'] as $cone) foreach($cone['rays'] as $ray)
    ac_check($ray['state']==='disjoint'&&$ray['points']===[],'Unobserved shadow ray not fabricated');
ac_check(!isset(cms_core_api_definitions()['block.astronomy.solar_shadow_contours']['calculation']),'Private solar contour operation');
echo "ASTRO_SOLAR_SHADOW_CONTOURS=PASS\n";

// Astronomy forwards only physical parameters to Position and exposes
// its separately identified display path model.
$fixture=$shadow;$fixture['positions'][1]['distance_km']='370000';
$refined=cms_astronomy_solar_shadow_contours_from_sample($fixture,695700000.0,1737400.0,24,3);
ac_check($refined['coverage']==='boundary-preview-only'&&$refined['surface']['coverage']==='sampled-transition-refinement-only'&&
    $refined['surface']['path_model']==='sampled-linear-lonlat-preview'&&$refined['surface']['refinement_depth']===3,'Refined solar boundary preview');
foreach($refined['surface']['contours'] as $cone)
    ac_check(count($cone['rays'])===24&&$cone['evaluations']===24&&$cone['transition_brackets']===[]&&count($cone['paths'])===1,
        'Aligned contour keeps shared raw sample and display path');
ac_check(!isset(cms_core_api_definitions()['block.astronomy.solar_shadow_contours_refined']['calculation']),'Private refined contour');
echo "ASTRO_REFINED_SOLAR_CONTOURS=PASS\n";

// Synthetic local-disc geometry uses binary-exact radii and separations.
// The classification and unrounded membership are distinct.
$localFixture=static function(float $sep,float $sr,float $mr,float $alt,?string $front='moon'):array {
    return ['discs'=>[
        ['body'=>'sun','semidiameter_degrees'=>cms_astronomy_decimal($sr),'altitude_degrees'=>cms_astronomy_decimal($alt)],
        ['body'=>'moon','semidiameter_degrees'=>cms_astronomy_decimal($mr),'altitude_degrees'=>cms_astronomy_decimal($alt)]],
        'pairs'=>[['foreground_body'=>$front,'separation_degrees'=>cms_astronomy_decimal($sep)]+
            cms_astronomy_disc_relation($sep,$sr,$mr)]];
};
foreach([[0.75,0.25,0.375,'none-in-model'],[0.375,0.25,0.375,'partial-candidate'],
    [0.0625,0.25,0.375,'total-candidate'],[0.0625,0.375,0.25,'annular-candidate'],
    [0.625,0.25,0.375,'near-contact-or-coincident'],[0.0,0.25,0.25,'near-contact-or-coincident']] as [$sep,$sr,$mr,$phase]) {
    $r=cms_astronomy_solar_local_geometry($localFixture($sep,$sr,$mr,10.0));
    $states=array_column($r['predicates'],'active','id');
    ac_check($r['phase']===$phase&&$r['solar_horizon_state']==='disc-above'&&
        $states['external']===($sep<=$sr+$mr)&&!($states['total']&&$states['annular']),'Local disc phase and raw states');
}
foreach([[-1.0,'disc-below',false],[0.0,'disc-straddles-horizon',true],[0.25,'near-horizon',true],
    [-0.25,'near-horizon',true],[1.0,'disc-above',true]] as [$alt,$state,$above]) {
    $r=cms_astronomy_solar_local_geometry($localFixture(0.0625,0.25,0.375,$alt));
    $states=array_column($r['predicates'],'active','id');
    ac_check($r['solar_horizon_state']===$state&&$states['sun-upper-limb']===$above&&
        $states['total']&&$states['total-above']===$above,'Horizon separate from local physical phase');
}
ac_reject(fn()=>cms_astronomy_solar_local_geometry($localFixture(0.0625,0.25,0.375,10.0,null)));
$epoch=946728000;$seen=[];
$localScan=cms_astronomy_solar_local_scan($epoch,$epoch+101,20,
    static function(int $utc)use($epoch,$localFixture,&$seen):array {
        if(isset($seen[$utc])) throw new LogicException('Duplicate solar local sample');
        $seen[$utc]=true;$x=$utc-$epoch;
        return cms_astronomy_solar_local_geometry($localFixture(abs($x-50)/64.0,0.25,0.375,($x-50)/64.0-0.25));
    });
$rows=array_column($localScan['contacts']['targets'],null,'id');
ac_check($localScan['physical_evaluations']===count($seen)&&$localScan['contacts']['evaluations']===count($seen),'Shared local physical evaluation budget');
foreach([['external',10,91,'C1','C4'],['total',42,59,'C2','C3'],
    ['external-above',50,91,null,null],['total-above',50,59,null,null]] as [$id,$from,$to,$c1,$c2]) {
    $events=$rows[$id]['events'];$interval=$rows[$id]['intervals'][0];
    ac_check(count($events)===2&&$events[0]['to_utc']===$epoch+$from&&$events[1]['to_utc']===$epoch+$to&&
        $events[0]['candidate_contact']===$c1&&$events[1]['candidate_contact']===$c2&&
        $interval['sampled_span_seconds']===$to-$from,'Local phase and horizon intersection '.$id);
}
ac_check($rows['annular']['events']===[]&&$rows['annular-above']['intervals']===[],'No fabricated annular phase');
foreach(['solar_local_sample','solar_local_window'] as $name)
    ac_check(!isset(cms_core_api_definitions()['block.astronomy.'.$name]['calculation']),'Private local solar operation');
echo "ASTRO_SOLAR_LOCAL_CIRCUMSTANCES=PASS\n";

// Area and diameter measures are not interchangeable. The same geometry
// below the horizon retains whole-disc area, not observed obscuration.
foreach([[0.0,0.25,0.5,1.0,1.0,2.0],[0.0,0.5,0.25,0.25,0.5,0.5],
    [0.25,0.25,0.25,(2*M_PI/3-sqrt(3)/2)/M_PI,0.5,1.0],
    [0.75,0.25,0.25,0.0,0.0,1.0]] as [$sep,$sr,$mr,$area,$linear,$ratio]) {
    $q=$localFixture($sep,$sr,$mr,-10.0);$q['pair']=$q['pairs'][0];
    $r=cms_astronomy_solar_obscuration_from_sample($q);
    ac_check($r['model']==='planar-angular-disc-preview-v1'&&$r['horizon_clipping']==='not-computed'&&
        $r['photometry']==='not-computed','Explicit area approximation');
    ac_near((float)$r['solar_obscured_area_fraction'],$area,1e-13,'Solar area fraction');
    ac_near((float)$r['solar_covered_diameter_fraction'],$linear,1e-13,'Covered diameter fraction');
    ac_near((float)$r['moon_to_sun_diameter_ratio'],$ratio,1e-13,'Moon to Sun diameter ratio');
}
ac_check(!isset(cms_core_api_definitions()['block.astronomy.solar_local_obscuration']['calculation']),'Private obscuration API');
echo "ASTRO_SOLAR_OBSCURATION=PASS\n";

// Terrain transitions: unknown midpoint invalidates a crossing rather
// than treating it as below terrain. Multiple appearances are retained.
$terrainEpoch=1700000000;
$terrainScan=static fn(callable $f):array=>cms_astronomy_terrain_solar_scan($terrainEpoch,$terrainEpoch+241,60,
    static fn(int $t)=>$f($t-$terrainEpoch));
$r=$terrainScan(static fn(int $t):bool=>($t>=30&&$t<90)||$t>=150);
ac_check($r['state']==='sampled-complete'&&array_column($r['events'],'kind')===
    ['appearance','disappearance','appearance'],'Multiple terrain crossings');
ac_check(array_column($r['events'],'to_epoch')===[$terrainEpoch+30,$terrainEpoch+90,$terrainEpoch+150],
    'One-second terrain brackets');
$r=$terrainScan(static fn(int $t):?bool=>$t===30?null:$t>=30);
ac_check($r['state']==='sampled-partial'&&$r['events']===[]&&
    $r['gaps'][0]['reason']==='unknown-refinement-sample','Unknown refinement cannot invent crossing');
$r=$terrainScan(static fn(int $t):?bool=>$t===60?null:$t>=60);
ac_check($r['events']===[]&&count($r['gaps'])===2,'No crossing over unknown coarse sample');
$r=$terrainScan(static fn(int $t):?bool=>null);
ac_check($r['state']==='unavailable'&&$r['initial_above']===null,'No available horizon');
echo "ASTRO_TERRAIN_SOLAR_SCAN=PASS\n";

// Compare the prepared lookup with the original ordered scalar traversal.
// Include wraparound, near-ray tolerance, partial and missing DEM samples.
{
    $makeProfile=static function(int $n,float $offset,bool $partial):array {
        $rays=[];
        for($i=0;$i<$n;++$i) $rays[]=['azimuth_degrees'=>sprintf('%.17H',$offset+$i*360.0/$n),
            'state'=>$partial&&$i%7===3?'sampled-partial':'sampled-complete',
            'maximum_sampled_altitude_degrees'=>sprintf('%.17H',sin($i*0.7)*25.0)];
        return ['observer_surface_state'=>'ok','state'=>$partial?'sampled-partial':'sampled-complete','rays'=>$rays];
    };
    $profiles=[];
    foreach([2,36,90,180] as $n) foreach([0.0,0.5] as $offset) foreach([false,true] as $partial)
        $profiles[]=$makeProfile($n,$offset,$partial);
    $close=$makeProfile(36,0.5,false);$close['rays'][2]['azimuth_degrees']='10.50000000005';$profiles[]=$close;
    $unordered=$makeProfile(36,0.5,false);[$unordered['rays'][1],$unordered['rays'][2]]=[$unordered['rays'][2],$unordered['rays'][1]];$profiles[]=$unordered;
    $missing=$makeProfile(36,0.5,true);$missing['observer_surface_state']='nodata';$profiles[]=$missing;
    $below=$makeProfile(36,0.5,false);$below['state']='observer-below-sampled-surface';$profiles[]=$below;
    $empty=$makeProfile(36,0.0,false);$empty['rays']=[];$profiles[]=$empty;
    $one=$makeProfile(36,0.0,false);$one['rays']=array_slice($one['rays'],0,1);$profiles[]=$one;
    $checks=0;
    foreach($profiles as $profile) foreach([0.5,2.0,4.0,10.0,360.0] as $gap) {
        $read=cms_astronomy_sampled_horizon_prepare($profile,$gap);
        $queries=[null,'-1','0','0.00000000001','359.99999999999','360','361'];
        foreach($profile['rays'] as $ray) foreach([-2e-10,-5e-11,0.0,5e-11,2e-10] as $delta)
            $queries[]=sprintf('%.17H',(float)$ray['azimuth_degrees']+$delta);
        for($i=0;$i<1440;++$i) $queries[]=sprintf('%.17H',fmod($i*137.507764,360.0));
        foreach($queries as $q) {
            $a=cms_astronomy_sampled_horizon($profile,$q,$gap);$b=$read($q);
            ac_check($a===null?$b===null:($b!==null&&pack('d',$a)===pack('d',$b)),
                'Prepared horizon exact parity '.$q.' gap='.$gap);
            ++$checks;
        }
    }
    $profile=$makeProfile(180,0.5,true);$read=cms_astronomy_sampled_horizon_prepare($profile,3.0);
    $scalarScan=$terrainScan(static function(int $t)use($profile):?bool {
        $h=cms_astronomy_sampled_horizon($profile,sprintf('%.17H',$t*1.49),3.0);
        return $h===null?null:0.0>$h;
    });
    $preparedScan=$terrainScan(static function(int $t)use($read):?bool {
        $h=$read(sprintf('%.17H',$t*1.49));return $h===null?null:0.0>$h;
    });
    ac_check($scalarScan===$preparedScan,'Prepared horizon preserves transition brackets and unknown gaps');
    echo 'ASTRO_TERRAIN_HORIZON_LOOKUP=PASS checks='.$checks.' profiles='.count($profiles)."\n";
    if(in_array('--benchmark-horizon',$_SERVER['argv']??[],true)) {
        $queries=[];for($i=0;$i<1440;++$i)$queries[]=sprintf('%.17H',fmod($i*137.507764,360.0));
        foreach([36,90,180] as $n) {
            $profile=$makeProfile($n,0.5,true);$gap=10.0;
            $run=static function(bool $prepared,int $rounds)use($profile,$gap,$queries):array {
                $start=hrtime(true);$sum=0.0;$known=0;
                for($i=0;$i<$rounds;++$i) {
                    $read=$prepared?cms_astronomy_sampled_horizon_prepare($profile,$gap):
                        static fn(?string $az):?float=>cms_astronomy_sampled_horizon($profile,$az,$gap);
                    foreach($queries as $q) { $v=$read($q);if($v!==null){$sum+=$v;++$known;} }
                }
                return [(hrtime(true)-$start)/1e6,$sum,$known];
            };
            $run(false,2);$run(true,2);$before=[];$after=[];
            for($i=0;$i<7;++$i) {
                if($i%2){$b=$run(true,20);$a=$run(false,20);}else{$a=$run(false,20);$b=$run(true,20);}
                ac_check($a[1]===$b[1]&&$a[2]===$b[2],'Horizon benchmark parity');
                $before[]=$a[0];$after[]=$b[0];
            }
            sort($before);sort($after);$a=$before[3];$b=$after[3];
            echo 'ASTRO_TERRAIN_HORIZON_BENCHMARK='.json_encode(['rays'=>$n,'queries'=>count($queries),'rounds'=>20,
                'repetitions'=>7,'php'=>PHP_VERSION,'before_ms'=>$a,'after_ms'=>$b,'reduction_percent'=>100*(1-$b/$a)])."\n";
        }
    }
}


// Analytical incidence independent of a provider: horizontal ground,
// slope facing the light and back-facing slope. The normal is unexaggerated.
$local=['altitude_degrees'=>'30','azimuth_degrees'=>'90','enu_unit'=>[cms_astronomy_decimal(sqrt(3)/2),'0','0.5']];
$flat=cms_astronomy_terrain_incidence(['east_gradient'=>'0','north_gradient'=>'0'],$local);
ac_near((float)$flat['incidence_cosine'],0.5,1e-12,'Horizontal solar incidence');
$facing=cms_astronomy_terrain_incidence(['east_gradient'=>'-1','north_gradient'=>'0'],$local);
$away=cms_astronomy_terrain_incidence(['east_gradient'=>'1','north_gradient'=>'0'],$local);
ac_near((float)$facing['incidence_cosine'],(sqrt(3)/2+0.5)/sqrt(2),1e-12,'Slope toward Sun');
ac_check((float)$away['incidence_cosine']<0&&(float)$away['unoccluded_projected_factor']===0.0,
    'Back-facing slope has zero direct projected factor');
foreach(['terrain_region_visibility_sample','terrain_region_solar_window','terrain_region_solar_incidence'] as $name)
    ac_check(!isset(cms_core_api_definitions()['block.astronomy.'.$name]['calculation']),'Regional solar API remains internal');
echo "ASTRO_TERRAIN_SOLAR_INCIDENCE=PASS\n";

// Distinguish known occlusion from no-data or unresolved contacts. A
// back-facing surface receives no direct projected factor even without a ray.
$cell=['state'=>'ok','unoccluded_projected_factor'=>'0.5'];
foreach(['sampled-clear'=>'0.5','sampled-obstructed'=>'0','unknown'=>null,'sampled-contact'=>null] as $state=>$factor) {
    $out=cms_astronomy_terrain_shadow_cell($cell,['state'=>$state,'peak_window_indices'=>[0]]);
    ac_check($out['shadow_state']===$state&&$out['sampled_direct_factor']===$factor&&$out['peak_window_indices']===[0],
        'Shadow factor and provenance '.$state);
}
ac_check(cms_astronomy_terrain_shadow_cell(['state'=>'ok','unoccluded_projected_factor'=>'0'],null)['shadow_state']==='back-facing',
    'Back-facing is distinct from an observed obstruction');
ac_check(cms_astronomy_terrain_shadow_cell(['state'=>'nodata','unoccluded_projected_factor'=>null],null)['sampled_direct_factor']===null,
    'Unknown native cell cannot invent direct light');
ac_check(!isset(cms_core_api_definitions()['block.astronomy.terrain_region_solar_shadows']['calculation']),
    'Solar shadows remain an internal API');
echo "ASTRO_TERRAIN_SOLAR_SHADOWS=PASS\n";

// Midpoint durations are estimates with independent unknown weights.
$bins=cms_astronomy_terrain_solar_time_bins(946728000,946728125,60);
ac_check($bins===[['start_utc'=>946728000,'end_utc_exclusive'=>946728060,'sample_utc'=>946728030],
    ['start_utc'=>946728060,'end_utc_exclusive'=>946728120,'sample_utc'=>946728090],
    ['start_utc'=>946728120,'end_utc_exclusive'=>946728125,'sample_utc'=>946728122]],'Exact half-open midpoint bin partition');
$cell=['samples'=>[['sampled_direct_factor'=>'0.5'],['sampled_direct_factor'=>'0'],['sampled_direct_factor'=>null]]];
$duration=cms_astronomy_terrain_solar_duration_cell($cell,$bins);
ac_check($duration['sampled_lit_bin_seconds']===60&&$duration['sampled_dark_bin_seconds']===60&&
    $duration['unknown_bin_seconds']===5&&$duration['known_bins']===2&&$duration['sampled_lit_fraction']===null&&
    (float)$duration['known_bin_projected_seconds']===30.0,'Unknown duration is not dark or extrapolated');
$cell['samples'][2]['sampled_direct_factor']='1';
$complete=cms_astronomy_terrain_solar_duration_cell($cell,$bins);
ac_near((float)$complete['sampled_lit_fraction'],65/125,1e-12,'Complete sampled lit fraction');
ac_check($complete['unknown_bin_seconds']===0&&(float)$complete['known_bin_projected_seconds']===35.0,'Short last bin weighted correctly');
foreach([[0,60],[86401,3600],[60,59],[60,3601],[86400,60]] as [$length,$step])
    ac_reject(fn()=>cms_astronomy_terrain_solar_time_bins(946728000,946728000+$length,$step));
cms_astronomy_terrain_solar_bin_budget(4,48,32);
foreach([[17,1,1],[4,96,1],[4,48,128],[1,1,0]] as [$c,$t,$r])
    ac_reject(fn()=>cms_astronomy_terrain_solar_bin_budget($c,$t,$r));
ac_check(!isset(cms_core_api_definitions()['block.astronomy.terrain_region_solar_duration']['calculation']),
    'Solar duration stays internal');
echo "ASTRO_TERRAIN_SOLAR_DURATION_BINS=PASS\n";

// Fixed native cell observers and the common equatorial vector may be
// reused, but the per-cell parallax, slope, and unknown state must not change.
$metricCells=[];
foreach([['0','0','0','0','0'],['51.5','179.999','120','0.5','-0.25'],
    ['51.5','-179.999','-20','-0.5','0.25'],['-89.99','90','500','0','1'],
    ['89.99','-90','100','1','0']] as $i=>[$lat,$lon,$h,$east,$north]) {
    $metricCells[]=['row'=>0,'column'=>$i,'window_index'=>0,'center'=>['latitude'=>$lat,'longitude'=>$lon],
        'state'=>'ok','center_height_m'=>$h,'east_gradient'=>$east,'north_gradient'=>$north,
        'slope_degrees'=>'0','aspect_degrees'=>null];
}
foreach(['nodata','unavailable-window'] as $state) $metricCells[]=array_replace($metricCells[0],
    ['column'=>count($metricCells),'state'=>$state,'center_height_m'=>null,'east_gradient'=>null,'north_gradient'=>null]);
$metrics=['cells'=>$metricCells,'references'=>[],'viewport'=>[],'total_cells'=>count($metricCells),
    'available_cells'=>5,'state'=>'partial'];
$prepared=cms_astronomy_terrain_incidence_prepare($metrics);
ac_check(count($prepared)===5&&array_keys($prepared)===[0,1,2,3,4],'Only available native cell observers prepared');
$checks=1;
foreach(['0','45','90','180','270','359.99'] as $gast) foreach(['-23.4','0','23.4'] as $dec) {
    $sun=['right_ascension_degrees'=>'15.5','declination_degrees'=>$dec,'distance_km'=>'149000000'];
    $sample=['positions'=>[$sun],'gast_degrees'=>$gast,'engine'=>['provider'=>'fixture'],'utc'=>1700000000];
    $frame=cms_astronomy_terrain_incidence_at($metrics,$sample,$prepared);
    ac_check($frame===cms_astronomy_terrain_incidence_at($metrics,$sample),'Prepared and standalone frame identity');++$checks;
    foreach($metricCells as $i=>$c) {
        $row=$frame['cells'][$i];
        if($c['state']==='ok') {
            $obs=$c['center']+['height_m'=>$c['center_height_m']];
            $local=$localRun(['observer'=>$obs,'mode'=>'topocentric-geometric','gast_degrees'=>$gast,
                'directions'=>[['id'=>'sun']+$sun]])['directions'][0];
            $expected=cms_astronomy_terrain_incidence($c,$local);
            ac_check(array_intersect_key($row,$expected)===$expected,'Per-cell solar projection must match scalar API');
        }else ac_check($row['state']===$c['state']&&$row['solar_altitude_degrees']===null&&
            $row['solar_azimuth_degrees']===null&&$row['unoccluded_projected_factor']===null,'Unknown remains unknown');
        ++$checks;
    }
}
$missing=array_replace($metrics,['cells'=>array_slice($metricCells,5),'total_cells'=>2,'available_cells'=>0,'state'=>'unavailable']);
ac_check(cms_astronomy_terrain_incidence_prepare($missing)===[],'No observers for fully missing terrain');++$checks;
ac_check(cms_astronomy_terrain_incidence_at($missing,$sample)['available_cells']===0,'No invented solar cells');++$checks;
$invalid=$sample;$invalid['positions'][0]['distance_km']='1';
ac_reject(fn()=>cms_astronomy_terrain_incidence_at($metrics,$invalid,$prepared));++$checks;
echo "ASTRO_TERRAIN_SOLAR_PREPARATION=PASS checks=$checks\n";
