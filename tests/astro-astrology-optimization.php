<?php
// SPDX-License-Identifier: MIT
// Synthetic regression fixtures: no external ephemeris or site database.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
cms_core_service_block_load('astrology');
$names=['sun','moon','mars','mercury','jupiter','venus','saturn'];
$all=[...$names,'uranus','neptune','pluto'];
$seed=6217;$random=static function(int $n)use(&$seed):int {$seed=($seed*1664525+1013904223)&0xffffffff;return ($seed>>8)%$n;};
$fixtures=['aspects_sparse'=>[],'aspects_dense'=>[],'shadbala'=>[],'pair_repeated'=>[],'pair_distinct'=>[]];
$degrees=[0,30,45,60,72,90,120,135,144,150,180];
for($i=0;$i<384;++$i){
    $ids=array_slice($all,0,3+$i%8);$edges=[];
    $density=[0,10,25,40,65,90,100][$i%7];
    foreach($ids as $j=>$a) for($k=$j+1;$k<count($ids);++$k) {
        $b=$ids[$k];if($random(100)>=$density)continue;
        $edges[]=['a'=>$i%2?$b:$a,'b'=>$i%2?$a:$b,'aspect'=>$degrees[$random(count($degrees))],'orb'=>number_format($random(1000)/1000,6,'.','')];
    }
    if($i%3===0){$ids=array_reverse($ids);$edges=array_reverse($edges);}
    $fixtures[$density>=90?'aspects_dense':'aspects_sparse'][]=[array_map(static fn($id)=>['body'=>$id],$ids),$edges];
}
// Deliberate complete patterns to verify successful figures, not only rejection.
foreach([[0,120,240],[0,180,90],[0,60,210],[0,60,120],[0,90,180,270],[0,60,180,240],[0,120,240,180],[0,60,120,180,240,300]] as $angles) {
    $ids=array_slice($all,0,count($angles));$edges=[];
    foreach($ids as $j=>$a) for($k=$j+1;$k<count($ids);++$k){$d=abs($angles[$j]-$angles[$k]);$edges[]=['a'=>$a,'b'=>$ids[$k],'aspect'=>min($d,360-$d),'orb'=>'0.000000'];}
    $fixtures['aspects_dense'][]=[array_map(static fn($id)=>['body'=>$id],array_reverse($ids)),$edges];
}
for($i=0;$i<192;++$i){
    $positions=[];foreach([...$names,'north-node','south-node'] as $j=>$name){
        $u=$i<36?((($i%12+$j*3)%12)*300000000000+intdiv($i,12)-1+3600000000000)%3600000000000:$random(3600000)*1000000;
        $lon=sprintf('%d.%010d',intdiv($u,10000000000),$u%10000000000);
        $sign=cms_astrology_varga_sign($lon,1);$vargas=[];
        if($j<7)foreach([1,2,3,7,9,12,30] as $n)$vargas[]=cms_astrology_varga_sign($lon,$n);
        $positions[]=['body'=>$name,'longitude'=>$lon,'sign'=>$sign,'vargas'=>$vargas];
    }
    if($i%2)$positions=array_reverse($positions);
    $fixtures['shadbala'][]=[['ascendant'=>'0.0000000000','midheaven'=>'270.0000000000','jd_ut1'=>(string)(2451545+$i/24),'geographic_longitude'=>(string)(($i*15)%361-180),'positions'=>$positions,'rounded_boundary_disagreement'=>($i%2===0)]];
}
// Exact angular batches with repeated and distinct inputs, including wrap,
// signed zero, tiny angles, stationary and moving aspects.
foreach(['major','minor','angles'] as $profile) for($i=0;$i<24;++$i) {
    $pairs=[];$distinct=[];
    for($j=0;$j<100;++$j) {
        $left=($j%10)*30;$right=(intdiv($j,10)*30+$i)%360;
        $speed=[null,'0','-0.1','0.1','1e-11'][$j%5];
        $pairs[]=['left'=>(string)$left,'right'=>(string)$right,'relative_speed'=>$speed];
        $distinct[]=['left'=>sprintf('%.17H',$random(3600000)/10000),'right'=>sprintf('%.17H',$random(3600000)/10000),'relative_speed'=>$speed];
    }
    $pairs[0]=['left'=>'0','right'=>'-0','relative_speed'=>'0'];
    $pairs[1]=['left'=>'1e-20','right'=>'0','relative_speed'=>'-0.1'];
    $fixtures['pair_repeated'][]=[$profile,$pairs];$fixtures['pair_distinct'][]=[$profile,$distinct];
}
$functions=['aspects_sparse'=>'cms_astrology_aspect_patterns','aspects_dense'=>'cms_astrology_aspect_patterns',
    'shadbala'=>'cms_astrology_shadbala_partial','pair_repeated'=>'cms_astrology_longitude_aspect_pairs',
    'pair_distinct'=>'cms_astrology_longitude_aspect_pairs'];
// Pre-optimization digests from the same five deterministic fixtures.
$expected=[
    'aspects_sparse'=>'f9d1968bb75cc56190cc1f756f4a01f995ce282df8ac779a413bb4b0bc1c68eb',
    'aspects_dense'=>'7c673686203c43bec06c15f121ff3cb7606e9e000be9ef5dc13f4b12aac6b669',
    'shadbala'=>'6654a099a380bc05f7a672e7d47a3de93b7c53bf1efd65dc5313804c9d388964',
    'pair_repeated'=>'56b7ac410a2b8429bada971a1cd2c2d9f69a48eacbc02303d6beef5d1a28a0d5',
    'pair_distinct'=>'3a45d836ac4bcf9f0c49e18af90b17a3cb50bfcc3480742b3f7104987a5db133',
];
$digests=[];
foreach($fixtures as $name=>$cases){
    $fn=$functions[$name];$hash=hash_init('sha256');$count=0;
    foreach($cases as $args){$value=$fn(...$args);hash_update($hash,json_encode($value,JSON_THROW_ON_ERROR)."\n");++$count;}
    $digests[$name]=hash_final($hash);
    if($digests[$name]!==$expected[$name]) throw new LogicException("Exact regression: $name");
    echo "$name cases=$count digest={$digests[$name]}\n";
    if(in_array('--benchmark',$_SERVER['argv'],true)){
        $run=static function(int $rounds)use($cases,$fn):float {$start=hrtime(true);for($i=0;$i<$rounds;++$i)foreach($cases as $args)$fn(...$args);return (hrtime(true)-$start)/1e6;};
        $rounds=in_array($name,['aspects_sparse','aspects_dense'],true)?6:1;$run(1);$times=[];for($i=0;$i<5;++$i)$times[]=$run($rounds);sort($times);echo "$name benchmark rounds=$rounds cases=".count($cases)." median_ms=".$times[2]." samples=".json_encode($times)."\n";
    }
}
echo "ASTRO_ASTROLOGY_OPTIMIZATION=PASS\n";
