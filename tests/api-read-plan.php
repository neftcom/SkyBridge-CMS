<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/api-read-plan.php';
$n=0;
function plan_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function plan_reject(callable $fn): void {try {$fn();} catch(InvalidArgumentException $e) {plan_check(true,'invalid plan rejected');return;}throw new LogicException('Invalid plan accepted.');}
$defs=[];
foreach(['public','viewer','account'] as $access) $defs[$access]=['effect'=>'read','access'=>$access,'fields'=>['n'=>'positive'],'required'=>['n'],'result'=>['n'=>'integer','text'=>'string']];
$defs['render']=$defs['viewer']+['transport'=>'page_render'];
$defs['write']=array_replace($defs['account'],['effect'=>'write']);
$type=static fn($value,$type): bool=>match($type) {'positive'=>is_int($value)&&$value>0,'integer'=>is_int($value),'string'=>is_string($value),default=>false};
$compile=static fn($nodes)=>cms_read_job_compile($nodes,$defs,$type);
$node=static fn($op,$n)=>['operation'=>$op,'input'=>['n'=>$n]];
$ref=static fn($op,$key,$field='n')=>['operation'=>$op,'input'=>[],'bindings'=>['n'=>['request'=>$key,'field'=>$field]]];
$a=['second'=>$ref('viewer','first'),'first'=>$node('public',2),'third'=>$ref('account','second')];
$b=['first'=>$node('public',5),'second'=>$ref('viewer','first')];
$seen=[];
$execute=static function(string $op,array $inputs) use(&$seen): array {
    $seen[]=[$op,array_column($inputs,'n')];
    return array_map(static fn($v)=>['n'=>$v['n']+1,'text'=>'value'],$inputs);
};
$validate=static function(string $op,array $input) use($type): void {
    if (!$type($input['n']??null,'positive')) throw new InvalidArgumentException('Invalid resolved value.');
};
$out=cms_read_jobs_execute([10=>$compile($a),20=>$compile($b)],$execute,$validate);
plan_check($seen===[['public',[2,5]],['viewer',[3,6]],['account',[4]]],'ready operations batch across owners');
plan_check(array_keys($out['results'][10])===['second','first','third']&&$out['results'][10]['third']['n']===5&&$out['results'][20]['second']['n']===7,'result routing and declared order');
plan_check(!$out['failed'],'all valid jobs complete');
foreach([
    [],['bad-key'=>$node('public',1)],['a'=>$node('missing',1)],['a'=>$node('write',1)],['a'=>$node('public','1')],
    ['a'=>$ref('viewer','missing')],['a'=>$ref('viewer','a')],['a'=>$ref('viewer','b'),'b'=>$ref('viewer','a')],
    ['a'=>$node('account',1),'b'=>$ref('public','a')],['a'=>$node('viewer',1),'b'=>$ref('public','a')],
    ['a'=>$node('account',1),'b'=>$ref('viewer','a')],['a'=>$node('public',1),'b'=>$ref('viewer','a','text')],
    ['a'=>$node('public',1),'b'=>$ref('viewer','a','missing')],['a'=>$node('render',1),'b'=>$ref('viewer','a')],
    ['a'=>$node('public',1),'b'=>$ref('render','a')],['a'=>$node('public',1),'b'=>array_replace($ref('viewer','a'),['input'=>['n'=>3]])],
    ['a'=>$node('public',1)+['sql'=>'SELECT 1']],['a'=>['operation'=>'public','input'=>[]]],
    ['a'=>$node('public',1),'b'=>['operation'=>'viewer','input'=>[],'bindings'=>['n'=>['request'=>'a','field'=>'n','job'=>20]]]]
] as $bad) plan_reject(fn()=>$compile($bad));
$seen=[];
$broken=static function(string $op,array $inputs) use($execute): array {
    if ($op==='public') return array_map(static fn($v)=>['n'=>$v['n']===2?0:$v['n'],'text'=>'value'],$inputs);
    return $execute($op,$inputs);
};
$out=cms_read_jobs_execute([10=>$compile($a),20=>$compile($b)],$broken,$validate);
plan_check(isset($out['failed'][10])&&!isset($out['results'][10])&&$out['results'][20]['second']['n']===6,'runtime narrowing failure isolated; no partial model');
plan_check($seen===[['viewer',[5]]],'failed descendant never executes');
$seen=[];
$broken=static function(string $op,array $inputs) use($execute): array {if ($op==='viewer') throw new RuntimeException('fixture');return $execute($op,$inputs);};
$out=cms_read_jobs_execute([10=>$compile($a),20=>$compile(['first'=>$node('public',1)])],$broken,$validate);
plan_check(isset($out['failed'][10])&&$out['results'][20]['first']['n']===2&&$seen===[['public',[2,1]]],'operation failure leaves unrelated job intact');
$out=cms_read_jobs_execute([10=>$compile(['first'=>$node('public',1)])],static fn($op,$inputs)=>[], $validate);
plan_check(isset($out['failed'][10])&&!$out['results'],'malformed result fails closed');
$chain=['n0'=>$node('public',1)];for($i=1;$i<1500;++$i) $chain['n'.$i]=$ref('public','n'.($i-1));
$out=cms_read_jobs_execute([0=>$compile($chain)],static fn($op,$inputs)=>array_map(static fn($v)=>['n'=>$v['n']+1],$inputs),$validate);
plan_check($out['results'][0]['n1499']['n']===1501,'long acyclic graph without recursion or fixed stage cap');
echo "PASS: $n dependent API plan checks.\n";
