<?php
// SPDX-License-Identifier: MIT
// Provider-only integration cases, included by astro-calculations-provider.php.
if(PHP_SAPI!=='cli'||!function_exists('astro_provider_check')||!isset($p,$root,$raw)) exit(2);
    // A real geometric sunset is one of the conditions of visibility.
    // Compare the new state window with the existing solar event kernel.
    $epoch=946728000;$observer=['latitude'=>'51.4779','longitude'=>'0','height_m'=>'0'];
    $options=['bodies'=>['sun'],'mode'=>'topocentric-geometric','observer'=>$observer,
        'minimum_altitude_degrees'=>'0','maximum_solar_altitude_degrees'=>'90','minimum_solar_separation_degrees'=>'0'];
    $window=cms_core_api_call('block.astronomy.visibility_window',$options+[
        'start_utc'=>$epoch,'end_utc'=>$epoch+21600,'step_seconds'=>1800],null,1);
    $actualWindow=$window['scan']['targets'][0];
    $solar=cms_core_api_call('block.astronomy.solar_window',['start_utc'=>$epoch,'end_utc'=>$epoch+21600,
        'latitude'=>$observer['latitude'],'longitude'=>$observer['longitude'],'threshold_degrees'=>'0'],null,1);
    astro_provider_check($actualWindow['initial_active']&&!$actualWindow['final_active']&&count($actualWindow['events'])===1&&
        $actualWindow['events'][0]['kind']==='leave'&&count($solar['scan']['events'])===1,'Actual sampled geometric sunset');
    $event=$actualWindow['events'][0];$oldEvent=$solar['scan']['events'][0];
    astro_provider_check(abs($event['from_utc']-strtotime($oldEvent['from_utc']))<=1&&
        abs($event['to_utc']-strtotime($oldEvent['to_utc']))<=1,'Visibility and solar bracket parity');
    foreach([$event['from_utc']=>true,$event['to_utc']=>false] as $when=>$state) {
        $v=cms_core_api_call('block.astronomy.visibility_sample',$options+['utc'=>$when],null,1);
        astro_provider_check($v['directions'][0]['passes_geometry_filter']===$state,'Actual visibility endpoint state');
    }
    $pairOpts=['bodies'=>['sun','moon','mars'],'mode'=>'topocentric-geometric','observer'=>$observer,'pairs'=>[
        ['id'=>'sun-moon','body_a'=>'sun','body_b'=>'moon','condition'=>'disc-overlap','maximum_separation_degrees'=>null],
        ['id'=>'sun-mars','body_a'=>'sun','body_b'=>'mars','condition'=>'angular-separation','maximum_separation_degrees'=>'180']]];
    $discSample=cms_core_api_call('block.astronomy.body_pair_sample',$pairOpts+['utc'=>$epoch],null,1);
    $dirs=[];$discs=array_column($discSample['discs'],null,'body');
    $horizon=new \Astronomy\Horizon(new \Astronomy\Place('','','','',(float)$observer['latitude'],0.0,'UTC'),0.0);
    foreach($pairOpts['bodies'] as $body) {
        $enum=\Astronomy\Body::from($body);
        $coord=$horizon->topocentric(\Astronomy\Horizon::equatorialOf($enum,(float)$discSample['jd_tt']),(float)$discSample['jd_ut1']);
        $dirs[$body]=$coord;
        astro_provider_check(abs((float)$discs[$body]['range_km']/$coord->distanceKm-1)<1e-10&&
            abs((float)$discs[$body]['semidiameter_degrees']-\Astronomy\Horizon::semidiameter($coord,$enum->radiusKm()))<1e-8,
            'Direct provider apparent radius and range');
    }
    foreach($discSample['pairs'] as $pairRow) {
        $aBody=$pairRow['body_a'];$bBody=$pairRow['body_b'];
        $sep=$dirs[$aBody]->separation($dirs[$bBody]);
        astro_provider_check(abs((float)$pairRow['separation_degrees']-$sep)<1e-7,'Actual angular separation');
        $gap=$sep-(float)$discs[$aBody]['semidiameter_degrees']-(float)$discs[$bBody]['semidiameter_degrees'];
        astro_provider_check(abs((float)$pairRow['limb_gap_degrees']-$gap)<1e-7,'Actual apparent limb gap');
    }
    astro_provider_check($discSample['pairs'][0]['foreground_body']==='moon'&&$discSample['pairs'][1]['active'],'Range order and inclusive angular threshold');
    $internal=$pairOpts;$internal['pairs']=[array_replace($pairOpts['pairs'][0],['condition'=>'disc-containment','maximum_separation_degrees'=>null])];
    $internalSample=cms_core_api_call('block.astronomy.body_pair_sample',$internal+['utc'=>$epoch],null,1)['pairs'][0];
    astro_provider_check($internalSample['active']===((float)$internalSample['internal_gap_degrees']<=0.0),'Actual internal limb predicate');
    $axis=cms_core_api_call('block.astronomy.solar_shadow_axis_sample',['utc'=>$epoch],null,1);
    astro_provider_check($axis['coverage']==='axis-preview-only'&&$axis['utc']===$epoch&&
        in_array($axis['state'],['axis-intersects','axis-behind','axis-misses','indeterminate'],true),'Pinned apparent shadow axis preview');
    foreach($axis['surface']['points'] as $point) astro_provider_check(abs((float)$point['height_m'])<=0.001,'Axis surface residual');
    $lunar=cms_core_api_call('block.astronomy.lunar_shadow_sample',['utc'=>$epoch],null,1);
    astro_provider_check($lunar['utc']===$epoch&&$lunar['coverage']==='geometric-preview-only'&&
        $lunar['sun_radius_m']===cms_astronomy_decimal(\Astronomy\Body::from('sun')->radiusKm()*1000.0)&&
        $lunar['moon_radius_m']===cms_astronomy_decimal(\Astronomy\Body::from('moon')->radiusKm()*1000.0),'Pinned lunar cone radii');
    // Provider-based regression of the same model at an eclipse epoch;
    // this is not independent timing qualification against observations.
    $eclipseStart=strtotime('2022-11-08T07:00:00Z');$eclipseEnd=strtotime('2022-11-08T15:00:00Z');
    $window=cms_core_api_call('block.astronomy.lunar_shadow_window',['start_utc'=>$eclipseStart,'end_utc'=>$eclipseEnd,'step_seconds'=>900],null,1);
    foreach($window['scan']['targets'] as $phase) {
        astro_provider_check(count($phase['events'])===2,'Provider lunar shadow phase '.$phase['id']);
        foreach($phase['events'] as $event) {
            $l=cms_astronomy_lunar_shadow_predicates(cms_core_api_call('block.astronomy.lunar_shadow_sample',['utc'=>$event['from_utc']],null,1));
            $h=cms_astronomy_lunar_shadow_predicates(cms_core_api_call('block.astronomy.lunar_shadow_sample',['utc'=>$event['to_utc']],null,1));
            astro_provider_check($event['to_utc']-$event['from_utc']===1&&$l[$phase['id']]!==$h[$phase['id']]&&
                $h[$phase['id']]===($event['kind']==='enter'),'Provider contact bracket membership');
        }
    }
    // Real pinned-provider samples, not independent event timing.
    $approach=['bodies'=>['sun','moon'],'mode'=>'geocentric','observer'=>$observer,'pairs'=>[
        ['id'=>'separation','body_a'=>'sun','body_b'=>'moon','condition'=>'angular-separation','maximum_separation_degrees'=>'180'],
        ['id'=>'external','body_a'=>'sun','body_b'=>'moon','condition'=>'disc-overlap','maximum_separation_degrees'=>null]]];
    $approachStart=strtotime('2024-04-08T12:00:00Z');$approachEnd=strtotime('2024-04-09T00:00:00Z');
    $extrema=cms_core_api_call('block.astronomy.body_pair_extrema',$approach+[
        'start_utc'=>$approachStart,'end_utc'=>$approachEnd,'step_seconds'=>3600],null,1);
    foreach($extrema['scan']['targets'] as $target) {
        astro_provider_check(count($target['candidates'])>=1,'Provider interior approach minimum '.$target['id']);
        foreach($target['candidates'] as $candidate) {
            $at=cms_core_api_call('block.astronomy.body_pair_sample',$approach+['utc'=>$candidate['best_from_utc']],null,1);
            $row=array_column($at['pairs'],null,'id')[$target['id']];
            astro_provider_check((float)$row[$target['metric']]===(float)$candidate['minimum_value'],'Provider sampled minimum parity');
            if($candidate['state']==='neighboring-seconds')
                astro_provider_check($candidate['to_utc']-$candidate['from_utc']===2,'Provider neighboring-second bracket');
        }
    }
    // Narrow the real pinned-provider threshold to an observed minimum.
    // The test checks model/sample parity, not independent observed contacts.
    $minimum=$extrema['scan']['targets'][0]['candidates'][0];
    $approach['pairs'][0]['maximum_separation_degrees']=cms_astronomy_decimal((float)$minimum['minimum_value']+1e-5);
    $combined=cms_core_api_call('block.astronomy.body_pair_contact_window',$approach+[
        'start_utc'=>$approachStart,'end_utc'=>$approachEnd,'step_seconds'=>3600],null,1);
    astro_provider_check($combined['coverage']==='adaptive-sampled-contacts-only'&&
        $combined['physical_evaluations']===$combined['contacts']['evaluations'],'Combined provider coverage and shared physical count');
    $narrow=$combined['contacts']['targets'][0];
    astro_provider_check(count($narrow['events'])>=2,'Adaptive narrow angular threshold contacts');
    foreach($combined['contacts']['targets'] as $target) foreach($target['events'] as $event) {
        $lo=cms_core_api_call('block.astronomy.body_pair_sample',$approach+['utc'=>$event['from_utc']],null,1);
        $hi=cms_core_api_call('block.astronomy.body_pair_sample',$approach+['utc'=>$event['to_utc']],null,1);
        $l=array_column($lo['pairs'],null,'id')[$target['id']]['active'];
        $h=array_column($hi['pairs'],null,'id')[$target['id']]['active'];
        astro_provider_check($event['to_utc']-$event['from_utc']===1&&$l!==$h&&$h===($event['kind']==='enter'),
            'Combined provider contact endpoints');
    }
    // Compose a real sea-level solar interval with the existing
    // uncertainty-aware Astrology operation at Greenwich local daytime.
    $period=cms_core_api_call('block.astronomy.solar_period',[
        'utc'=>946728000,'latitude'=>'51.4779','longitude'=>'0','threshold_degrees'=>'0'],null,1);
    astro_provider_check($period['state']==='bounded'&&count($period['intervals'])===1&&
        $period['intervals'][0]['period']==='day','Provider daytime interval');
    $interval=$period['intervals'][0];
    $bala=mod_astro_calculations__astrology_dispatch('bala_tribhaga_bracketed',$interval+[
        'birth_epoch'=>$period['utc']],1);
    astro_provider_check($bala['state']==='stable'&&$bala['third']===2&&$bala['ruler']==='sun','Provider solar interval to Tribhaga');
    // Real pinned-provider apparent sample at a solar eclipse epoch.
    // Verify source and surface consistency, not independent path accuracy.
    $contourUtc=strtotime('2024-04-08T18:17:00Z');
    $contour=cms_core_api_call('block.astronomy.solar_shadow_contours',[
        'utc'=>$contourUtc,'samples_per_cone'=>24],null,1);
    $axisAtContour=cms_core_api_call('block.astronomy.solar_shadow_axis_sample',['utc'=>$contourUtc],null,1);
    astro_provider_check($contour['coverage']==='boundary-preview-only'&&$contour['surface']['samples_per_cone']===24&&
        $contour['sun_ecef_m']===$axisAtContour['sun_ecef_m']&&$contour['moon_ecef_m']===$axisAtContour['moon_ecef_m'],
        'Provider contour and axis sample parity');
    $outerHits=0;
    foreach($contour['surface']['contours'] as $cone) {
        astro_provider_check(count($cone['rays'])===24,'Provider generator inventory');
        foreach($cone['rays'] as $ray) {
            if($ray['state']!=='hit') {astro_provider_check($ray['points']===[],'Provider contour gap');continue;}
            astro_provider_check(count($ray['points'])===1&&abs((float)$ray['points'][0]['height_m'])<=0.001,
                'Provider first surface hit');
            if($cone['kind']==='outer') ++$outerHits;
        }
    }
    astro_provider_check($outerHits>0,'Provider outer contour has surface hits');
    $refinedContour=cms_core_api_call('block.astronomy.solar_shadow_contours_refined',[
        'utc'=>$contourUtc,'samples_per_cone'=>24,'refinement_depth'=>4],null,1);
    astro_provider_check($refinedContour['sun_ecef_m']===$contour['sun_ecef_m']&&
        $refinedContour['moon_ecef_m']===$contour['moon_ecef_m']&&
        $refinedContour['surface']['path_model']==='sampled-linear-lonlat-preview','Provider refined contour identity');
    foreach($refinedContour['surface']['contours'] as $index=>$cone) {
        $byAzimuth=array_column($cone['rays'],null,'azimuth_degrees');
        astro_provider_check(count($byAzimuth)===$cone['evaluations']&&$cone['evaluations']<=1024,'Provider bounded unique ray inventory');
        foreach($contour['surface']['contours'][$index]['rays'] as $ray)
            astro_provider_check($byAzimuth[$ray['azimuth_degrees']]===$ray,'Provider coarse sample retained');
        foreach($cone['paths'] as $path) {
            $points=$path['points'];
            for($i=1;$i<count($points);++$i)
                astro_provider_check(abs((float)$points[$i]['longitude']-(float)$points[$i-1]['longitude'])<180.0,
                    'Provider display seam split');
        }
    }
    // Same-model local contact regression, not independent observed timings.
    $localObserver=['latitude'=>'32.7767','longitude'=>'-96.7970','height_m'=>'0'];
    $localStart=strtotime('2024-04-08T16:00:00Z');$localEnd=strtotime('2024-04-08T21:00:00Z');
    $localWindow=cms_core_api_call('block.astronomy.solar_local_window',[
        'observer'=>$localObserver,'start_utc'=>$localStart,'end_utc'=>$localEnd,'step_seconds'=>900],null,1);
    $localTargets=array_column($localWindow['contacts']['targets'],null,'id');
    astro_provider_check($localWindow['physical_evaluations']===$localWindow['contacts']['evaluations']&&
        count($localTargets['external']['events'])===2,'Provider local contacts and common sample cache');
    astro_provider_check($localTargets['external']['intervals']!==[]&&$localTargets['external-above']['intervals']!==[],
        'Provider local geometric overlap and upper-limb condition');
    foreach($localTargets as $target) foreach($target['events'] as $event) {
        $lo=cms_core_api_call('block.astronomy.solar_local_sample',['observer'=>$localObserver,'utc'=>$event['from_utc']],null,1);
        $hi=cms_core_api_call('block.astronomy.solar_local_sample',['observer'=>$localObserver,'utc'=>$event['to_utc']],null,1);
        $left=array_column($lo['predicates'],'active','id')[$target['id']];
        $right=array_column($hi['predicates'],'active','id')[$target['id']];
        astro_provider_check($event['to_utc']-$event['from_utc']===1&&$left!==$right&&
            $right===($event['kind']==='enter'),'Provider local contact membership');
    }
    $obscuration=cms_core_api_call('block.astronomy.solar_local_obscuration',[
        'observer'=>$localObserver,'utc'=>strtotime('2024-04-08T18:42:00Z')],null,1);
    $sameLocal=cms_core_api_call('block.astronomy.solar_local_sample',[
        'observer'=>$localObserver,'utc'=>$obscuration['utc']],null,1);
    $measure=$obscuration['obscuration'];unset($obscuration['obscuration']);
    astro_provider_check($obscuration===$sameLocal&&(float)$measure['solar_obscured_area_fraction']>=0.0&&
        (float)$measure['solar_obscured_area_fraction']<=1.0&&$measure['horizon_clipping']==='not-computed',
        'Provider whole-disc area and original sample parity');
    // Choose a threshold strictly between two real samples; then compare
    // every discovered transition with the same physical sample operation.
    $moving=['bodies'=>['sun','moon'],'mode'=>'geocentric','observer'=>$observer,'pairs'=>[
        ['id'=>'separation','body_a'=>'sun','body_b'=>'moon','condition'=>'angular-separation','maximum_separation_degrees'=>'180']]];
    $startSample=cms_core_api_call('block.astronomy.body_pair_sample',$moving+['utc'=>$epoch],null,1);
    $endSample=cms_core_api_call('block.astronomy.body_pair_sample',$moving+['utc'=>$epoch+3599],null,1);
    $x=(float)$startSample['pairs'][0]['separation_degrees'];$y=(float)$endSample['pairs'][0]['separation_degrees'];
    astro_provider_check(abs($x-$y)>1e-4,'Moving actual lunar separation');
    $moving['pairs'][0]['maximum_separation_degrees']=cms_astronomy_decimal(($x+$y)/2);
    $pairScan=cms_core_api_call('block.astronomy.body_pair_window',$moving+[
        'start_utc'=>$epoch,'end_utc'=>$epoch+3600,'step_seconds'=>900],null,1);
    $target=$pairScan['scan']['targets'][0];
    astro_provider_check($target['initial_active']!==$target['final_active']&&count($target['events'])>=1,'Actual angular-proximity transition');
    foreach($target['events'] as $transition) {
        $lo=cms_core_api_call('block.astronomy.body_pair_sample',$moving+['utc'=>$transition['from_utc']],null,1);
        $hi=cms_core_api_call('block.astronomy.body_pair_sample',$moving+['utc'=>$transition['to_utc']],null,1);
        astro_provider_check($transition['to_utc']-$transition['from_utc']===1&&
            $lo['pairs'][0]['active']!==$hi['pairs'][0]['active']&&
            $hi['pairs'][0]['active']===($transition['kind']==='enter'),'Actual pair crossing endpoint states');
    }
