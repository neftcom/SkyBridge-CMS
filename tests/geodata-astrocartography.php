<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__).'/system/core/visualizer/astrocartography-preview.php';
// Independently supplied explicit apparent direction: no ephemeris needed.
$input=['right_ascension_degrees'=>'0','declination_degrees'=>'0','distance_km'=>null,'gast_degrees'=>'0',
    'mode'=>'geocentric','latitude_limit_degrees'=>'60','samples_per_arc'=>24];
$map=cms_core_api_call('block.astronomy.angular_loci',$input,null,2);
$sample=['engine'=>['provider'=>'fixture','version'=>'1','commit'=>'fixture','data_sha256'=>str_repeat('a',64),'frame'=>'fixture'],
    'equatorial_frame'=>'apparent-geocentric-true-equator-of-date','utc'=>946728000,'jd_tt'=>'2451545',
    'jd_ut1'=>'2451545','gast_degrees'=>'0','positions'=>[['body'=>'sun','right_ascension_degrees'=>'0',
        'declination_degrees'=>'0','distance_km'=>null]],'maps'=>[['body'=>'sun','map'=>$map]]];
$styles=[];foreach(['rise','set','upper_meridian','lower_meridian'] as $i=>$kind)
    $styles[]=['body'=>'sun','kind'=>$kind,'color'=>['#aa5533','#1166aa','#337744','#aa7733'][$i],'stroke_width'=>'2'];
$out=cms_geodata_astrocartography_preview($review,$directory,$sample,$styles);
tile_check(array_column($out['scene']['layers'],'id')===['tiles','astro-sun-rise','astro-sun-set',
    'astro-sun-upper_meridian','astro-sun-lower_meridian','attribution'],'Shared raster/physical-locus layers');
$coverage=array_column($out['coverage'],null,'kind');
tile_check($coverage['lower_meridian']['drawn_runs']>0&&$coverage['upper_meridian']['drawn_runs']===0&&
    $coverage['upper_meridian']['omitted_segments']>0,'Regional map excludes unrelated angular loci');
tile_check($out['engine']===$sample['engine']&&$out['utc']===$sample['utc']&&
    str_contains($out['svg'],'data:image/png;base64,')&&str_contains($out['svg'],'Synthetic &amp; reviewed'),
    'Original ephemeris and reviewed raster attribution');
$bad=$sample;$bad['maps'][0]['map']['lines'][3]['seam_state']='indeterminate';
$bad['maps'][0]['map']['lines'][3]['parts']=$sample['maps'][0]['map']['lines'][3]['parts'];
$x=cms_geodata_astrocartography_preview($review,$directory,$bad,$styles);
$c=array_column($x['coverage'],null,'kind');
tile_check($c['lower_meridian']['drawn_runs']===0,'Indeterminate physical seams are not fabricated');
tile_reject(fn()=>cms_geodata_astrocartography_preview($review,$directory,$sample,array_slice($styles,1)));
echo "GEODATA_ASTROCARTOGRAPHY=PASS\n";
