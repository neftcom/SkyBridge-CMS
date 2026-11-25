<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require DR.'/system/admin-presets.php';
function preset_check($ok,$message) {if (!$ok) throw new LogicException($message);}
$groups=sps_admin_preset_groups();
foreach (['scientific','newstape','jobs','events'] as $module) {
    $expected=array_column(sps_pub_cover_options($module),'image');
    preset_check(array_column($groups[$module]['items'],'path')===$expected,'same registry '.$module);
    foreach ($expected as $path) preset_check(is_file(DR.$path),'missing file '.$path);
}
preset_check(count($groups['scientific']['items'])===7,'seven approved illustrations');
foreach (['sections','home','banner','logo','favicon-svg','favicon-png','portrait','gratitude'] as $key)
    foreach ($groups[$key]['items'] as $item) preset_check(is_file(DR.parse_url($item['path'],PHP_URL_PATH)),'missing preset');
foreach ($groups['banner']['items'] as $item) preset_check(str_ends_with($item['path'],'?preset=1'),'explicit selection');
preset_check(json_decode(sps_admin_preset_json(),true,32,JSON_THROW_ON_ERROR)===$groups,'JSON roundtrip');
echo "PASS: shared catalog, publication validation, deployment files and explicit banner selection.\n";
