<?php
if(PHP_SAPI!=='cli'||$argc!==2) exit(2);
require dirname(__DIR__).'/modules/astro-calculations/provider.php';
function astro_provider_check($ok,$msg): void {if(!$ok) throw new LogicException($msg);}
$root=realpath($argv[1]);if($root===false) throw new RuntimeException('Candidate directory unavailable');
$p=new VedaAstroPhpCandidate($root);
// The canonical qualification copy also exercises the typed raw operations.
// No alternate provider path can be supplied through the core API.
if($root===mod_astro_calculations__candidate_root()) {
    $raw=new CmsAstronomyCandidate($root);$utc=946728000;
    astro_provider_check(cms_core_api_call('block.astronomy.identity',[],null,1)===$raw->angularIdentity(),'Typed provider identity');
    $in=['utc'=>$utc,'ayanamsa'=>'lahiri','bodies'=>['sun','moon']];
    $direct=$raw->angularSample($utc,'lahiri',$in['bodies']);
    $typed=cms_core_api_call('block.astronomy.angular_sample',$in,null,1);
    astro_provider_check((float)$typed['ayanamsa']===(float)$direct['ayanamsa']&&(float)$typed['ayanamsa_delta']===(float)$direct['ayanamsa_delta'],'Exact ayanamsa transport');
    foreach($typed['positions'] as $row) foreach(['longitude','latitude','speed'] as $k)
        astro_provider_check((float)$row[$k]===(float)$direct['positions'][$row['body']][$k],'Exact raw ephemeris transport');
    $alt=cms_core_api_call('block.astronomy.solar_altitude',['utc'=>$utc,'latitude'=>'51.4779','longitude'=>'0'],null,1);
    astro_provider_check((float)$alt['altitude']===$raw->solarAltitude($utc,51.4779,0.0),'Exact solar altitude transport');
    $start=$utc-43200;$end=$start+86400;$threshold=-50.0/60.0;
    $direct=cms_astronomy_solar_scan(fn(int $t):float=>$raw->solarAltitude($t,51.4779,0.0),$start,$end,$threshold);
    $typed=cms_core_api_call('block.astronomy.solar_window',['start_utc'=>$start,'end_utc'=>$end,
        'latitude'=>'51.4779','longitude'=>'0','threshold_degrees'=>cms_astronomy_decimal($threshold)],null,1);
    astro_provider_check($typed['engine']===$raw->angularIdentity()&&$typed['scan']===$direct&&
        $typed['coverage']==='sampled-crossings-only'&&$typed['step_seconds']===300,'Typed solar window parity and provenance');
    astro_provider_check($p->solarWindow($start,$end,51.4779,0.0,$threshold)===$direct,'Application solar window parity');
    astro_provider_check($raw->solarWindow($start,$end,51.4779,0.0,$threshold)===$direct,'Single validated observer window matches scalar sampling');
    $preciseLat=51.4779123456789;$preciseLon=-0.00000000000001;
    $obs=CmsAstronomyObserver::fromFloats($preciseLat,$preciseLon);
    astro_provider_check($raw->solarAltitudeAt($utc,$obs)===$raw->solarAltitude($utc,$preciseLat,$preciseLon),'Exact numeric observer not rounded to eight decimals');
    foreach(['longitude','fixed_difference','difference','sum'] as $mode) {
        $bodies=in_array($mode,['difference','sum'],true)?['moon','sun']:['moon'];
        $in=['start_utc'=>$utc,'end_utc'=>$utc+86400,'step_seconds'=>3600,'ayanamsa'=>'lahiri','phase'=>$mode,
            'bodies'=>$bodies,'reference_degrees'=>$mode==='fixed_difference'?'15.1234567890123':'',
            'targets'=>[['id'=>'zero','degrees'=>'0'],['id'=>'quarter','degrees'=>'90'],['id'=>'opposition','degrees'=>'180'],['id'=>'three_quarters','degrees'=>'270']]];
        $request=cms_astronomy_angular_window_input($in);
        cms_core_service_block_load('geometry');
        $direct=cms_astronomy_angular_window_scan($request,
            fn(int $t,string $aya,array $ids):array=>$raw->angularSample($t,$aya,$ids),'cms_geometry_angle','cms_geometry_signed_angle');
        $typed=cms_core_api_call('block.astronomy.angular_window',$in,null,1);
        astro_provider_check($typed['engine']===$raw->angularIdentity()&&$typed['scan']===$direct,'Typed angular window parity '.$mode);
    }
    // Real pinned ephemeris parity: independently evaluate every physical
    // vertex through the provider's observer/horizon transformation.
    foreach([946728000,1718971200] as $epoch) {
        $eq=cms_core_api_call('block.astronomy.equatorial_sample',['utc'=>$epoch,'bodies'=>['sun','moon','mars']],null,1);
        astro_provider_check($eq===$raw->equatorialSample($epoch,['sun','moon','mars']),'Equatorial typed parity');
        astro_provider_check((float)$eq['jd_tt']>(float)$eq['jd_ut1']&&$eq['equatorial_frame']==='apparent-geocentric-true-equator-of-date','Equatorial frame and time scales');
        foreach(['geocentric','topocentric-geometric'] as $mode) {
            $observer=['latitude'=>'51.4779','longitude'=>'0.1234','height_m'=>'1234.5'];
            $local=cms_core_api_call('block.astronomy.observer_directions',['utc'=>$epoch,'bodies'=>['sun','moon','mars'],'mode'=>$mode,'observer'=>$observer],null,1);
            astro_provider_check($local['positions']===$eq['positions']&&$local['engine']===$eq['engine'],'Local directions share ephemeris sample');
            foreach($local['local']['directions'] as $row) {
                $c=\Astronomy\Horizon::equatorialOf(\Astronomy\Body::from($row['id']),(float)$eq['jd_tt']);
                $h=new \Astronomy\Horizon(new \Astronomy\Place('','','','',(float)$observer['latitude'],(float)$observer['longitude'],'UTC'),(float)$observer['height_m']);
                $direction=$mode==='geocentric'?$c:$h->topocentric($c,(float)$eq['jd_ut1']);
                $horizontal=$h->horizontal($direction,(float)$eq['jd_ut1']);
                astro_provider_check(abs((float)$row['altitude_degrees']-$horizontal->altitude)<1e-7,'Actual local altitude');
                if($row['azimuth_degrees']!==null) {
                    $delta=deg2rad((float)$row['azimuth_degrees']-$horizontal->azimuth);
                    astro_provider_check(abs(atan2(sin($delta),cos($delta)))<deg2rad(1e-7),'Actual local azimuth');
                }
            }
            $pairs=[['body_a'=>'sun','kind_a'=>'rise','body_b'=>'moon','kind_b'=>'upper_meridian'],
                ['body_a'=>'sun','kind_a'=>'set','body_b'=>'mars','kind_b'=>'rise']];
            $cross=cms_core_api_call('block.astronomy.body_line_intersections',['utc'=>$epoch,'bodies'=>['sun','moon','mars'],
                'mode'=>$mode,'latitude_limit_degrees'=>'85','pairs'=>$pairs],null,1);
            astro_provider_check($cross['positions']===$eq['positions']&&count($cross['intersections'])===2,'One sample for requested line pairs');
            $sky=array_column($eq['positions'],null,'body');
            foreach($cross['intersections'] as $i=>$row) {
                $pair=$pairs[$i];$a=$sky[$pair['body_a']];unset($a['body']);$b=$sky[$pair['body_b']];unset($b['body']);
                $expected=cms_core_api_call('block.astronomy.angular_intersections',['mode'=>$mode,'latitude_limit_degrees'=>'85','gast_degrees'=>$eq['gast_degrees'],
                    'a'=>$a+['kind'=>$pair['kind_a']],'b'=>$b+['kind'=>$pair['kind_b']]],null,1);
                astro_provider_check($row['state']===$expected['state']&&$row['points']===$expected['points'],'Explicit and provider crossing parity');
            }
            $maps=cms_core_api_call('block.astronomy.astrocartography',['utc'=>$epoch,'bodies'=>['sun','moon','mars'],
                'mode'=>$mode,'latitude_limit_degrees'=>'85','samples_per_arc'=>24],null,2);
            astro_provider_check($maps['positions']===$eq['positions']&&$maps['engine']===$eq['engine']&&$maps['gast_degrees']===$eq['gast_degrees'],'One pinned ephemeris sample per map');
            foreach($maps['maps'] as $i=>$row) {
                $sky=$eq['positions'][$i];$tt=(float)$eq['jd_tt'];$ut=(float)$eq['jd_ut1'];
                $coordinate=\Astronomy\Horizon::equatorialOf(\Astronomy\Body::from($row['body']),$tt);
                astro_provider_check((float)$sky['right_ascension_degrees']===$coordinate->rightAscension&&
                    (float)$sky['declination_degrees']===$coordinate->declination,'Direct equatorial provider');
                foreach($row['map']['lines'] as $line) foreach($line['vertices'] as $j=>$v) {
                    $place=new \Astronomy\Place('','','','',(float)$v['latitude'],(float)$v['longitude'],'UTC');
                    $horizon=new \Astronomy\Horizon($place,0.0);
                    $direction=$mode==='geocentric'?$coordinate:$horizon->topocentric($coordinate,$ut);
                    $horizontal=$horizon->horizontal($direction,$ut);
                    if(in_array($line['kind'],['rise','set'],true)) {
                        astro_provider_check(abs($horizontal->altitude)<1e-7,'Physical horizon altitude '.$row['body'].' '.$mode);
                        if($j>0&&$j<24) {
                            $east=sin(deg2rad($horizontal->azimuth));
                            astro_provider_check($line['kind']==='rise'?$east>0:$east<0,'Physical rising/setting azimuth');
                        }
                    } else {
                        $angle=$horizon->localSiderealTime($ut)-$coordinate->rightAscension;
                        $expected=$line['kind']==='upper_meridian'?1.0:-1.0;
                        astro_provider_check(abs(cos(deg2rad($angle))-$expected)<1e-12,'Physical meridian constraint');
                    }
                }
            }
        }
    }
    // The pinned physical model exposes its own time and orientation
    // values. Compare directly with the existing source, not a second series.
    $allFrames=['icrs','galactic','mean-equatorial-j2000','mean-ecliptic-j2000','mean-ecliptic-of-date',
        'mean-equatorial-of-date','true-ecliptic-of-date','true-equatorial-of-date','earth-rotating-equatorial'];
    foreach([946728000,1718971200] as $epoch) {
        $o=cms_core_api_call('block.astronomy.earth_orientation',['utc'=>$epoch],null,1);
        $eq=cms_core_api_call('block.astronomy.equatorial_sample',['utc'=>$epoch,'bodies'=>['sun','moon','mars']],null,1);
        astro_provider_check($o['jd_tt']===$eq['jd_tt']&&$o['jd_ut1']===$eq['jd_ut1']&&$o['gast_degrees']===$eq['gast_degrees']&&
            $o['engine']===$eq['engine'],'One physical time/rotation model');
        $tt=(float)$o['jd_tt'];$ut=(float)$o['jd_ut1'];$t=\Astronomy\Time::centuries($tt);
        [$dp,$de]=\Astronomy\Time::nutation($t);
        astro_provider_check(abs((float)$o['nutation_longitude_arcsec']-rad2deg($dp)*3600)<1e-12&&
            abs((float)$o['nutation_obliquity_arcsec']-rad2deg($de)*3600)<1e-12&&
            abs((float)$o['true_obliquity_degrees']-rad2deg(\Astronomy\Time::trueObliquity($t)))<1e-12,'Pinned nutation and obliquity');
        astro_provider_check(abs((float)$o['delta_t_model_seconds']-\Astronomy\Time::deltaT($tt))<1e-12&&
            abs((float)$o['gmst_degrees']-\Astronomy\Time::meanSiderealTime($ut))<1e-12,'Pinned Delta T and GMST');
        $axis=['id'=>'test','longitude_degrees'=>'137.125','latitude_degrees'=>'-23.375'];
        $base=['source_frame'=>'icrs','target_frame'=>'icrs','utc'=>$epoch,'directions'=>[$axis]];
        foreach($allFrames as $frame) {
            $r=cms_core_api_call('block.astronomy.celestial_transform',array_replace($base,['target_frame'=>$frame]),null,1);
            $v=$r['directions'][0];
            $b=cms_core_api_call('block.astronomy.celestial_transform',array_replace($base,['source_frame'=>$frame,
                'directions'=>[['id'=>'test','longitude_degrees'=>$v['longitude_degrees'],'latitude_degrees'=>$v['latitude_degrees']]]]),null,1)['directions'][0];
            $d=deg2rad((float)$b['longitude_degrees']-(float)$axis['longitude_degrees']);
            astro_provider_check(abs(atan2(sin($d),cos($d)))<1e-11&&abs((float)$b['latitude_degrees']-(float)$axis['latitude_degrees'])<1e-9,
                'Celestial frame roundtrip '.$frame);
        }
        // Direct precession of an ecliptic J2000 basis direction.
        $frameDirection=cms_core_api_call('block.astronomy.celestial_transform',['source_frame'=>'mean-ecliptic-j2000','target_frame'=>'mean-ecliptic-of-date',
            'utc'=>$epoch,'directions'=>[['id'=>'basis','longitude_degrees'=>'0','latitude_degrees'=>'0']]],null,1)['directions'][0];
        $expected=\Astronomy\Precession::toDate([1.0,0.0,0.0],$t);
        foreach($expected as $i=>$value) astro_provider_check(abs((float)$frameDirection['vector'][$i]-$value)<1e-12,'Direct precession basis parity');
        $frameDirection=cms_core_api_call('block.astronomy.celestial_transform',['source_frame'=>'true-ecliptic-of-date','target_frame'=>'true-equatorial-of-date',
            'utc'=>$epoch,'directions'=>[['id'=>'solstitial','longitude_degrees'=>'90','latitude_degrees'=>'0']]],null,1)['directions'][0];
        astro_provider_check(abs((float)$frameDirection['longitude_degrees']-90)<1e-9&&
            abs((float)$frameDirection['latitude_degrees']-(float)$o['true_obliquity_degrees'])<1e-9,'True ecliptic/equatorial orientation');
        $sun=$eq['positions'][0];
        $frameDirection=cms_core_api_call('block.astronomy.celestial_transform',['source_frame'=>'true-equatorial-of-date','target_frame'=>'earth-rotating-equatorial',
            'utc'=>$epoch,'directions'=>[['id'=>'sun','longitude_degrees'=>$sun['right_ascension_degrees'],
                'latitude_degrees'=>$sun['declination_degrees']]]],null,1)['directions'][0];
        $d=deg2rad((float)$frameDirection['longitude_degrees']-(float)$sun['right_ascension_degrees']+(float)$eq['gast_degrees']);
        astro_provider_check(abs(atan2(sin($d),cos($d)))<1e-11&&
            abs((float)$frameDirection['latitude_degrees']-(float)$sun['declination_degrees'])<1e-9,'Earth rotation without polar motion');
        foreach(['geocentric','topocentric-geometric'] as $mode) {
            $observer=['latitude'=>'51.4779','longitude'=>'0.1234','height_m'=>'1234.5'];
            $v=cms_core_api_call('block.astronomy.visibility_sample',['utc'=>$epoch,'bodies'=>['moon','mars'],'mode'=>$mode,'observer'=>$observer,
                'minimum_altitude_degrees'=>'10','maximum_solar_altitude_degrees'=>'-12','minimum_solar_separation_degrees'=>'15'],null,1);
            $local=cms_core_api_call('block.astronomy.observer_directions',['utc'=>$epoch,'bodies'=>['sun','moon','mars'],
                'mode'=>$mode,'observer'=>$observer],null,1);
            $dirs=array_column($local['local']['directions'],null,'id');
            astro_provider_check($v['solar_altitude_degrees']===$dirs['sun']['altitude_degrees']&&count($v['directions'])===2,'Visibility uses one solar/local sample');
            foreach($v['directions'] as $row) {
                $d=$dirs[$row['id']];$dot=0.0;
                foreach($d['enu_unit'] as $i=>$x) $dot+=(float)$x*(float)$dirs['sun']['enu_unit'][$i];
                $angle=rad2deg(acos(max(-1.0,min(1.0,$dot))));
                astro_provider_check(abs((float)$row['solar_separation_degrees']-$angle)<1e-8&&
                    $row['altitude_degrees']===$d['altitude_degrees'],'Local solar separation and altitude');
                astro_provider_check($row['passes_geometry_filter']===((float)$d['altitude_degrees']>=10&&
                    (float)$v['solar_altitude_degrees']<=-12&&$angle>=15),'Explicit geometric filter');
            }
        }
    }
    $historic=cms_core_api_call('block.astronomy.earth_orientation',['utc'=>-2208988800],null,1);
    astro_provider_check($historic['time_coverage']==='historical-ut1-label'&&$historic['tai_minus_utc_seconds']===null&&
        $historic['ut1_minus_utc_seconds']===null,'No historical UTC/TAI fabrication');
    $future=cms_core_api_call('block.astronomy.earth_orientation',['utc'=>7258118400],null,1);
    astro_provider_check($future['time_coverage']==='forecast-or-extrapolation','Future Earth orientation not observed');
    require __DIR__.'/astro-calculations-provider-events.php';
}
$input=['profile'=>'western-horary','local_time'=>'2000-01-01T12:00:00','zone'=>'UTC','offset'=>'','latitude'=>'51.4779','longitude'=>'0',
    'ayanamsa'=>'profile','houses'=>'profile','nodes'=>'profile'];
$a=mod_astro_calculations__chart($input,$p);
require_once dirname(__DIR__).'/modules/astro-calculations/charts.php';
// Same UTC and longitude on either side of the equator give the same geocentric
// longitudes. Each observer's own ascendant and meridian orient the paper wheel.
$south=mod_astro_calculations__chart(array_replace($input,['latitude'=>'-51.4779']),$p);
astro_provider_check(array_column($south['positions'],'longitude')===array_column($a['positions'],'longitude'),'Hemispheres retain geocentric longitudes');
foreach([$a,$south] as $local) {
    $wheel=mod_astro_calculations__wheel($local);
    astro_provider_check($wheel['asc']===[39.0,210.0]&&$wheel['mc'][1]<210,'Meridian above horizon on both midlatitude charts');
}
$b=mod_astro_calculations__chart(array_replace($input,['profile'=>'jyotish-natal']),$p);
$c=mod_astro_calculations__chart(array_replace($input,['profile'=>'prashna','nodes'=>'true']),$p);
foreach([$a,$b,$c] as $chart) {
    astro_provider_check(count($chart['positions'])===12&&count($chart['cusps'])===12,'Complete provider result');
    astro_provider_check((float)$chart['engine']['jd_tt']>(float)$chart['engine']['jd_ut1'],'TT and UT1 distinct');
    astro_provider_check($chart['engine']['provider']==='edulazaro/astronomy'&&$chart['engine']['version']==='1.0.4','Pinned engine identity');
    astro_provider_check(abs(abs(mod_astro_calculations__signed_angle((float)$chart['positions'][10]['longitude']-(float)$chart['positions'][11]['longitude']))-180)<1e-7,'Opposite nodes');
}
astro_provider_check((float)$a['positions'][0]['longitude']>279&&(float)$a['positions'][0]['longitude']<282,'Coarse J2000 Sun sanity, not an independent precision reference');
astro_provider_check((float)$b['ayanamsa_degrees']>23&&(float)$b['ayanamsa_degrees']<25,'Coarse Lahiri sanity');
astro_provider_check($a['sha256']===mod_astro_calculations__chart($input,$p)['sha256'],'Repeat actual calculation');
$lunar=mod_astro_calculations__lunar_window(['start_utc'=>'2000-01-01T12:00:00Z','end_utc'=>'2000-01-03T12:00:00Z','ayanamsa'=>'lahiri'],$p);
require_once dirname(__DIR__).'/modules/astro-calendar/model.php';
$calendar=mod_astro_calendar__render($lunar,'Asia/Kolkata');
astro_provider_check(count($lunar['events'])>0&&count($calendar['events'])===count($lunar['events']),'Actual ephemeris lunar transitions and calendar');
$transit=mod_astro_calculations__transit_window($b,['start_utc'=>'2000-01-01T12:00:00Z','end_utc'=>'2000-01-10T12:00:00Z','body'=>'moon','natal_body'=>'moon','aspect'=>60],$p);
astro_provider_check(count($transit['scan']['events'])>0,'Actual ephemeris lunar sextile crossing in a bounded window');
echo "ASTRO_ACTUAL_EVENTS_AND_CALENDAR=PASS\n";
require_once dirname(__DIR__).'/modules/astro-calendar/panchang.php';
$localInput=['date'=>'2024-06-21','zone'=>'Europe/London','latitude'=>'51.4779','longitude'=>'0','ayanamsa'=>'lahiri','sunrise_convention'=>'standard-upper-limb'];
$solar=mod_astro_calculations__panchang_window($localInput,$p);
$local=mod_astro_calendar__panchang($solar);
astro_provider_check($solar['day']['state']==='rise-then-set'&&count($local['limbs'])===4&&count($local['traditional_day'])===1,'Actual solar/lunar day at fixed Greenwich fixture');
$rise=mod_astro_calculations__event_time($solar['day']['events'][0]['from_utc']);
$set=mod_astro_calculations__event_time($solar['day']['events'][1]['from_utc']);
astro_provider_check($set-$rise>15*3600&&$set-$rise<18*3600,'Coarse Greenwich summer daylight sanity, not independent precision');
$centre=mod_astro_calculations__panchang_window(array_replace($localInput,['sunrise_convention'=>'geometric-centre']),$p);
astro_provider_check(strcmp($centre['day']['events'][0]['from_utc'],$solar['day']['events'][0]['from_utc'])>0&&strcmp($centre['day']['events'][1]['from_utc'],$solar['day']['events'][1]['from_utc'])<0,'Geometric centre day shorter than standard upper limb');
foreach(['2024-06-21'=>'sampled-above','2024-12-21'=>'sampled-below'] as $date=>$expected) {
    $polar=mod_astro_calculations__panchang_window(array_replace($localInput,['date'=>$date,'zone'=>'Europe/Oslo','latitude'=>'69.65','longitude'=>'18.96']),$p);
    $pd=mod_astro_calendar__panchang($polar);
    astro_provider_check($polar['day']['state']===$expected&&!$pd['limbs']&&!$pd['traditional_day']&&!$pd['rahu_kala'],'Actual polar fixture '.$date);
}
echo "ASTRO_ACTUAL_LOCAL_PANCHANG_AND_POLAR=PASS\n";
echo json_encode(['greenwich_fixture'=>$solar['day'],'standard_centre_comparison'=>$centre['day']['events']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
require_once dirname(__DIR__).'/modules/astro-calculations/months.php';
require_once dirname(__DIR__).'/modules/astro-calendar/months.php';
$month=mod_astro_calendar__month_render(mod_astro_calculations__month_window(
    ['anchor_utc'=>'2026-06-01T12:00:00Z','ayanamsa'=>'lahiri'],$p),'Asia/Kolkata');
astro_provider_check($month['amanta']['state']==='adhika'&&$month['amanta']['name']==='Jyeshtha'&&$month['amanta']['ingress_count']===0,
    'Actual June 2026 intercalary Jyeshtha classification; compare published Drik Panchang, not arcsecond qualification');
astro_provider_check($month['purnimanta']['state']==='exceptional-review','Do not invent exceptional Purnimanta convention');
echo "ASTRO_ACTUAL_ADHIKA_JYESHTHA_2026=PASS\n";
echo json_encode(['month_fixture'=>$month['amanta']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
require_once dirname(__DIR__).'/modules/astro-calculations/comparison.php';
$actual=mod_astro_calculations__facts($b);
if($root===mod_astro_calculations__candidate_root()) {
    $before=$b;
    foreach(['geometric-centre','standard-upper-limb'] as $convention) {
        $expanded=mod_astro_calculations__solar_strength($b,$convention);
        $strength=$expanded['strength'];$period=$expanded['solar_period'];
        astro_provider_check($expanded['snapshot_sha256']===$b['sha256']&&$expanded['sunrise_convention']===$convention&&
            $period['state']==='bounded'&&$strength['version']===5&&$strength['tribhaga_state']==='stable'&&
            !$strength['complete']&&!in_array('tribhaga',$strength['missing_kala'],true),'Saved natal solar-strength composition');
        $scores=array_column($strength['tribhaga_evidence'][0]['rows'],'virupas','body');
        $e=$expanded['tropical_evidence'];$tropicalLongitudes=array_column($e['positions'],'longitude','body');
        astro_provider_check($e['engine']===$period['engine']&&$e['utc']===$period['utc']&&count($tropicalLongitudes)===7&&
            !in_array('ayana',$strength['missing_kala'],true),'Tropical evidence from same pinned provider and epoch');
        foreach($strength['rows'] as $row) {
            $aya=cms_core_api_call('block.astrology.bala_ayana',['body'=>$row['body'],'tropical_longitude'=>$tropicalLongitudes[$row['body']]],null,1);
            astro_provider_check($row['kala_parts']['tribhaga']===$scores[$row['body']]&&
                abs((float)$row['kala_parts']['ayana']-(float)$aya['virupas'])<=0.000001,
                'Typed Tribhaga and Ayana');
            astro_provider_check($row['kala_candidate_total']===null&&$row['kala_parts']['varsha']===null&&
                $row['kala_parts']['masa']===null&&$row['kala_parts']['dina']===null&&$row['kala_parts']['hora']===null,
                'Unverified calendar evidence never scored');
            if(!in_array($row['body'],['sun','moon'],true))
                astro_provider_check($row['cheshta']===null,'No invented traditional motion inputs');
        }
        astro_provider_check($b===$before,'Solar strength does not modify the chart');
    }
    $wrong=$b;$wrong['engine']['commit']=str_repeat('f',40);unset($wrong['sha256']);
    $wrong['sha256']=hash('sha256',json_encode($wrong,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    try {mod_astro_calculations__solar_strength($wrong,'geometric-centre');throw new LogicException('Mismatched engine accepted');}
    catch(VedaAstroUnavailable $e) {astro_provider_check($e->getMessage()==='engine_mismatch','Saved ephemeris identity enforced');}
    $wrong=$b;$wrong['ayanamsa_degrees']='0.0000000000';unset($wrong['sha256']);
    $wrong['sha256']=hash('sha256',json_encode($wrong,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    try {mod_astro_calculations__solar_strength($wrong,'geometric-centre');throw new LogicException('Mismatched ayanamsa accepted');}
    catch(VedaAstroUnavailable $e) {astro_provider_check($e->getMessage()==='engine_mismatch','Saved chart and tropical resampling agreement enforced');}
    // This test is specific to the canonical deployment; stdout remains
    // byte-identical to the isolated-provider result for the parity gate.
    fwrite(STDERR,"ASTRO_OWN_CHART_SOLAR_STRENGTH=PASS\n");
}
astro_provider_check(count($actual['strength']['rows'])===7&&$actual['strength']['complete']===false&&count($actual['yoga_conditions']['rows'])===17&&$actual['ashtakavarga']['total']===337&&count($actual['graha_drishti']['rows'])===13&&$actual['yogini']['state']==='candidate','Actual natal derived facts');
$second=mod_astro_calculations__chart(array_replace($input,['profile'=>'jyotish-natal','local_time'=>'2000-01-03T12:00:00']),$p);
$matched=mod_astro_calculations__compare($b,$second,'synastry');
astro_provider_check($matched['ashtakuta']['state']==='candidate'&&count($matched['ashtakuta']['reference_as_a']['components'])===8,'Real provider two natal snapshots');
echo "ASTRO_ACTUAL_TRADITIONAL_METHODS=PASS\n";
echo "ASTRO_PROVIDER_SMOKE=PASS\n";
echo json_encode(['engine'=>$a['engine'],'western_sun'=>$a['positions'][0]['longitude'],'western_moon'=>$a['positions'][1]['longitude'],
    'lahiri'=>$b['ayanamsa_degrees'],'western_receipt'=>$a['sha256'],'sidereal_receipt'=>$b['sha256']],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";

require __DIR__.'/astro-calculations-provider-terrain.php';
