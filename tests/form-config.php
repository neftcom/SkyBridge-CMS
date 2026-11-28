<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/form-config.php';
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('Form config check '.($n+1));++$n;}
$f=static fn($kind,$public=0,$author=0,$required=0,$archived=0)=>[
    'field_type'=>$kind,'title'=>$kind,'archived'=>$archived,'public'=>$public,'author_input'=>$author,'required'=>$required];
$all=['name'=>$f('text',0,0,1),'email'=>$f('email',0,0,1),'phone'=>$f('text'),
    'amount'=>$f('number',1,1,1),'file'=>$f('file'),'hidden'=>$f('text',0,0,0,1),
    'tags'=>$f('choices')+['options'=>['a'=>['option_key'=>'a','title'=>'A'],'b'=>['option_key'=>'b','title'=>'B']]]];
$config=['form_fields'=>'name,email,phone,amount,tags','form_phone_fields'=>'phone','form_audience'=>'public',
    'form_action'=>'deliver','form_reply_field'=>'email','form_channel'=>'choose','filter_text'=>"amount>=10\namount<20\ntags=a"];
$d=cms_form_definition($config,$all);
ck($d['fields']['phone']['type']==='phone'&&array_keys($d['fields'])===['name','email','phone','amount','tags']);
$values=['name'=>'Example','email'=>'x@example.test','phone'=>'+31 123456','amount'=>'12.50','tags'=>['','a','b']];
$v=cms_form_checked_values($d,$values);
ck($v['amount']==='12.5'&&$v['tags']==="a\nb");
ck(cms_form_definition(['form_fields'=>'*'],$all)['config']['form_fields']==='amount');
foreach([['form_fields'=>'file'],['form_fields'=>'hidden'],['form_fields'=>'name name'],
    ['form_phone_fields'=>'email'],['form_reply_field'=>'amount'],['form_action'=>'execute'],
    ['form_channel'=>'https://example.test'],['filter_text'=>'file=secret'],['filter_text'=>'amount~abc']] as $bad) {
    try {cms_form_definition(array_replace($config,$bad),$all);throw new LogicException('Accepted invalid configuration');}
    catch(InvalidArgumentException) {ck(true);}
}
foreach([['amount'=>'9'],['amount'=>'20'],['tags'=>['b']],['tags'=>['a','a']],['tags'=>['unknown']],['name'=>null],
    ['private_field'=>'attack']] as $bad) {
    try {cms_form_checked_values($d,array_replace($values,$bad));throw new LogicException('Accepted invalid values');}
    catch(InvalidArgumentException) {ck(true);}
}
ck(cms_form_submission_scope(4,2,1)!==cms_form_submission_scope(4,2,2));
echo "PASS: $n form projection, conditions, and action policy checks.\n";
