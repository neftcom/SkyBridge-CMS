<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/publication/covers.php';
function sps_site_file_url($url) {return $url==='/files/custom/photo.jpg'?$url:'';}
function check($v,$message){if(!$v)throw new LogicException($message);}
$cases=[
'Патент RU 2 553 113 С1. Керамическая масса'=>'patent',
'Патент RU 2 232 274 С1. Безрасстрельная армировка вертикального шахтного ствола'=>'patent',
'Патент RU 2 667 865 С1. Комбинезон для работ на высоте'=>'patent',
'Совершенствование расчетно-экспериментальных методов проектирования шахтных стволов'=>'tunnel',
'О проблеме учета технологии работ при определении параметров крепи вертикальных стволов'=>'tunnel',
'Транспортные тоннели Крыма: прошлое, настоящее, будущее'=>'tunnel',
'Опыт проходки и крепления сверхглубоких горных выработок рудника &quot;Скалистый&quot; ЗФ ПАО &quot;ГМК &quot;Норильский никель&quot;'=>'tunnel',
'Геомеханический мониторинг и напряженно-деформированный анализ крепи сверхглубоких шахтных стволов'=>'monitoring',
'Проектирование и строительство вертикальных стволов горных предприятий'=>'tunnel',
'Решение геомеханических задач для горной промышленности с использованием комплекса midas GTS NX'=>'tunnel',
'Расчет крепи сопряжений стволов в породах, склонных к ползучести'=>'tunnel',
'Обоснование конструкции крепи сопряжения шахтного ствола, пройденного в солях'=>'tunnel',
'Влияние технологической схемы проходки на напряженное состояние крепи в породах, склонных к ползучести'=>'tunnel',
'Методика определения параметров торкрет-бетонного крепления шахтных стволов, пройденных способом бурения'=>'tunnel',
'Прогноз геомеханических процессов и повышение долговечности крепи сопряжений стволов в соляных породах'=>'tunnel',
'Расчет устойчивости борта карьера'=>'quarry',
'Расчет дамбы хвостохранилища'=>'tailings',
'Расчет каркаса здания'=>'building',
'Лабораторные испытания образцов'=>'laboratory'
];
foreach($cases as $title=>$id) {
    $expected=sps_science_cover_asset($id);
    check(sps_science_cover_auto($title)===$expected,$title);
    check(sps_pub_cover_url('scientific','/modules/scientific/default.jpg',$title)===$expected,'public: '.$title);
    check(sps_pub_cover_url('scientific','/files/custom/photo.jpg',$title)==='/files/custom/photo.jpg','custom photo: '.$title);
}
foreach(['shaft','junction','geomechanics','creep'] as $old)foreach(['.svg','.webp','-light-v3.webp'] as $ext)check(sps_science_cover_normalize('/templates/sps-expert/assets/images/scientific/'.$old.$ext)===sps_science_cover_asset('tunnel'),$old.$ext);
foreach(['001','002'] as $p)check(sps_science_cover_saved('/files/previews/preview_'.$p.'.png')===sps_science_cover_asset('tunnel'),'video preview '.$p);
check(sps_science_cover_saved('/files/custom/photo.jpg')==='/files/custom/photo.jpg','custom photo');
check(sps_science_cover_normalize('/data/config/config.dat')==='/data/config/config.dat','unrelated URL');
$catalog=json_decode(file_get_contents(dirname(__DIR__).'/system/ai/publication-illustrations.json'),true,32,JSON_THROW_ON_ERROR);
$actual=sps_science_cover_catalog(); $n=0;
foreach($catalog['illustrations'] as $item)if(in_array('scientific',$item['modules'],true)){check($actual[$item['key']]['image']===$item['path'],'AI catalog mismatch');$n++;}
check(count($actual)===7 && $n===7,'seven covers');
foreach ($actual as $entry) {
    $url=$entry['image'];$size=getimagesize(dirname(__DIR__).$url);
    check($size && $size[0]===1440 && $size[1]===810 && $size['mime']==='image/webp','HD file: '.$url);
    check(sps_pub_cover_field($url,'scientific')===$url,'manual cover');
    check(!sps_pub_cover_allowed('newstape',$url),'scope');
}
echo "PASS: 15 existing titles + 4 new topics, 12 legacy URLs, 2 video previews, custom photo, AI catalog.\n";
