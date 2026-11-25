<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/publication/covers.php';
function check_cover($ok,$msg) {if (!$ok) throw new RuntimeException($msg);}
function sps_site_file_url($url) {return $url==='/files/photo.jpg'?$url:'';}
$themes=sps_pub_cover_options();check_cover(count($themes)===7,'Shared theme library');
foreach (['newstape','scientific','events'] as $module) {
    check_cover(sps_pub_cover_field('/modules/'.$module.'/default.jpg',$module)==='','Old default is automatic');
    foreach ($themes as $theme) {
        $expected=$module==='scientific'?sps_science_cover_saved($theme['image']):$theme['image'];
        check_cover(sps_pub_cover_field($theme['image'],$module)===$expected,'Allow listed asset or normalized legacy science theme');
        check_cover(sps_pub_cover_url($module,$theme['image'],'Тема')===$expected,'Keep manual theme or normalized science theme');
    }
    check_cover(sps_pub_cover_url($module,'/files/photo.jpg','Тема')==='/files/photo.jpg','Keep real photo');
}
try{sps_pub_cover_field('/data/config/config.dat','scientific');throw new LogicException('Private path accepted');}
catch(InvalidArgumentException $expected){}
echo "OK: thematic cover registry, compatibility, real photo priority, private path denied.\n";
