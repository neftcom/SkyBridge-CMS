<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/navigation-plan.php';
$n=0;
function nav_plan_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$reads=[];
$read=static function(array $groups) use(&$reads): array {
    $reads[]=$groups;
    return array_combine($groups,array_map(static fn($group)=>['group'=>$group],$groups));
};
$plan=cms_nav_group_plan(['gorizont','side','gorizont','side'], $read);
nav_plan_check($reads===[['gorizont','side']],'read distinct groups once');
nav_plan_check(array_column($plan,'group')===['gorizont','side','gorizont','side'],'preserve caller order');
nav_plan_check(cms_nav_group_plan([], $read)===[]&&count($reads)===1,'empty plan does not read');
try {cms_nav_group_plan(['missing'],static fn($groups)=>[]);throw new RuntimeException('missing projection accepted');}
catch(LogicException $e) {nav_plan_check(true,'missing projection denied');}
$link=static fn(int $id,bool $current=false): array=>['id'=>$id,'label'=>(string)$id,'href'=>'/p'.$id,'current'=>$current];
$tree=cms_nav_tree([$link(1),$link(2,true),$link(3),$link(4)],['parents'=>[2=>1,3=>99,4=>2]]);
nav_plan_check(array_keys($tree['items'])===[1,2,3,4]&&$tree['current']===2,'current item preserved');
nav_plan_check($tree['children']===[0=>[1,3],1=>[2],2=>[4]],'unavailable parents do not leak');
nav_plan_check(array_keys($tree['trail'])===[2,1]&&$tree['levels']===[[1,3],[2],[4]],'trail and levels');
nav_plan_check($tree['branch']===[[1,2],[4]],'branch retains descendants');
$cycle=cms_nav_tree([$link(1,true),$link(2)],['parents'=>[1=>2,2=>1]]);
nav_plan_check(array_keys($cycle['trail'])===[1,2],'cycle terminates');
nav_plan_check(cms_nav_tree([],['parents'=>[]])===['items'=>[],'children'=>[],'current'=>null,'trail'=>[],'levels'=>[],'branch'=>[]],'empty authorized menu');
echo "PASS: $n navigation plan checks.\n";
