<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('ac_check')) exit(2);
// Shared sampled-state reconstruction. Integer-second semantics and
// boundary clipping are explicit; same-side hidden events are not invented.
$epoch=946728000;$calls=[];
$sample=static function(int $utc)use($epoch,&$calls):array {
    if(isset($calls[$utc])) throw new LogicException('Duplicate physical sample');
    $calls[$utc]=true;$t=$utc-$epoch;
    return ['a'=>($t>=17&&$t<143)||($t>=211&&$t<280),
        'always'=>true,'hidden'=>$t>=75&&$t<78,'clipped'=>$t<15||$t>=250];
};
$scan=cms_astronomy_state_windows($epoch,$epoch+301,60,['a','always','hidden','clipped'],$sample);
$targets=array_column($scan['targets'],null,'id');
ac_check($scan['coverage']==='sampled-crossings-only'&&$scan['coarse_samples']===6&&
    $scan['evaluations']===count($calls),'One shared physical evaluation per time');
ac_check(array_column($targets['a']['events'],'kind')===['enter','leave','enter','leave'],'Two sampled active intervals');
foreach([17,143,211,280] as $i=>$t) ac_check($targets['a']['events'][$i]['from_utc']===$epoch+$t-1&&
    $targets['a']['events'][$i]['to_utc']===$epoch+$t,'One-second transition bracket');
ac_check($targets['a']['intervals'][0]===['from_utc'=>$epoch+17,'start_bracket'=>[$epoch+16,$epoch+17],
    'start_clipped'=>false,'to_utc_exclusive'=>$epoch+143,'end_bracket'=>[$epoch+142,$epoch+143],'end_clipped'=>false],
    'Integer active interval and both brackets');
ac_check($targets['always']['intervals']===[['from_utc'=>$epoch,'start_bracket'=>[],'start_clipped'=>true,
    'to_utc_exclusive'=>$epoch+301,'end_bracket'=>[],'end_clipped'=>true]],'Window clips an all-active sample');
ac_check($targets['hidden']['events']===[]&&$targets['hidden']['intervals']===[],'Sampled search does not fabricate unseen short events');
ac_check($targets['clipped']['initial_active']&&$targets['clipped']['final_active']&&
    $targets['clipped']['intervals'][0]['start_clipped']&&$targets['clipped']['intervals'][1]['end_clipped'],'Clipped ends');
$one=cms_astronomy_state_windows($epoch,$epoch+1,60,['one'],static fn($t)=>['one'=>true]);
ac_check($one['coarse_samples']===1&&$one['evaluations']===1&&$one['targets'][0]['intervals'][0]['to_utc_exclusive']===$epoch+1,
    'Single second window');
ac_reject(fn()=>cms_astronomy_state_windows($epoch,$epoch+100000,60,['a'],static fn($t)=>['a'=>true]));
ac_reject(fn()=>cms_astronomy_state_windows($epoch,$epoch,60,['a'],static fn($t)=>['a'=>true]));
ac_reject(fn()=>cms_astronomy_state_windows($epoch,$epoch+61,0,['a'],static fn($t)=>['a'=>true]));
ac_reject(fn()=>cms_astronomy_state_windows($epoch,$epoch+513,1,['a'],static fn($t)=>['a'=>true]));
$calls=[];$dense=cms_astronomy_state_windows($epoch,$epoch+301,1,['a','always','hidden','clipped'],$sample);
$hidden=array_column($dense['targets'],null,'id')['hidden'];
ac_check($dense['evaluations']===301&&count($calls)===301&&array_column($hidden['events'],'to_utc')===[$epoch+75,$epoch+78],
    'Dense integer-second scan finds the previously hidden three-second interval');
ac_reject(fn()=>cms_astronomy_state_windows($epoch,$epoch+61,60,['a'],static fn($t)=>['a'=>1]));
ac_reject(fn()=>cms_astronomy_state_windows($epoch,$epoch+61,60,['a'],static fn($t)=>['wrong'=>true]));
echo "ASTRO_SAMPLED_STATE_WINDOWS=PASS\n";

foreach([[2.0,0.3,0.5,'disjoint',false],[0.8,0.3,0.5,'near-external-contact',true],
    [0.6,0.3,0.5,'partial-overlap',true],[0.1,0.3,0.5,'contained',true],
    [0.2,0.3,0.5,'near-internal-contact',true],[0.0,0.3,0.3,'near-coincident',true]] as [$sep,$ra,$rb,$state,$overlap]) {
    $r=cms_astronomy_disc_relation($sep,$ra,$rb);
    ac_check($r['relation']===$state,'Disc relation '.$state);
    // Exact contact comparisons can differ by one binary64 bit; overlap
    // remains the signed gap predicate, not the numerical contact label.
    if($state!=='near-external-contact') ac_check($r['overlap']===$overlap,'Disc overlap '.$state);
    ac_near((float)$r['limb_gap_degrees'],$sep-$ra-$rb,1e-14,'Limb gap');
    ac_near((float)$r['internal_gap_degrees'],$sep-abs($ra-$rb),1e-14,'Internal gap');
}
ac_reject(fn()=>cms_astronomy_disc_relation(-1.0,0.3,0.5));
ac_reject(fn()=>cms_astronomy_disc_relation(0.0,0.0,0.5));
$pair=['id'=>'sun-moon','body_a'=>'sun','body_b'=>'moon','condition'=>'disc-overlap','maximum_separation_degrees'=>null];
$in=['bodies'=>['sun','moon'],'pairs'=>[$pair]];
ac_check(cms_astronomy_disc_pair_options($in)===[$pair],'Explicit pair condition');
$contain=array_replace($pair,['condition'=>'disc-containment']);
ac_check(cms_astronomy_disc_pair_options(array_replace($in,['pairs'=>[$contain]]))===[$contain],'Explicit internal contact condition');
ac_reject(fn()=>cms_astronomy_disc_pair_options(array_replace($in,['pairs'=>[array_replace($contain,['maximum_separation_degrees'=>'1'])]])));
foreach([['body_b'=>'sun'],['body_b'=>'unknown'],['condition'=>'bad'],['maximum_separation_degrees'=>'1'],
    ['condition'=>'angular-separation'],['condition'=>'angular-separation','maximum_separation_degrees'=>'181']] as $bad)
    ac_reject(fn()=>cms_astronomy_disc_pair_options(array_replace($in,['pairs'=>[array_replace($pair,$bad)]])));
ac_reject(fn()=>cms_astronomy_disc_pair_options(array_replace($in,['pairs'=>[$pair,$pair]])));
foreach(['visibility_window','body_pair_sample','body_pair_window'] as $name)
    ac_check(cms_core_api_definitions()['block.astronomy.'.$name]['version']===1&&
        !isset(cms_core_api_definitions()['block.astronomy.'.$name]['calculation']),'Private physical event API');
echo "ASTRO_APPARENT_DISC_GEOMETRY=PASS\n";

$shadow=['engine'=>['provider'=>'fixture','version'=>'fixture','commit'=>'fixture','data_sha256'=>'fixture','frame'=>'fixture'],
    'utc'=>946728000,'jd_tt'=>'2451545','jd_ut1'=>'2451545','gast_degrees'=>'0','positions'=>[
        ['body'=>'sun','right_ascension_degrees'=>'0','declination_degrees'=>'0','distance_km'=>'149597870'],
        ['body'=>'moon','right_ascension_degrees'=>'0','declination_degrees'=>'0','distance_km'=>'384400']]];
$axis=cms_astronomy_solar_shadow_axis_from_sample($shadow);
ac_check($axis['state']==='axis-intersects'&&$axis['coverage']==='axis-preview-only'&&count($axis['entry'])===1,'Central apparent axis');
ac_near((float)$axis['entry'][0]['longitude'],0.0,1e-8,'Sunward entry');
$far=$shadow;$far['positions'][1]['right_ascension_degrees']='180';
$axis=cms_astronomy_solar_shadow_axis_from_sample($far);
ac_check($axis['state']==='axis-behind'&&$axis['entry']===[],'Line intersection behind lunar axis');
$miss=$shadow;$miss['positions'][1]['right_ascension_degrees']='90';
$axis=cms_astronomy_solar_shadow_axis_from_sample($miss);
ac_check($axis['state']==='axis-misses'&&$axis['entry']===[],'Apparent axis misses Earth');
ac_check(!isset(cms_core_api_definitions()['block.astronomy.solar_shadow_axis_sample']['calculation']),'No unreviewed shadow grant');
echo "ASTRO_SOLAR_SHADOW_AXIS=PASS\n";

// Synthetic lunar shadow geometry; vary only transverse lunar displacement.
foreach([[0.0,'total-umbral-candidate'],[4600.0,'partial-umbral-candidate'],
    [7200.0,'penumbral-candidate'],[15000.0,'none-in-model']] as [$offset,$want]) {
    $fixture=$shadow;
    $fixture['positions'][1]['right_ascension_degrees']=cms_astronomy_decimal(rad2deg(atan2($offset,-384400.0)));
    $fixture['positions'][1]['distance_km']=cms_astronomy_decimal(hypot(384400.0,$offset));
    $lunar=cms_astronomy_lunar_shadow_from_sample($fixture,695700000.0,1737400.0);
    ac_check($lunar['state']===$want&&$lunar['coverage']==='geometric-preview-only','Lunar shadow '.$want);
}
$lunar=cms_astronomy_lunar_shadow_from_sample($shadow,695700000.0,1737400.0);
ac_check($lunar['state']==='outside-model-domain','No forward shadow on Sun side');
ac_check(!isset(cms_core_api_definitions()['block.astronomy.lunar_shadow_sample']['calculation']),'No unreviewed lunar grant');
echo "ASTRO_LUNAR_SHADOW=PASS\n";

// Exact integer-second fixture, using three nested model predicates.
$epoch=946728000;$seen=[];
$shadowAt=static function(int $utc)use($epoch,&$seen):array {
    if(isset($seen[$utc])) throw new LogicException('Duplicate lunar sample');
    $seen[$utc]=true;$x=abs(($utc-$epoch)-50);
    return ['moon_radius_m'=>'10','cones'=>['domain'=>'forward','inner_region'=>'umbra',
        'outer_margin'=>(string)(30-$x),'inner_margin'=>(string)(10-$x)]];
};
$shadowScan=cms_astronomy_lunar_shadow_scan($epoch,$epoch+101,13,$shadowAt);
ac_check(count($seen)===$shadowScan['evaluations']&&$shadowScan['coverage']==='sampled-crossings-only','Shared sampled eclipse contacts');
foreach([['P1','P4',10,91],['U1','U4',30,71]] as $i=>[$enter,$leave,$from,$to]) {
    $row=$shadowScan['targets'][$i];$events=$row['events'];
    ac_check(count($events)===2&&$events[0]['candidate_contact']===$enter&&$events[1]['candidate_contact']===$leave&&
        $events[0]['from_utc']===$epoch+$from-1&&$events[0]['to_utc']===$epoch+$from&&
        $events[1]['from_utc']===$epoch+$to-1&&$events[1]['to_utc']===$epoch+$to,'Lunar contact brackets');
    ac_check($row['intervals'][0]['sampled_span_seconds']===$to-$from&&!$row['intervals'][0]['start_clipped']&&
        !$row['intervals'][0]['end_clipped'],'Sampled reconstructed span');
}
$seen=[];$dense=cms_astronomy_lunar_shadow_scan($epoch,$epoch+101,1,$shadowAt);
$contacts=$dense['targets'][2]['events'];
ac_check(count($seen)===101&&$contacts[0]['candidate_contact']==='U2'&&$contacts[0]['to_utc']===$epoch+50&&
    $contacts[1]['candidate_contact']==='U3'&&$contacts[1]['to_utc']===$epoch+51&&$dense['targets'][2]['intervals'][0]['sampled_span_seconds']===1,'Dense search sees one-second total-umbra membership');
$invalid=['moon_radius_m'=>'10','cones'=>['domain'=>'forward','inner_region'=>'apex-spanning','outer_margin'=>'1','inner_margin'=>null]];
ac_reject(fn()=>cms_astronomy_lunar_shadow_predicates($invalid));
ac_check(!isset(cms_core_api_definitions()['block.astronomy.lunar_shadow_window']['calculation']),'Private lunar contact search');
echo "ASTRO_LUNAR_SHADOW_WINDOW=PASS\n";
