<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/publication/covers.php';
function sps_site_file_url($url) {return $url==='/files/photo.jpg'?$url:'';}
$n=0;
function news_check($ok,$message) {global $n;if (!$ok) throw new LogicException($message);++$n;}
$cases=[
    '  Приказ Федеральной службы по экологическому, технологическому и атомному надзору от 22.01.2024 № 16'=>'order-rtn',
    'Приказ Ростехнадзора № 41'=>'order-rtn',
    'Приказ Министерства строительства и жилищно-коммунального хозяйства Российской Федерации'=>'order-minstroy',
    'Приказ Министерства природных ресурсов и экологии Российской Федерации'=>'order-minprirody',
    'Приказ Министерства природных ресурсов и экологии Российской Федерации, Федерального агентства по недропользованию'=>'order',
    'Письмо Минстроя России'=>'letter-minstroy',
    'Письмо Министерства Российской Федерации по делам гражданской обороны, чрезвычайным ситуациям'=>'letter-mchs',
    'Постановление Правительства Российской Федерации'=>'government',
    'Федеральный закон от 01.01.2026'=>'law',
    'Федеральный конституционный закон'=>'law',
    'Приказ ведомства'=>'order',
    'Письмо о требованиях Ростехнадзора'=>'letter',
    'Постановление комиссии'=>'decree',
    'ГОСТ Р 21.101-2026'=>'gost',
    'Изменение № 2 к СП 502.1325800.2021'=>'sp',
    'Изменения №5 к СП 36.13330.2012'=>'sp',
    'ПНСТ 1026-2025'=>'pnst',
    'Проект приказа Минстроя'=>'project',
    'Проект свода правил СП 465'=>'project',
    'Вступление в силу XML-схемы &quot;Задание на проектирование&quot;'=>'xml',
    'Обследование шахты'=>'general',
    'Новости Минстроя'=>'general'
];
$catalog=sps_news_cover_catalog();
foreach ($cases as $title=>$id) {
    $expected=$catalog[$id]['image'];
    news_check(sps_news_cover_auto($title)===$expected,$title);
    news_check(sps_pub_cover_url('newstape','/modules/newstape/default.jpg',$title)===$expected,'Legacy fallback');
    news_check(sps_pub_cover_url('newstape','/files/photo.jpg',$title)==='/files/photo.jpg','Real photo priority');
}
foreach ($catalog as $item) {
    $url=$item['image'];
    news_check(is_file(dirname(__DIR__).$url),'Static asset missing');
    news_check(sps_pub_cover_field($url,'newstape')===$url,'Manual news cover');
    news_check(sps_pub_cover_theme($url),'Recognize news theme');
    news_check(!sps_pub_cover_allowed('scientific',$url),'Keep document graphics separate');
}
news_check(count(sps_pub_cover_options())===7,'Keep jobs library');
news_check(count(sps_pub_cover_options('newstape'))===count($catalog),'News library');
news_check(!sps_pub_cover_allowed('newstape','/files/untrusted.svg'),'No arbitrary SVG');
echo "PASS: $n classification, compatibility, photo priority, scope and asset checks.\n";
