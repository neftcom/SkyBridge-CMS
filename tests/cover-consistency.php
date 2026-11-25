<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/publication/covers.php';
function sps_site_file_url($url) {return $url==='/files/photo.jpg'?$url:'';}
$n=0;
function cover_check($ok,$label) {global $n;if (!$ok) throw new LogicException($label);++$n;}
$cases=[
    ['events','Семинар по устойчивости борта карьера','quarry.webp'],
    ['events','Рудник и хвостохранилище','jobs/tailings.webp'],
    ['events','Вебинар','jobs/industry.webp'],
    ['events','Обследование сооружений','ultrasonic-testing.webp'],
    ['scientific','Расчет каркаса здания','scientific/building-natural-v4.webp'],
    ['newstape','Приказ Ростехнадзора № 41','news/order-rtn.svg']
];
foreach($cases as [$kind,$title,$path]) {
    $expected='/templates/sps-expert/assets/images/'.$path;
    cover_check(sps_pub_cover_auto($kind,$title)===$expected,'automatic '.$title);
    cover_check(sps_pub_cover_url($kind,'',$title)===$expected,'public '.$title);
    cover_check(sps_pub_cover_draft($kind,'',$title)===$expected,'draft '.$title);
    cover_check(sps_pub_cover_draft($kind,'modules/'.$kind.'/default.jpg',$title)===$expected,'old default');
    $rules=sps_pub_cover_rules($kind);$actual=sps_pub_cover_auto($kind,'');
    foreach($rules as $rule) if ($rule['pattern']!==''&&preg_match('~'.$rule['pattern'].'~iu',$title)) {$actual=$rule['image'];break;}
    cover_check($actual===$expected,'browser rule order '.$title);
}
$row=['','Рудник','','','','','','','','shafts'];
cover_check(sps_pub_cover_draft('jobs','','Рудник',$row)===sps_job_topics()['shafts']['image'],'explicit job topic');
cover_check(sps_pub_cover_draft('events','/files/photo.jpg','Вебинар')==='/files/photo.jpg','draft photo preserved');
cover_check(sps_pub_cover_url('events','/files/photo.jpg','Вебинар')==='/files/photo.jpg','public photo preserved');
cover_check(str_contains(sps_pub_cover_form('events','link_img','','Семинар по карьеру'),'data-title-field="name_event"'),'event title field');
echo "PASS: $n cover consistency checks.\n";
