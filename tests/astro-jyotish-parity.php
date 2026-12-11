<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require getcwd().'/modules/astro-jyotish/method.php';
require getcwd().'/modules/astro-calculations/provider.php';
require getcwd().'/modules/astro-calculations/facts.php';
$provider=new VedaAstroPhpCandidate(mod_astro_calculations__candidate_root());
foreach([['2000-01-01T12:00','UTC','51.48','0'],['2024-04-08T15:00','America/Sao_Paulo','-23.55','-46.63']] as [$time,$zone,$lat,$lon]) {
    $in=['local_time'=>$time,'zone'=>$zone,'offset'=>'','latitude'=>$lat,'longitude'=>$lon];
    $f=mod_astro_jyotish__chart($in);$chart=$f['chart'];
    $old=mod_astro_calculations__chart($in+['profile'=>'jyotish-natal'],$provider);
    $maps=mod_astro_calculations__vargas($old);
    $rows=array_column($maps['rows'],'signs','body');
    foreach($chart['maps'] as $map) if(count($map['signs'])!==16||$rows[$map['body']]!==$map['signs']) throw new LogicException('Division mismatch');
    if($f['vimshottari']!==mod_astro_calculations__vimshottari($old)||$f['yogini']!==mod_astro_calculations__yogini($old)
        ||$f['strength']!==mod_astro_calculations__strength($old,$maps)) throw new LogicException('Periods or partial strengths differ');
    $reading=mod_astro_jyotish__reading($f);$message=mod_astro_jyotish__messages($reading,'ru');
    if(json_decode($message[1]['content'],true)!==['language'=>'ru','reading'=>$reading]||!$reading['sthana_leaders']
        ||array_intersect(['utc','latitude','longitude','inputs','chart'],array_keys($reading))) throw new LogicException('Reading projection');
}
echo "JYOTISH_PARITY=PASS 16 maps, 2 dasha systems, partial Shadbala, local interpretation and minimal AI payload\n";
