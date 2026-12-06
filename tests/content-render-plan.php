<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/content-render-plan.php';
// These tests deliberately exercise rejected providers. Verify the exact
// sanitized diagnostics without weakening the gate's strict stderr policy.
require_once __DIR__.'/diagnostic-log-fixture.php';
$assertDiagnostics=fixture_diagnostic_log(['CMS: content render unavailable: DomainException','CMS: content render unavailable: RuntimeException']);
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
plan_check(count($calls)===4,'shared stats supply counts, two field projections, second stage');
plan_check($calls[0]===['stats',['a','b','c'],'']&&$out[0]['model']['counts']===['a'=>3,'b'=>3],'deduplicated reply identities and derived counts');
plan_check(count($calls[1][1])===3&&$calls[1][2]==='*'&&$calls[2][2]==='title','compatible field projections share only authorized entries');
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
$calls=[];
$partial=cms_content_render_demands([['counts'=>['ids'=>['b','c','a']]],['stats'=>['ids'=>['a','b']]]],$read);
plan_check($calls===[['stats',['a','b'],''],['counts',['c'],'']],'partial overlap queries only count-only threads');
plan_check($partial['results'][0]['counts']===['b'=>3,'c'=>3,'a'=>3],'count projection preserves input order');
$calls=[];
$missing=cms_content_render_demands([['stats'=>['ids'=>['a']]],['counts'=>['ids'=>['a','b']]]],static function(string $kind,array $inputs,string $order) use(&$calls): array {
    $calls[]=[$kind,$inputs];return $kind==='stats'?[]:['b'=>2];
});
plan_check($missing['results'][1]['counts']===['b'=>2],'empty visible tree preserves absent count');
$failedStats=cms_content_render_demands([['stats'=>['ids'=>['a']]],['counts'=>['ids'=>['a']]]],static function(string $kind,array $inputs,string $order): array {
    if ($kind==='stats') throw new RuntimeException('fixture');return ['a'=>4];
});
plan_check(isset($failedStats['failed'][0])&&!isset($failedStats['failed'][1])&&$failedStats['results'][1]['counts']===['a'=>4],'independent count demand survives stats failure');
$requests=[];$reader=static function(string $kind,array $inputs,string $order) use(&$requests): array {
    $requests[]=[$kind,$inputs[0]];return ['items'=>[$inputs[0]],'pages'=>1,'number'=>1];
};
$p=['selection'=>['placement'=>1],'number'=>1,'size'=>20,'id'=>null,'review'=>false];
$d=['id'=>'a','number'=>1,'size'=>20,'public'=>true];
$plan=cms_content_render_demands([
    ['page'=>$p,'discussion'=>$d],['page'=>$p,'discussion'=>$d],
    ['page'=>array_replace($p,['selection'=>['placement'=>2]])],
    ['page'=>array_replace($p,['review'=>true])],
    ['discussion'=>array_replace($d,['public'=>false])],
    ['discussion'=>array_replace($d,['number'=>2])]
],$reader);
plan_check(count($requests)===6,'exact requests share, placement, moderation and page differ');
plan_check($plan['results'][0]===$plan['results'][1]&&$plan['results'][2]['page']!==$plan['results'][0]['page'],'shared primary result routed without cross-placement substitution');
$failure=cms_content_render_demands([['page'=>$p],['discussion'=>$d]],static function(string $kind,array $inputs,string $order): array {
    if ($kind==='page') throw new RuntimeException('fixture');return ['items'=>[]];
});
plan_check(isset($failure['failed'][0])&&!isset($failure['failed'][1])&&$failure['results'][1]['discussion']===['items'=>[]],'primary read failure isolated');
$assertDiagnostics();
echo "PASS: $n dependent content render plan checks.\n";
