<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
function ac_check(bool $ok,string $label): void {if(!$ok)throw new LogicException($label);}
function ac_near(float $a,float $b,float $tol,string $label): void {ac_check(abs($a-$b)<=$tol,$label.' '.$a.' vs '.$b);}
function ac_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){return;}throw new LogicException('Expected angular locus rejection');}
function ac_lines(array $m): array {return array_column($m['lines'],null,'kind');}
// Independently evaluate the physical horizon equation in geographic
// coordinates. This is a test oracle, not a second production solver.
function ac_residual(array $in,array $v): float {
    $phi=deg2rad((float)$v['latitude']);$d=deg2rad((float)$in['declination_degrees']);
    $h=deg2rad((float)$in['gast_degrees']+(float)$v['longitude']-(float)$in['right_ascension_degrees']);
    $s=sin($phi)*sin($d)+cos($phi)*cos($d)*cos($h);
    if($in['mode']==='topocentric-geometric') {
        $f=1/298.257223563;$e2=$f*(2-$f);
        $s-=6378.137*sqrt(1-$e2*sin($phi)**2)/(float)$in['distance_km'];
    }
    return $s;
}
$base=['right_ascension_degrees'=>'0','declination_degrees'=>'0','distance_km'=>null,'gast_degrees'=>'0',
    'mode'=>'geocentric','latitude_limit_degrees'=>'89.999','samples_per_arc'=>24];
$run=static fn(array $x):array=>cms_core_api_call('block.astronomy.angular_loci',$x,null,2);
ac_check(!class_exists('CmsAstronomyCandidate',false),'Catalogue must be lazy');
$r=$run($base);$l=ac_lines($r);
ac_check(array_keys($l)===['rise','set','upper_meridian','lower_meridian'],'Four physical loci');
foreach(['rise'=>-90,'set'=>90,'upper_meridian'=>0,'lower_meridian'=>-180] as $k=>$lon) {
    ac_check(count($l[$k]['vertices'])===25,'Equator sample count '.$k);
    foreach($l[$k]['vertices'] as $p) ac_near((float)$p['longitude'],$lon,1e-7,'Equator longitude '.$k);
}
ac_near((float)$l['rise']['vertices'][0]['latitude'],89.999,1e-7,'North cap');
ac_near((float)$l['rise']['vertices'][24]['latitude'],-89.999,1e-7,'South cap');
ac_check($l['rise']['state']==='latitude-clipped'&&$l['set']['state']==='latitude-clipped','Explicit pole clipping');
$cases=0;$samples=0;
foreach(['geocentric','topocentric-geometric'] as $mode) foreach([-89.999,-60,-23.4,-1,0,1,23.4,60,89.999] as $dec)
foreach([0,179.75,359.9] as $ra) {
    $in=array_replace($base,['mode'=>$mode,'declination_degrees'=>(string)$dec,'right_ascension_degrees'=>(string)$ra,
        'gast_degrees'=>'37.25','distance_km'=>'384400','latitude_limit_degrees'=>'85']);
    $r=$run($in);$l=ac_lines($r);
    foreach(['rise','set'] as $k) {
        ac_check(count($l[$k]['vertices'])===25,'Complete sampled horizon '.$mode.' '.$dec);
        foreach($l[$k]['vertices'] as $i=>$v) {
            ac_near(ac_residual($in,$v),0,3e-10,'Independent horizon equation');
            $h=deg2rad((float)$in['gast_degrees']+(float)$v['longitude']-(float)$in['right_ascension_degrees']);
            if($i>0&&$i<24) ac_check($k==='rise'?sin($h)<0:sin($h)>0,'Correct east/west branch');
            ++$samples;
        }
    }
    foreach($l as $line) foreach($line['parts'] as $part) {
        for($j=1;$j<count($part);$j++) ac_check(abs((float)$part[$j]['longitude']-(float)$part[$j-1]['longitude'])<=180,'No rendered seam jump');
    }
    ++$cases;
}
$in=array_replace($base,['mode'=>'topocentric-geometric','distance_km'=>'384400']);
$l=ac_lines($run($in));$mid=$l['rise']['vertices'][12];
ac_near((float)$mid['latitude'],0,1e-9,'Equatorial moon-like midpoint');
ac_near((float)$mid['longitude'],-rad2deg(acos(6378.137/384400)),1e-9,'Topocentric horizontal parallax');
$l=ac_lines($run(array_replace($base,['right_ascension_degrees'=>'179','declination_degrees'=>'23.4'])));
ac_check(count($l['rise']['parts'])>1||count($l['set']['parts'])>1,'Horizon antimeridian split');
foreach([-90,90] as $d) {
    $r=$run(array_replace($base,['declination_degrees'=>(string)$d]));
    ac_check($r['submeridian_longitude']===null,'Axial direction no meridian');
    foreach($r['lines'] as $line) ac_check($line['state']==='indeterminate-axis'&&$line['vertices']===[]&&$line['parts']===[],'Axial degeneracy');
}
foreach([['mode'=>'bad'],['samples_per_arc'=>181],['samples_per_arc'=>1],['latitude_limit_degrees'=>'90'],
    ['latitude_limit_degrees'=>'NaN'],['right_ascension_degrees'=>'360'],['declination_degrees'=>'91'],
    ['gast_degrees'=>'-1'],['mode'=>'topocentric-geometric'],['mode'=>'topocentric-geometric','distance_km'=>'6378'],
    ['distance_km'=>'1e999']] as $bad) ac_reject(fn()=>$run(array_replace($base,$bad)));
foreach(['equatorial_sample','angular_loci','astrocartography','local_directions','observer_directions','angular_intersections','body_line_intersections','angular_locus_distances'] as $name) {
    $d=cms_core_api_definitions()['block.astronomy.'.$name];
    ac_check($d['version']===(in_array($name,['angular_loci','astrocartography'],true)?2:1)&&!isset($d['calculation'])&&$d['effect']==='read','Internal typed operation');
}
echo "ASTRO_ANGULAR_LOCI=PASS cases=$cases horizon_vertices=$samples\n";


// Analytic seam roots, rather than interpolated render vertices.
$seamChecks=0;
foreach(['geocentric','topocentric-geometric'] as $mode) {
    $in=array_replace($base,['mode'=>$mode,'right_ascension_degrees'=>'179','declination_degrees'=>'23.4','distance_km'=>'384400']);
    $map=$run($in);$found=0;
    ac_check($map['seam_policy']==='analytic-physical-seam-v1','Physical seam policy');
    foreach(array_slice($map['lines'],0,2) as $line) {
        ac_check($line['seam_state']==='exact'&&count($line['parts'])>0,'Resolved exact seam');
        foreach($line['parts'] as $part) foreach($part as $v) if(abs((float)$v['longitude'])===180.0) {
            ac_near(ac_residual($in,$v),0,3e-10,'Exact physical seam residual');++$found;++$seamChecks;
        }
    }
    ac_check($found>=2,'Paired seam endpoints');
}
// Target spacing controls the number of intervals; an impossible request
// remains explicitly budget-limited. Bound is surface path length, not
// a screen-space error tolerance.
$r=$run($base+['max_arc_step_m'=>'2000000']);
foreach($r['lines'] as $line) {
    ac_check($line['sampling_state']==='target-met'&&$line['sample_intervals']<24&&
        count($line['vertices'])===$line['sample_intervals']+1&&(float)$line['max_arc_step_bound_m']<=2000000.00001,'Target-controlled sampling');
}
$r=$run($base+['max_arc_step_m'=>'1']);
foreach($r['lines'] as $line) ac_check($line['sampling_state']==='budget-limited'&&$line['sample_intervals']===24,'Explicit sampling budget');
ac_reject(fn()=>$run($base+['max_arc_step_m'=>'0.5']));
ac_reject(fn()=>$run($base+['max_arc_step_m'=>'20000001']));
// Discrete intersections of physical constraints. One selected rising
// branch at longitude -45 for a direction of declination 30 degrees.
$sky=static fn($ra,$dec,$d,$kind)=>['right_ascension_degrees'=>(string)$ra,'declination_degrees'=>(string)$dec,'distance_km'=>$d,'kind'=>$kind];
$cross=['gast_degrees'=>'0','mode'=>'geocentric','latitude_limit_degrees'=>'85',
    'a'=>$sky(0,30,null,'rise'),'b'=>$sky(315,0,null,'upper_meridian')];
$intersect=static fn(array $x)=>cms_core_api_call('block.astronomy.angular_intersections',$x,null,1);
$r=$intersect($cross);
ac_check($r['state']==='ok'&&count($r['points'])===1,'One selected rising/meridian intersection');
$v=$r['points'][0];ac_near((float)$v['longitude'],-45,1e-8,'Crossing longitude');
ac_near((float)$v['latitude'],rad2deg(atan(-cos(deg2rad(30))*cos(deg2rad(45))/sin(deg2rad(30)))),1e-8,'Independent crossing latitude');
$r=$intersect(array_replace($cross,['a'=>$sky(0,30,null,'set')]));
ac_check($r['state']==='disjoint'&&$r['points']===[],'Opposite horizon branch rejected');
$r=$intersect(array_replace($cross,['a'=>$sky(0,0,null,'rise'),'b'=>$sky(315,30,null,'rise')]));
ac_check($r['state']==='ok'&&count($r['points'])===1,'Two horizon constraints');
$v=$r['points'][0];ac_near((float)$v['longitude'],-90,1e-8,'Two horizons longitude');
foreach([$sky(0,0,null,'rise'),$sky(315,30,null,'rise')] as $direction)
    ac_near(ac_residual($direction+['gast_degrees'=>'0','mode'=>'geocentric'],$v),0,1e-10,'Both horizon equations');
$top=array_replace($cross,['mode'=>'topocentric-geometric','a'=>$sky(0,30,'384400','rise'),'b'=>$sky(315,0,'149597870','upper_meridian')]);
$r=$intersect($top);ac_check($r['state']==='ok'&&count($r['points'])===1,'Finite-distance crossing');
ac_near(ac_residual($top['a']+$top,$r['points'][0]),0,1e-10,'Finite-distance intersection equation');
ac_near((float)$r['points'][0]['longitude'],-45,1e-8,'Finite-distance meridian');
$r=$intersect(array_replace($cross,['b'=>$cross['a']]));
ac_check($r['state']==='coincident-constraint'&&$r['points']===[],'Coincident constraint not invented crossing');
$r=$intersect(array_replace($cross,['a'=>$sky(0,0,null,'upper_meridian'),'b'=>$sky(90,0,null,'upper_meridian')]));
ac_check($r['state']==='disjoint','Pole-only meridian intersection outside band');
ac_reject(fn()=>$intersect(array_replace($cross,['a'=>$sky(0,0,null,'bad')])));
echo "ASTRO_PHYSICAL_CROSSINGS_AND_SAMPLING=PASS seam_vertices=$seamChecks\n";

// The same ordered regression entrypoint, with bounded coherent companions.
require __DIR__.'/astro-cartography-frames.php';
require __DIR__.'/astro-cartography-state-shadows.php';
require __DIR__.'/astro-cartography-event-refinement.php';
require __DIR__.'/astro-cartography-solar-terrain.php';
