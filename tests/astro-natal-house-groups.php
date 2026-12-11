<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli')exit(2);
require_once dirname(__DIR__).'/modules/astro-natal/method.php';
$cusps=[];
foreach(range(1,12) as $house)$cusps[]=['house'=>$house,'longitude'=>number_format((350+30*($house-1))%360,10,'.','')];
$members=['sun'=>350,'moon'=>80,'mercury'=>170,'venus'=>260,'mars'=>20,'jupiter'=>110,'saturn'=>200,'uranus'=>290,'neptune'=>50,'pluto'=>349];
$positions=[];
foreach($members as $id=>$degrees)$positions[]=['body'=>$id,'longitude'=>number_format($degrees,10,'.',''),'speed'=>'0'];
$input=['ascendant'=>'350.0000000000','midheaven'=>'260.0000000000','positions'=>$positions];
$figure=cms_core_api_call('block.astrology.western_figure',$input+['cusps'=>$cusps],null,1);
$figure['natal']=cms_core_api_call('block.astrology.western_natal_indicators',$input,null,1);
$reading=mod_astro_natal__reading($figure);
if($reading['house_counts']!==['angular'=>4,'succedent'=>4,'cadent'=>2]||
    $reading['house_types']!==['angular','succedent']||$reading['body_count']!==10||
    $reading['house_members']['cadent']!==[['body'=>'neptune','house'=>3],['body'=>'pluto','house'=>12]])
    throw new LogicException('House groups, tied leaders or cusp membership mismatch.');
$all=array_map(static fn(int $h):array=>['body'=>'fixture-'.$h,'house'=>$h],range(1,12));
$halves=mod_astro_natal__hemispheres($all);
foreach(['upper'=>range(7,12),'lower'=>range(1,6),'east'=>[1,2,3,10,11,12],'west'=>range(4,9)] as $id=>$houses) {
    if(array_column($halves[$id],'house')!==$houses) throw new LogicException('Hemisphere boundary '.$id);
}
if(array_sum($reading['hemisphere_counts'])!==2*$reading['body_count']) throw new LogicException('Each planet on both axes');
$messages=mod_astro_natal__messages($reading,'ru');
$packet=json_decode($messages[1]['content'],true,16,JSON_THROW_ON_ERROR);
if($packet!==['language'=>'ru','reading'=>$reading])throw new LogicException('AI evidence differs from local rule.');
echo "NATAL_HOUSE_RULES=PASS exact cusps, tied leaders, ten bodies, identical AI evidence\n";

$angles=['sun'=>'0.0000000000','moon'=>'179.0000000000','mars'=>'90.0000000000'];
$three=[];
foreach($angles as $body=>$angle)$three[]=['body'=>$body,'longitude'=>$angle,'speed'=>'0'];
$threeInput=array_replace($input,['positions'=>$three]);
$n=cms_core_api_call('block.astrology.western_natal_indicators',$threeInput,null,1);
$pattern=mod_astro_natal__pattern_facts($n['patterns'][0]);
if($pattern['id']!=='t-square'||$pattern['focal']!=='mars'||count($pattern['closest'])!==1||
    $pattern['closest'][0]['aspect']!==90||(float)$pattern['closest'][0]['orb']!==0.0)
    throw new LogicException('Closest edge of the T-square');
$threeInput['positions'][1]['longitude']='180.0000000000';
$n=cms_core_api_call('block.astrology.western_natal_indicators',$threeInput,null,1);
if(mod_astro_natal__pattern_facts($n['patterns'][0])['closest']!==$n['patterns'][0]['edges'])
    throw new LogicException('All three exact edges tie');
echo "NATAL_PATTERN_RULES=PASS focal planet, smallest orb, all exact ties\n";
