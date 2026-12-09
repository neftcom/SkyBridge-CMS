<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli')exit(2);
require dirname(__DIR__).'/modules/veda/astrology-layer.php';
require_once __DIR__.'/locale-module-contract.php';
require_once __DIR__.'/zodiac-axis-fixture.php';
require_once dirname(__DIR__).'/system/core/locale.php';
$n=0;
function ck(bool $v):void {global $n;if(!$v)throw new LogicException('Astrology layer check '.($n+1));++$n;}
$root=dirname(__DIR__);$package=cms_module_package('veda');
ck($package['requires']===[]);
ck($package['core_blocks']['astrology']===['api'=>1,'min_version'=>'0.1.12']);
foreach(['block.astronomy.angular_sample','block.geometry.normalize_exact','block.astrology.varga_sign','block.astrology.longitude_aspect_pairs'] as $op) {
    ck($package['api_operations'][$op]===1);
    cms_core_block_api_assert_caller($op,$root.'/modules/veda/astrology-layer.php',1);
}
foreach(['block.astronomy.celestial_transform','block.position.local_vectors'] as $op) {
    ck($package['api_operations'][$op]===1);
    cms_core_block_api_assert_caller($op,$root.'/modules/veda/zodiac-ring.php',1);
}
foreach(CMS_LOCALE_IDS as $lang)ck(cms_test_locale_module_contract('veda',$lang));
$epoch=946728000;
$samples=[['body'=>'sun','object_id'=>'sky-point-0-0','epoch'=>$epoch],['body'=>'moon','object_id'=>'sky-point-1-0','epoch'=>$epoch]];
$angular=['ayanamsa'=>'24','ayanamsa_delta'=>'0','positions'=>[
    ['body'=>'moon','longitude'=>'120','latitude'=>'5','speed'=>'12'],['body'=>'sun','longitude'=>'0','latitude'=>'0','speed'=>'1']]];
$frame=veda_astrology_frame($epoch,$samples,$angular);
ck($frame['positions'][0]['tropical']===['longitude'=>'0.0000000000','sign'=>1]);
ck($frame['positions'][0]['lahiri']===['longitude'=>'336.0000000000','sign'=>12]);
ck($frame['positions'][1]['tropical']['sign']===5&&$frame['positions'][1]['lahiri']['sign']===4);
ck($frame['aspects']===[['a'=>'sky-point-0-0','b'=>'sky-point-1-0','aspect'=>120,'orb'=>'0.000000']]);
$angular['positions'][0]['longitude']='142';
ck(veda_astrology_frame($epoch,$samples,$angular)['aspects']===[]);
$angular['positions'][0]['longitude']='359.99999999999';
ck(veda_astrology_frame($epoch,$samples,$angular)['positions'][1]['tropical']===['longitude'=>'0.0000000000','sign'=>1]);
try {veda_astrology_frame($epoch+1,$samples,$angular);throw new RuntimeException('Stale sample accepted');}catch(LogicException $e){ck(true);}
try {veda_astrology_frame($epoch,[$samples[0],$samples[0]],$angular);throw new RuntimeException('Duplicate sample accepted');}catch(LogicException $e){ck(true);}
$observer=['latitude'=>'0','longitude'=>'0','height_m'=>'0'];
$ring=veda_zodiac_axes($epoch,$observer,'24',null,'veda_fixture_zodiac_transform');
$near=static fn(array $a,array $b):bool=>count($a)===3&&count($b)===3&&max(array_map(static fn($x,$y)=>abs((float)$x-(float)$y),$a,$b))<1e-10;
ck($ring['epoch']===$epoch&&$ring['format']===1);
ck($near($ring['earth']['tropical'][0],[1,0,0]));
ck($near($ring['local']['tropical'][0],[0,0,1]));
ck($near($ring['local']['tropical'][1],[1,0,0]));
ck($near($ring['earth']['lahiri'][0],[cos(deg2rad(24)),sin(deg2rad(24)),0]));
$next=veda_zodiac_axes($epoch+3600,$observer,'24',null,'veda_fixture_zodiac_transform');
ck($near($next['earth']['tropical'][0],[cos(deg2rad(15)),sin(deg2rad(15)),0]));
$wrap=veda_zodiac_axes($epoch,$observer,'-24',null,'veda_fixture_zodiac_transform');
ck($near($wrap['earth']['lahiri'][0],[cos(deg2rad(-24)),sin(deg2rad(-24)),0]));
try {veda_zodiac_axes($epoch,$observer,'24',null,static function($in){$r=veda_fixture_zodiac_transform($in);$r['utc']++;return $r;});throw new RuntimeException('Stale zodiac accepted');}catch(LogicException $e){ck(true);}
try {veda_zodiac_axes($epoch,$observer,'NaN',null,'veda_fixture_zodiac_transform');throw new RuntimeException('Invalid offset accepted');}catch(LogicException $e){ck(true);}
echo "VEDA_ASTROLOGY_LAYER=PASS checks=$n (synthetic ephemeris, real block calculations)\n";
