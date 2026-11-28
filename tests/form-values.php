<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/form-values.php';
$n=0;
function ck(bool $ok): void {global $n;if (!$ok) throw new LogicException('Form check '.($n+1));++$n;}
$schema=[
    'name'=>['type'=>'text','required'=>true,'max_bytes'=>480,'max_chars'=>120],
    'email'=>['type'=>'email','required'=>true,'max_bytes'=>254],
    'phone'=>['type'=>'phone','required'=>true,'max_bytes'=>40],
    'channel'=>['type'=>'choice','required'=>true,'options'=>['mail'=>'Mail']],
    'amount'=>['type'=>'number','required'=>false],
    'message'=>['type'=>'textarea','required'=>true,'max_bytes'=>32000]
];
$valid=['name'=>' Иван ','email'=>'a@example.test','phone'=>'+31 (20) 123-4567','channel'=>'mail','amount'=>'12.3400','message'=>"Hello\nworld"];
$v=cms_form_values($schema,$valid);
ck($v['name']==='Иван'&&$v['amount']==='12.34'&&$v['message']==="Hello\nworld");
ck(cms_form_values($schema,array_diff_key($valid,['amount'=>1]))['amount']==='');
foreach(['name'=>[], 'email'=>"a@example.test\nx", 'phone'=>'++1234','channel'=>'private','amount'=>'1e5','message'=>''] as $key=>$bad) {
    try {cms_form_values($schema,array_replace($valid,[$key=>$bad]));throw new LogicException('Accepted '.$key);} catch(InvalidArgumentException) {ck(true);}
}
foreach([$valid+['to'=>'outside@example.test'],array_diff_key($valid,['name'=>1])] as $bad) {
    try {cms_form_values($schema,$bad);throw new LogicException('Accepted invalid input');} catch(InvalidArgumentException) {ck(true);}
}
$key=str_repeat('a',64);
ck(cms_form_csrf_token('contact:one',$key)!==cms_form_csrf_token('contact:two',$key));
ck(cms_form_csrf_token('contact:one','bad')===null);
echo "PASS: $n typed form and token checks.\n";
