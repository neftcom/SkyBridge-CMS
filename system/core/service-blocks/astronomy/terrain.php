<?php
// SPDX-License-Identifier: MIT

// A candidate horizon ordinate between adjacent complete radial samples.
// A finite radial range and an angular interpolation cannot certify that
// the intervening unsampled terrain is unobstructed.
function cms_astronomy_sampled_horizon(array $profile,?string $azimuth,float $maxGap): ?float {
    if($azimuth===null||$profile['observer_surface_state']!=='ok'||
        $profile['state']==='observer-below-sampled-surface'||count($profile['rays'])<2) return null;
    $az=(float)$azimuth;$rays=$profile['rays'];$n=count($rays);
    foreach($rays as $i=>$a) {
        $x=(float)$a['azimuth_degrees'];
        if(abs($az-$x)<=1e-10)
            return $a['state']==='sampled-complete'?(float)$a['maximum_sampled_altitude_degrees']:null;
        $next=$rays[($i+1)%$n];$y=(float)$next['azimuth_degrees'];
        if($i===$n-1) $y+=360.0;
        $q=$az;if($q<$x&&$i===$n-1) $q+=360.0;
        if($q<=$x||$q>=$y) continue;
        if($y-$x>$maxGap||$a['state']!=='sampled-complete'||$next['state']!=='sampled-complete') return null;
        $v=(float)$a['maximum_sampled_altitude_degrees'];
        return $v+((float)$next['maximum_sampled_altitude_degrees']-$v)*($q-$x)/($y-$x);
    }
    return null;
}
// Prepare a request-local horizon lookup for repeated UTC samples. The
// Position block supplies ascending rays. Keep the scalar path for unusual
// profiles (including adjacent rays within the original equality tolerance).
function cms_astronomy_sampled_horizon_prepare(array $profile,float $maxGap): Closure {
    if($profile['observer_surface_state']!=='ok'||$profile['state']==='observer-below-sampled-surface'||count($profile['rays'])<2)
        return static fn(?string $azimuth):?float=>null;
    $angles=[];$heights=[];$previous=null;
    foreach($profile['rays'] as $ray) {
        $x=(float)$ray['azimuth_degrees'];
        if(!is_finite($x)||$x<0.0||$x>=360.0||($previous!==null&&$x-$previous<=2e-10))
            return static fn(?string $azimuth):?float=>cms_astronomy_sampled_horizon($profile,$azimuth,$maxGap);
        $angles[]=$previous=$x;
        $heights[]=$ray['state']==='sampled-complete'?(float)$ray['maximum_sampled_altitude_degrees']:null;
    }
    $n=count($angles);$last=$n-1;
    return static function(?string $azimuth)use($profile,$maxGap,$angles,$heights,$last):?float {
        if($azimuth===null) return null;
        $az=(float)$azimuth;
        if(!is_finite($az)||$az<0.0||$az>=360.0)
            return cms_astronomy_sampled_horizon($profile,$azimuth,$maxGap);
        // The scalar traversal visits the first ray before the wraparound
        // interval. Preserve its equality test, even just below that ray.
        if(abs($az-$angles[0])<=1e-10) return $heights[0];
        if($az<$angles[0]) $i=$last;
        else {
            // Locate the greatest sampled azimuth <= the query. A query
            // just below the next ray remains in the previous interval,
            // exactly as in the original ordered traversal.
            $lo=0;$hi=$last;
            while($lo<$hi) {
                $mid=$lo+intdiv($hi-$lo+1,2);
                if($angles[$mid]<=$az) $lo=$mid;else $hi=$mid-1;
            }
            $i=$lo;
        }
        $x=$angles[$i];
        if(abs($az-$x)<=1e-10) return $heights[$i];
        $j=$i===$last?0:$i+1;$y=$angles[$j];
        if($i===$last) $y+=360.0;
        $q=$az;if($q<$x&&$i===$last) $q+=360.0;
        if($q<=$x||$q>=$y||$y-$x>$maxGap||$heights[$i]===null||$heights[$j]===null) return null;
        $v=$heights[$i];
        return $v+($heights[$j]-$v)*($q-$x)/($y-$x);
    };
}
function cms_astronomy_terrain_visibility_sample(array $in): array {
    if($in['mode']!=='topocentric-geometric') throw new CmsAstronomyInput('terrain_visibility_mode');
    $gap=cms_astronomy_window_angle($in['maximum_azimuth_gap_degrees']);
    if($gap<=0.0||$gap>10.0) throw new CmsAstronomyInput('terrain_visibility_gap');
    $profile=cms_astronomy_terrain_profile($in);
    $sample=cms_astronomy_visibility_sample($in);
    foreach($sample['directions'] as &$row) {
        $h=cms_astronomy_sampled_horizon($profile,$row['azimuth_degrees'],$gap);
        $clearance=$h===null?null:(float)$row['altitude_degrees']-$h;
        $row['sampled_horizon_degrees']=$h===null?null:cms_astronomy_decimal($h);
        $row['sampled_clearance_degrees']=$clearance===null?null:cms_astronomy_decimal($clearance);
        $row['passes_sampled_terrain_filter']=$clearance===null?null:($clearance>0.0&&$row['passes_geometry_filter']);
    }
    unset($row);
    return ['algorithm'=>'sampled-topocentric-terrain-filter-v1','coverage'=>'sampled-rays-interpolated-only',
        'maximum_azimuth_gap_degrees'=>cms_astronomy_decimal($gap),'profile'=>$profile,'sample'=>$sample];
}

// Calculate the profile once for the exact observer through the declared
// dependency. No client-supplied or foreign profile is accepted.
function cms_astronomy_terrain_profile(array $in): array {
    $keys=['observer','azimuths_degrees','distances_m'];
    if(isset($in['region'])) return cms_core_api_call('block.position.terrain_region_horizon',
        array_intersect_key($in,array_flip(array_merge($keys,
            ['region','anchor_longitude','window_rows','window_columns','tiles']))),null,1);
    return cms_core_api_call('block.position.terrain_horizon',
        array_intersect_key($in,array_flip(array_merge($keys,['terrain']))),null,1);
}
// Unknown-aware terrain threshold search. Only sampled opposite states
// may bracket an event. A missing intermediate sample invalidates that
// bracket; do not jump across a gap or substitute the ideal horizon.
function cms_astronomy_terrain_solar_scan(int $start,int $end,int $step,callable $sample): array {
    cms_astronomy_state_window_bounds($start,$end,$step);
    if($end-$start>172800||$step<60||$step>900)
        throw new CmsAstronomyInput('terrain_solar_window_budget');
    $cache=[];
    $read=static function(int $time)use(&$cache,$sample):?bool {
        if(!array_key_exists($time,$cache)) {
            if(count($cache)>=2048) throw new CmsAstronomyUnavailable('event_budget');
            $v=$sample($time);
            if($v!==null&&!is_bool($v)) throw new CmsAstronomyUnavailable('invalid_sampled_state');
            $cache[$time]=$v;
        }
        return $cache[$time];
    };
    $times=cms_astronomy_coarse_epochs($start,$end,$step);
    $left=$times[0];$initial=$a=$read($left);$events=[];$gaps=[];
    foreach(array_slice($times,1) as $right) {
        $b=$read($right);
        if($a===null||$b===null) {
            $gaps[]=['from_epoch'=>$left,'to_epoch'=>$right,'reason'=>'unknown-coarse-sample'];
        } elseif($a!==$b) {
            try {
                [$lo,$hi]=cms_astronomy_state_bracket($left,$right,$a,
                    static function(int $t)use($read):bool {
                        $v=$read($t);
                        if($v===null) throw new CmsAstronomyUnavailable('terrain_horizon_unknown');
                        return $v;
                    });
                $events[]=['kind'=>$b?'appearance':'disappearance','from_epoch'=>$lo,'to_epoch'=>$hi];
            } catch(CmsAstronomyUnavailable $e) {
                if($e->getMessage()!=='terrain_horizon_unknown') throw $e;
                $gaps[]=['from_epoch'=>$left,'to_epoch'=>$right,'reason'=>'unknown-refinement-sample'];
            }
        }
        $left=$right;$a=$b;
    }
    $unknown=count(array_filter($cache,static fn($v)=>$v===null));
    return ['algorithm'=>'sampled-terrain-solar-transitions-v1','coverage'=>'sampled-crossings-only',
        'start_utc'=>$start,'end_utc_exclusive'=>$end,'step_seconds'=>$step,'coarse_samples'=>count($times),
        'evaluations'=>count($cache),'unknown_samples'=>$unknown,'initial_above'=>$initial,'final_above'=>$a,
        'state'=>$unknown===count($cache)?'unavailable':($unknown>0?'sampled-partial':'sampled-complete'),
        'events'=>$events,'gaps'=>$gaps];
}
function cms_astronomy_terrain_solar_window(array $in): array {
    $start=$in['start_utc'];$end=$in['end_utc'];$step=$in['step_seconds'];
    cms_astronomy_state_window_bounds($start,$end,$step);
    if($end-$start>172800||$step<60||$step>900)
        throw new CmsAstronomyInput('terrain_solar_window_budget');
    $gap=cms_astronomy_window_angle($in['maximum_azimuth_gap_degrees']);
    if($gap<=0.0||$gap>10.0) throw new CmsAstronomyInput('terrain_visibility_gap');
    $profile=cms_astronomy_terrain_profile($in);
    $observer=$in['observer'];
    $request=['bodies'=>['sun'],'observer'=>$observer,'mode'=>'topocentric-geometric'];
    $prepared=cms_astronomy_observer_request($request);
    $provider=new CmsAstronomyCandidate();
    $horizon=cms_astronomy_sampled_horizon_prepare($profile,$gap);
    $scan=cms_astronomy_terrain_solar_scan($start,$end,$step,
        static function(int $time)use($provider,$request,$prepared,$profile,$horizon):?bool {
            if($profile['observer_surface_state']!=='ok'||$profile['state']==='observer-below-sampled-surface')
                return null;
            $sample=cms_astronomy_observer_sample($provider,$request+['utc'=>$time],$prepared);
            $sun=$sample['local']['directions'][0];
            $h=$horizon($sun['azimuth_degrees']);
            return $h===null?null:(float)$sun['altitude_degrees']>$h;
        });
    return ['engine'=>$provider->angularIdentity(),'observer'=>$observer,
        'convention'=>'topocentric-geometric-centre-above-sampled-terrain-v1',
        'maximum_azimuth_gap_degrees'=>cms_astronomy_decimal($gap),'profile'=>$profile,'scan'=>$scan];
}

// Solar incidence at native cell centres. Reuse one physical ephemeris
// sample at the requested epoch, but compute a topocentric ENU direction
// for each actual cell location and ellipsoidal height. No terrain-cast
// shadow, diffuse light, atmosphere, irradiance or energy model is implied.
function cms_astronomy_terrain_region_solar_incidence(array $in): array {
    cms_astronomy_utc($in['utc']);
    $keys=['region','anchor_longitude','window_rows','window_columns','tiles','viewport'];
    $metrics=cms_core_api_call('block.position.terrain_region_surface_metrics',
        array_intersect_key($in,array_flip($keys)),null,1);
    if($metrics['total_cells']>64) throw new CmsAstronomyInput('terrain_solar_incidence_budget');
    $provider=new CmsAstronomyCandidate();$sample=$provider->equatorialSample($in['utc'],['sun']);
    return cms_astronomy_terrain_incidence_at($metrics,$sample);
}
// Prepare the fixed observer origins once for a validated native viewport.
// Missing cells never acquire an observer or a physical result. This array
// belongs to the current calculation only, not a persistent location cache.
function cms_astronomy_terrain_incidence_prepare(array $metrics): array {
    $observers=[];
    foreach($metrics['cells'] as $i=>$cell) if($cell['state']==='ok')
        $observers[$i]=$cell['center']+['height_m'=>$cell['center_height_m']];
    $origins=cms_astronomy_observer_origins(array_values($observers));
    $out=[];$j=0;
    foreach($observers as $i=>$obs) $out[$i]=[$obs,...$origins[$j++]];
    return $out;
}
// Share the same native gradients and physical solar sample with temporal
// analysis. The caller has validated the requested viewport and epoch.
function cms_astronomy_terrain_incidence_at(array $metrics,array $sample,?array $prepared=null): array {
    $sun=$sample['positions'][0];
    $sky=['id'=>'sun','right_ascension_degrees'=>$sun['right_ascension_degrees'],
        'declination_degrees'=>$sun['declination_degrees'],'distance_km'=>$sun['distance_km']];
    $prepared??=cms_astronomy_terrain_incidence_prepare($metrics);
    // All observers share the solar direction at this UTC, but retain their
    // own topocentric shift, local axes and native surface gradients.
    if($prepared) [$directions,$vectors]=cms_astronomy_local_equatorial([$sky],cms_astronomy_window_angle($sample['gast_degrees']));
    $cells=[];$available=0;
    foreach($metrics['cells'] as $i=>$cell) {
        $row=['row'=>$cell['row'],'column'=>$cell['column'],'window_index'=>$cell['window_index'],
            'center'=>$cell['center'],'state'=>$cell['state'],'center_height_m'=>$cell['center_height_m'],
            'slope_degrees'=>$cell['slope_degrees'],'aspect_degrees'=>$cell['aspect_degrees'],
            'solar_altitude_degrees'=>null,'solar_azimuth_degrees'=>null,'incidence_cosine'=>null,
            'unoccluded_projected_factor'=>null,'above_local_horizontal'=>null];
        if($cell['state']==='ok') {
            [$observer,$origin,$radius]=$prepared[$i];
            $local=cms_astronomy_local_project('topocentric-geometric',$observer,$origin,$radius,$directions,$vectors)['directions'][0];
            $row=array_replace($row,cms_astronomy_terrain_incidence($cell,$local));++$available;
        }
        $cells[]=$row;
    }
    return ['algorithm'=>'topocentric-solar-centre-native-slope-incidence-v1',
        'coverage'=>'native-cell-centres-unoccluded-geometric-only','shadow_model'=>'not-computed',
        'engine'=>$sample['engine'],'utc'=>$sample['utc'],'viewport'=>$metrics['viewport'],
        'references'=>$metrics['references'],'total_cells'=>$metrics['total_cells'],'available_cells'=>$available,
        'state'=>$metrics['state'],'cells'=>$cells];
}
function cms_astronomy_terrain_incidence(array $cell,array $local): array {
    // Surface z=h(east,north), upward normal (-dh/de,-dh/dn,1).
    $normal=[cms_astronomy_decimal(-(float)$cell['east_gradient']),
        cms_astronomy_decimal(-(float)$cell['north_gradient']),'1'];
    $v=cms_core_api_call('block.geometry.vector_metrics',['a'=>$normal,'b'=>$local['enu_unit']],null,1);
    $den=(float)$v['norm_a']*(float)$v['norm_b'];
    if($den<=0.0||!is_finite($den)) throw new CmsAstronomyUnavailable('terrain_solar_incidence_direction');
    $cos=max(-1.0,min(1.0,(float)$v['dot']/$den));
    return ['solar_altitude_degrees'=>$local['altitude_degrees'],'solar_azimuth_degrees'=>$local['azimuth_degrees'],
        'incidence_cosine'=>cms_astronomy_decimal($cos),'unoccluded_projected_factor'=>cms_astronomy_decimal(max(0.0,$cos)),
        'above_local_horizontal'=>(float)$local['altitude_degrees']>0.0];
}
