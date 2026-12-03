<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/content-render-plan.php';
$n=0;
function plan_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function plan_job(array $ids,array $entries,string $order,bool $second=false): Generator {
    $first=yield ['stats'=>['ids'=>$ids],'counts'=>['ids'=>$ids],'fields'=>compact('entries','order')];
    if ($second) $first['reply']=yield ['fields'=>['entries'=>[['type_key'=>'t','entry_id'=>'reply']],'order'=>'*']];
    return $first;
}
function plan_early(): Generator {if (false) yield [];return ['early'=>true];}
function plan_bad(): Generator {if (false) yield [];throw new DomainException('fixture');}
$calls=[];
$read=static function(string $kind,array $inputs,string $order) use(&$calls): array {
    $calls[]=[$kind,$inputs,$order];$data=[];
    if ($kind==='fields') foreach($inputs as $entry) $data[$entry['type_key']][$entry['entry_id']]=[$order];
    else foreach($inputs as $id) $data[$id]=$kind==='stats'?['total'=>3]:3;
    return $data;
};
$entry=static fn(string $id,string $type='t'): array=>['type_key'=>$type,'entry_id'=>$id];
$jobs=[plan_job(['a','b'],[$entry('a'),$entry('b')],'*',true),plan_job(['b','c'],[$entry('b'),$entry('c','u')],'*'),plan_job(['a'],[$entry('a')],'title'),null,plan_early(),plan_bad()];
$out=cms_content_render_schedule($jobs,$read);
plan_check(count($calls)===5,'shared stats/counts, two field projections, second stage');
plan_check($calls[0]===['stats',['a','b','c'],'']&&$calls[1]===['counts',['a','b','c'],''],'deduplicated reply identities');
plan_check(count($calls[2][1])===3&&$calls[2][2]==='*'&&$calls[3][2]==='title','compatible field projections share only authorized entries');
plan_check(array_keys($out[0]['model']['stats'])===['a','b']&&array_keys($out[1]['model']['stats'])===['b','c'],'statistics do not cross placements');
plan_check($out[0]['model']['fields']===['t'=>['a'=>['*'],'b'=>['*']]]&&$out[1]['model']['fields']===['t'=>['b'=>['*']],'u'=>['c'=>['*']]],'field results routed by type and object');
plan_check($out[2]['model']['fields']===['t'=>['a'=>['title']]],'different projection stays independent');
plan_check($out[0]['model']['reply']['fields']===['t'=>['reply'=>['*']]],'dependent second stage');
plan_check($out[3]===['model'=>null,'failed'=>0]&&$out[4]===['model'=>['early'=>true],'failed'=>0]&&$out[5]['failed']===1,'empty, early and failed models');
$calls=[];
$empty=cms_content_render_schedule([plan_job([],[],'*')],$read);
plan_check(!$calls&&$empty[0]['model']===['stats'=>[],'counts'=>[],'fields'=>[]],'no reads for empty demand');
$failure=static function(string $kind,array $inputs,string $order) use($read): array {
    if ($kind==='fields'&&$order==='title') throw new RuntimeException('fixture');return $read($kind,$inputs,$order);
};
$out=cms_content_render_schedule([plan_job([],[$entry('a')],'title'),plan_job([],[$entry('b')],'*')],$failure);
plan_check($out[0]['failed']===1&&$out[1]['model']['fields']===['t'=>['b'=>['*']]],'one projection failure does not suppress independent result');
echo "PASS: $n dependent content render plan checks.\n";
