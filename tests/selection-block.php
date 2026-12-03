<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/blocks.php';
require_once dirname(__DIR__).'/system/core/selection-block.php';
$n=0;function ck($ok): void {global $n;if(!$ok)throw new LogicException('Selection check '.($n+1));++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException $e){ck(true);return;}throw new LogicException('Invalid selection accepted.');}
$c=cms_selection_config(['title'=>'Example','source_scope'=>'selected','selection_sources'=>['12','7','12'],'record_kind'=>'both','size'=>'9']);
ck($c['selection_sources']==="12\n7"&&$c['size']===9);
ck(cms_selection_source_ids('')===[]);
ck(cms_selection_config(['source_scope'=>'selected'])['selection_sources']==='');
ck(cms_selection_scope($c)===cms_selection_scope(array_replace($c,['selection_order'=>'oldest','selection_text'=>'full','size'=>12])));
ck(cms_selection_scope($c)!==cms_selection_scope(array_replace($c,['record_kind'=>'replies'])));
foreach([['source_scope'=>'private'],['record_kind'=>'sql'],['selection_order'=>'query'],['selection_text'=>'raw'],['selection_sources'=>['0']],['selection_sources'=>['2 OR 1=1']],['selection_sources'=>[['7']]],['size'=>0],['show_author'=>'deny']] as $bad) reject(fn()=>cms_selection_config($bad));
$rows=[['identity'=>'a','stamp'=>3,'changed'=>5,'title'=>'Zebra'],['identity'=>'b','stamp'=>5,'changed'=>1,'title'=>'Alpha'],['identity'=>'c','stamp'=>5,'changed'=>2,'title'=>'beta']];
ck(array_keys(cms_selection_merge([],[$rows[0],$rows[1],$rows[2],$rows[1]],'newest',2))===['b','c']);
ck(array_keys(cms_selection_merge([],$rows,'oldest',3))===['a','b','c']);
ck(array_keys(cms_selection_merge([],$rows,'updated',3))===['a','c','b']);
ck(array_keys(cms_selection_merge([],$rows,'title',3))===['b','c','a']);
ck(array_keys(cms_selection_merge(['a'=>$rows[0]],[$rows[0],$rows[1]],'newest',5))===['b','a']);
ck(cms_selection_config(['selection_order'=>'random'])['selection_order']==='random');
ck(cms_selection_order_sql('random')==='random_rank,identity');
$ranked=[['identity'=>'a','random_rank'=>'f'],['identity'=>'b','random_rank'=>'1'],['identity'=>'c','random_rank'=>'2']];
ck(array_keys(cms_selection_merge([],[$ranked[0],$ranked[1],$ranked[2],$ranked[1]],'random',2))===['b','c']);
ck(array_keys(cms_selection_merge(['a'=>$ranked[0]],[$ranked[1],$ranked[2]],'random',2))===['b','c']);
$reads=0;$reader=static function(array $config) use(&$reads): array {return ['title'=>'Default','items'=>[++$reads]];};
$models=cms_selection_models([['title'=>'One'],['title'=>'Two'],['size'=>11],['selection_order'=>'random'],['selection_order'=>'random']],$reader);
ck($reads===4&&$models[0]['items']===$models[1]['items']);
ck($models[0]['title']==='One'&&$models[1]['title']==='Two'&&$models[2]['title']==='Default');
ck($models[2]['items']!==$models[0]['items']&&$models[3]['items']!==$models[4]['items']);
$contract=cms_selection_block_contract();ck($contract['view']==='selection'&&!isset($contract['action'],$contract['search']));
$root=dirname(__DIR__).'/templates/base-minimal';
ck(array_keys(cms_theme_block_forms($root,'selection'))===['list','text','images','cards']);
foreach(['list','text','images','cards'] as $shape) ck(is_file(cms_theme_variant_file($root,'selection',$shape,'blocks/selection.php')));
echo "PASS: $n selection configuration, stable merge and theme contract checks.\n";
