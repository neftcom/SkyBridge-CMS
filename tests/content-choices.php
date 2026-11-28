<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/content-conditions.php';
$n=0;
function choice_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Choice check '.($n+1));++$n;}
function choice_reject(callable $fn): void {try {$fn();} catch(InvalidArgumentException $e) {choice_check(true);return;}throw new LogicException('Invalid choice accepted');}
$options=cms_content_choice_parse("a | Alpha | Альфа | English\nb | Beta");
choice_check(array_keys($options)===['a','b']);
choice_check(json_decode($options['a']['title_i18n'],true)===['ru'=>'Альфа','en'=>'English']);
choice_check(cms_content_choice_parse(cms_content_choice_text($options))===$options);
choice_check(cms_content_choice_parse('')===[]);
foreach (['a','a |','A | Alpha',"a | Alpha\na | Again",'a | A | r | e | d | f | i | b | x',[],"a | A\x00"] as $bad) choice_reject(fn()=>cms_content_choice_parse($bad));
choice_check(cms_content_choice_ids('choice','a')===['a']);
choice_check(cms_content_choice_ids('choice','')===[]);
choice_check(cms_content_choice_ids('choices',['','b','a'])===['b','a']);
choice_check(cms_content_choice_ids('choices',"b\na")===['b','a']);
choice_check(cms_content_choice_ids('choices',[''])===[]);
choice_check(cms_content_choice_ids('choices',[])===[]);
foreach ([['choice',['a']],['choice',"a\nb"],['choices',['a','a']],['choices',['','a','']],['choices',['x'=>'a']],['choices',[1]],['bad','a']] as [$type,$value]) choice_reject(fn()=>cms_content_choice_ids($type,$value));
$field=['field_type'=>'choices','public'=>1,'searchable'=>1,'archived'=>0,'options'=>$options];
choice_check(cms_content_choice_validate($field,['b','a'])===['b','a']);
choice_reject(fn()=>cms_content_choice_validate($field,'unknown'));
$condition=cms_content_condition_normalize(['field'=>'skills','op'=>'=','value'=>'a'],['skills'=>$field]);
choice_check(cms_content_condition_match($condition,'choices',"b\na"));
choice_check(!cms_content_condition_match($condition,'choices','b'));
choice_check(!cms_content_condition_match($condition,'choices',''));
choice_reject(fn()=>cms_content_condition_normalize(['field'=>'skills','op'=>'~','value'=>'a'],['skills'=>$field]));
choice_reject(fn()=>cms_content_condition_normalize(['field'=>'skills','op'=>'=','value'=>'unknown'],['skills'=>$field]));
choice_reject(fn()=>cms_content_condition_normalize(['field'=>'skills','op'=>'=','value'=>'a'],['skills'=>array_replace($field,['public'=>0])]));
echo "PASS: $n choice dictionary, form and condition checks.\n";
