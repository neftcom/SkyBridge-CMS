<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
require $root.'/modules/sps-expert/hero-images.php';
$pool=sps_home_hero_candidates($root);$all=sps_home_hero_catalog();
function hero_check($ok,$msg) {if (!$ok) throw new LogicException($msg);}
hero_check(count($all)===3 && count(array_unique($all))===3,'unique catalog');
hero_check($pool===$all,'all three shipped hero images must be present and qualify');
foreach ($pool as $i=>$path) hero_check(sps_home_hero_choose($root,'',fn($n)=>$i)===$path,'every valid banner is reachable');
foreach ($pool as $path) {hero_check(sps_home_hero_choose($root,$path.'?preset=1')===$path,'explicit preset');hero_check(sps_home_hero_mobile($all[0],$path.'?preset=1')===$path,'mobile preset');}
for ($i=0;$i<50;$i++) hero_check(in_array(sps_home_hero_choose($root),$pool,true),'random result inside pool');
hero_check(sps_home_hero_choose($root,'/files/custom/banner.webp')==='/files/custom/banner.webp','explicit custom override');
hero_check(!sps_home_hero_custom('/templates/sps-expert/assets/images/jobs/shafts.webp'),'publication image not homepage override');
hero_check(sps_home_hero_mobile($all[0],'/templates/sps-expert/assets/images/bg11.webp')===$all[0],'old mobile banner follows chosen image');
foreach ($pool as $i=>$path) {
    hero_check(sps_home_hero_pair($root,'','',fn($n)=>$i)===[$path,$path],'same desktop and mobile image');
    hero_check(sps_home_hero_pair($root,$path.'?preset=1',$all[0].'?preset=1')===[$path,$all[0]],'independent explicit presets');
}
hero_check(sps_home_hero_mobile($all[0],$all[1].'?preset=1',[$all[0]])===$all[0],'unavailable preset uses selected image');
hero_check(sps_home_hero_mobile($all[0],'/files/custom/mobile.webp',[])==='/files/custom/mobile.webp','mobile custom override');
hero_check(sps_home_hero_pair($root.'/missing-fixture')===[$all[0],$all[0]],'fallback uses same site for both');
hero_check(sps_home_hero_pair($root.'/missing-fixture','/files/custom/banner.webp','/files/custom/mobile.webp')===['/files/custom/banner.webp','/files/custom/mobile.webp'],'custom pair independent of shipped library');
hero_check(sps_home_hero_pair($root.'/missing-fixture','/files/custom/banner.webp')===['/files/custom/banner.webp','/files/custom/banner.webp'],'custom mobile inherits desktop');
hero_check(sps_home_hero_pair($root,'/files/custom/banner.webp',$all[1].'?preset=1')===['/files/custom/banner.webp',$all[1]],'custom desktop with explicit mobile preset');
hero_check(sps_home_hero_candidates($root.'/missing-fixture')===[],'missing directory');
hero_check(sps_home_hero_choose($root.'/missing-fixture')===$all[0],'fallback');
try {sps_home_hero_choose($root,'',fn($n)=>$n);throw new LogicException('bad draw accepted');} catch (InvalidArgumentException $expected) {}
echo 'PASS: '.count($pool).' available hero images, random selection, override and fallback.',PHP_EOL;
