<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/publication/covers.php';
function check_cover($ok,$msg) {if (!$ok) throw new RuntimeException($msg);}
function sps_site_file_url($url) {return $url==='/files/photo.jpg'?$url:'';}
$themes=sps_pub_cover_options();check_cover(count($themes)===7,'Shared theme library');
foreach (['newstape','scientific','events'] as $module) {
    check_cover(sps_pub_cover_field('/modules/'.$module.'/default.jpg',$module)==='','Old default is automatic');
    foreach ($themes as $theme) {
        check_cover(sps_pub_cover_field($theme['image'],$module)===$theme['image'],'Allow listed asset');
        check_cover(sps_pub_cover_url($module,$theme['image'],'Тема')===$theme['image'],'Keep manual theme');
    }
    check_cover(sps_pub_cover_url($module,'/files/photo.jpg','Тема')==='/files/photo.jpg','Keep real photo');
}
try{sps_pub_cover_field('/data/config/config.dat','scientific');throw new LogicException('Private path accepted');}
catch(InvalidArgumentException $expected){}
echo "OK: thematic cover registry, compatibility, real photo priority, private path denied.\n";
