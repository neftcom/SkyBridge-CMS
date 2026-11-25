<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/publication/covers.php';
function sps_site_file_url($url) {return $url==='/files/previews/preview_002.png'?$url:'';}
function science_check($ok,$msg) {if (!$ok) throw new LogicException($msg);}
$catalog=sps_science_cover_catalog();
$cases=[
    'Патент RU 2 232 274 С1. Безрасстрельная армировка вертикального шахтного ствола'=>'patent',
    'Геомеханический мониторинг крепи'=>'monitoring',
    'Расчет крепи сопряжений стволов в породах, склонных к ползучести'=>'junction',
    'Влияние технологии на крепь в породах, склонных к ползучести'=>'creep',
    'Транспортные тоннели Крыма'=>'tunnel',
    'Совершенствование методов проектирования шахтных стволов'=>'shaft',
    'Решение геомеханических задач с использованием midas GTS NX'=>'geomechanics'
];
foreach ($cases as $title=>$id) {
    science_check(sps_science_cover_auto($title)===$catalog[$id]['image'],$title);
    science_check(sps_pub_cover_url('scientific','/modules/scientific/default.jpg',$title)===$catalog[$id]['image'],'legacy fallback');
    science_check(sps_pub_cover_url('scientific','/files/previews/preview_002.png',$title)==='/files/previews/preview_002.png','actual preview');
}
foreach ($catalog as $entry) {
    $url=$entry['image'];$file=dirname(__DIR__).$url;
    science_check(is_file($file),'asset exists');
    science_check(str_contains(file_get_contents($file),'НЕ РЕЗУЛЬТАТ ИССЛЕДОВАНИЯ'),'illustrative label');
    science_check(sps_pub_cover_field($url,'scientific')===$url,'manual choice');
    science_check(!sps_pub_cover_allowed('newstape',$url),'section separation');
}
echo "PASS: scientific classifier, actual preview priority, static assets and scope.\n";
