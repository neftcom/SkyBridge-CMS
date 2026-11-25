<?php
// Standalone policy regression; no external services and no database.
define('DR',dirname(__DIR__));
require DR.'/modules/jobs/topics.php';
function check($condition,$message) {if (!$condition) throw new RuntimeException($message);}
function sps_site_file_url($value) {return $value==='https://example.com/photo.jpg'?$value:'';}
$topics=sps_job_topics();
check(count($topics)===7,'seven topics');
foreach ($topics as $key=>$value) {
    check(sps_job_topic_valid($key) && is_file(DR.$value['image']),$key.' image exists');
    check(getimagesize(DR.$value['image'])!==false,$key.' is a valid image');
    $row=['id','Название','','/modules/jobs/default.jpg','','','','','',$key];
    check(sps_job_topic($row)===$key && sps_job_picture($row)['illustration'],$key.' uses selected topic');
}
check(sps_job_topic(['id','Расчет крепи ствола шахты'])==='shafts','shaft precedes mine');
check(sps_job_topic(['id','Рудник, хвостохранилище'])==='tailings','tailings precede mine');
check(sps_job_topic(['id','Расширение шахты'])==='mines','mine');
check(sps_job_topic(['id','Устойчивость бортов карьера'])==='quarries','quarry');
check(sps_job_topic(['id','Обследование сооружений'])==='inspections','inspection');
check(sps_job_topic(['id','Промышленное предприятие'])==='industry','industry');
check(sps_job_photo_field('/modules/jobs/default.jpg')==='' && sps_job_photo_field('')==='','legacy default removed');
check(sps_job_picture(['id','Рудник','','https://example.com/photo.jpg'])===['url'=>'https://example.com/photo.jpg','illustration'=>false],'real photo wins');
check(sps_job_archive_url('/jobs','shafts',2)==='/jobs?topic=shafts&archive-page=2','pagination');
foreach ([['bad'], 'unknown', 'shafts/../mines'] as $invalid) {
    try {sps_job_topic_input($invalid);throw new RuntimeException('invalid topic accepted');}
    catch (InvalidArgumentException $expected) {}
}
foreach (['javascript:alert(1)','/private.jpg','https://example.com/file.pdf'] as $invalid) {
    try {sps_job_photo_field($invalid);throw new RuntimeException('invalid photo accepted');}
    catch (InvalidArgumentException $expected) {}
}
foreach (file(DR.'/data/modules/jobs/list.dat',FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) as $line) {
    $row=explode('^',$line);
    check(sps_job_topic_valid($row[9] ?? null),'migration '.$row[0]);
    check($row[7]==='' && $row[8]==='','legacy RSS positions '.$row[0]);
}
echo "OK: topics, images, migration, validation, photo priority and archive URLs.\n";
