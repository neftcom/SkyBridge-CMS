<?php
// SPDX-License-Identifier: MIT
define('DR',dirname(__DIR__));
require DR.'/system/ai/reading-report.php';
$lookup=static fn($id,$locale)=>['id'=>$id,'edition'=>'1','title'=>$id,'text'=>'Example reference'];
$sections=cms_reading_sections(['count'=>0,'matches'=>false,'private'=>'omitted'],['a'=>['count'],'b'=>['matches']],$lookup,'ru');
$packet=json_decode(cms_reading_report_messages($sections,'ru')[1]['content'],true,16,JSON_THROW_ON_ERROR);
if($packet!==['language'=>'ru','sections'=>$sections]||$sections[0]['facts']!==['count'=>0]||$sections[1]['facts']!==['matches'=>false])
    throw new LogicException('Field selection did not preserve the evidence.');
$rows=[['id'=>'a','text'=>'A'],['id'=>'b','text'=>'B']];
$answer=['sections'=>$rows,'synthesis'=>'Summary','limits'=>'Limit'];
$parse=static fn(array $a)=>cms_reading_report_result(json_encode($a,JSON_THROW_ON_ERROR),$sections);
if($parse($answer)['texts']!==['a'=>'A','b'=>'B']) throw new LogicException('Incorrect section assignment.');
foreach([['sections'=>[]],['sections'=>[$rows[0],$rows[0]]],['sections'=>[$rows[0],['id'=>'x','text'=>'X']]],
    ['sections'=>[$rows[0],$rows[1]+['url'=>'example']]],['limits'=>''],['synthesis'=>'<b>text</b>'],['extra'=>1]] as $bad) {
    try {$parse($bad+$answer);} catch(RuntimeException $expected) {continue;}
    throw new LogicException('Incorrect report accepted.');
}
echo "READING_REPORT=PASS evidence fields, section identity, completeness and plain text\n";
