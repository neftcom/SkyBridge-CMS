<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/content-conditions.php';
$n=0;
function ck(bool $ok): void {global $n;if (!$ok) throw new LogicException('Condition check '.($n+1));++$n;}
$ordered=['-9007199254740993','-9007199254740992','-100','-10','-1.01','-1','-0.1','-0.01','0','0.001','0.01','0.1','1','1.01','1.1','9','10','100','9007199254740992','9007199254740993'];
for($i=0;$i<count($ordered);$i++) for($j=0;$j<count($ordered);$j++)
    ck((strcmp(cms_content_order_key('number',$ordered[$i]),cms_content_order_key('number',$ordered[$j]))<=>0)===($i<=>$j));
ck(cms_content_order_key('number','-0.000')===cms_content_order_key('number','0'));
ck(cms_content_order_key('number','12.3400')===cms_content_order_key('number','12.34'));
ck(strcmp(cms_content_order_key('number',str_repeat('9',1000)),cms_content_order_key('number','1'.str_repeat('0',1000)))<0);
ck(strcmp(cms_content_order_key('date','2026-02-01'),cms_content_order_key('date','2026-10-01'))<0);
$conditions=cms_content_conditions("price>=1\nprice<10\ntext~тест\nprice>=1");
ck(count($conditions)===3);
ck(cms_content_conditions(cms_content_condition_text($conditions))===$conditions);
$fields=['price'=>['field_type'=>'number','public'=>1,'searchable'=>1,'archived'=>0],'text'=>['field_type'=>'text','public'=>1,'searchable'=>1,'archived'=>0],'secret'=>['field_type'=>'text','public'=>0,'searchable'=>0,'archived'=>0]];
foreach($conditions as $c) {
    $c=cms_content_condition_normalize($c,$fields);
    ck(cms_content_condition_match($c,$fields[$c['field']]['field_type'],$c['field']==='price'?'5':'Это тест'));
}
$shared='@p-'.str_repeat('a',32);
ck(cms_content_conditions($shared.'>=12.5')[0]['field']===$shared);
ck(cms_content_condition_local(['field'=>$shared,'op'=>'=','value'=>'1'],['price'=>['parameter_key'=>substr($shared,1)]])['field']==='price');
foreach(["@missing=1","price!=1","price<=","price= ", "x[]=1"] as $s) {
    try {cms_content_conditions($s);throw new LogicException('Malformed condition accepted');}
    catch(InvalidArgumentException $e){ck(true);}
}
foreach(["text>=a","secret~private","price~1","price=1e9"] as $s) {
    try {cms_content_condition_normalize(cms_content_conditions($s)[0],$fields);throw new LogicException('Invalid criterion accepted');}
    catch(InvalidArgumentException $e){ck(true);}
}
echo "PASS: $n exact ordering, parser and typed condition checks.\n";
