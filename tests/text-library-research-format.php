<?php
if(PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/modules/text-library/research-format.php';
$n=0;
function ck(bool $b): void {global $n;if(!$b) throw new RuntimeException('check '.($n+1));++$n;}
function reject(callable $f): void {try {$f();} catch(InvalidArgumentException|DomainException|LogicException $e) {ck(true);return;}throw new RuntimeException('Expected rejection');}
$prefix='module.text-library.research_';
$specs=['catalog'=>['page'=>'positive'],'search'=>['query'=>'string','page'=>'positive'],'sections'=>['edition'=>'positive','parent'=>'integer','page'=>'positive'],'read'=>['section'=>'positive','source_token'=>'string','page'=>'positive']];
$all=[];foreach($specs as $name=>$fields) {$fields=['study'=>'positive']+$fields;$all[$prefix.$name]=['version'=>1,'scope'=>'account','fields'=>$fields,'required'=>array_keys($fields),'result'=>[]];}
$c=mod_text_library__research_contracts($all);ck(count($c)===4);
foreach($c as $v) ck(!isset($v['scope'],$v['fields']['study'])&&!in_array('study',$v['required'],true));
$bad=$all;$bad[$prefix.'read']['scope']='public';reject(fn()=>mod_text_library__research_contracts($bad));
$node=['operation'=>$prefix.'search','version'=>1,'input'=>['query'=>'рукопись','page'=>1]];
$p=mod_text_library__research_plan(['next'=>$node,'findings'=>[]],$c,42,null);ck($p['next']['input']===['study'=>42]+$node['input']);
foreach([null,[],['operation'=>$prefix.'search'],array_replace($node,['operation'=>'module.ai-chat.read']),array_replace($node,['operation'=>'search.evidence']),array_replace($node,['version'=>2]),array_replace($node,['version'=>'1']),$node+['actor'=>4],array_replace($node,['input'=>$node['input']+['study'=>5]]),array_replace($node,['input'=>$node['input']+['account_id'=>7]]),array_replace($node,['input'=>['query'=>'x','page'=>0]]),array_replace($node,['input'=>['query'=>'x','page'=>'1']]),array_replace($node,['input'=>['query'=>str_repeat('x',481),'page'=>1]]),array_replace($node,['input'=>['query'=>"\xff",'page'=>1]]),array_replace($node,['input'=>['query'=>'x']])] as $bad) {if($bad===null) {ck(mod_text_library__research_next($bad,$c,42)===null);continue;}reject(fn()=>mod_text_library__research_next($bad,$c,42));}
$root=['operation'=>$prefix.'sections','version'=>1,'input'=>['edition'=>7,'parent'=>0,'page'=>1000000]];ck(mod_text_library__research_next($root,$c,42)['input']['page']===1000000);
reject(fn()=>mod_text_library__research_next(array_replace($root,['input'=>['edition'=>7,'parent'=>-1,'page'=>1]]),$c,42));
$text='Начало. Проверяемая цитата. Конец.';$last=['operation'=>$prefix.'read','result'=>['source'=>['section'=>9,'source_token'=>str_repeat('a',64)],'page'=>5,'start'=>32000,'end'=>32000+strlen($text),'text'=>$text]];
$good=['evidence'=>'Проверяемая цитата','observation'=>'Наблюдение'];$p=mod_text_library__research_plan(['next'=>null,'findings'=>[$good]],$c,42,$last);$f=$p['findings'][0];ck($f['section_id']===9&&$f['text_page']===5&&substr($text,$f['quote_start']-32000,$f['quote_end']-$f['quote_start'])===$good['evidence']);
foreach([['evidence'=>'выдумка','observation'=>'x'],['evidence'=>'','observation'=>'x'],['evidence'=>' ','observation'=>'x'],['evidence'=>$good['evidence'],'observation'=>''],['evidence'=>$good['evidence'],'observation'=>str_repeat('x',6001)],['evidence'=>$good['evidence'],'observation'=>"x\0"],$good+['section_id'=>1]] as $bad) reject(fn()=>mod_text_library__research_findings([$bad],$last));
reject(fn()=>mod_text_library__research_findings([$good,$good],$last));reject(fn()=>mod_text_library__research_findings(array_fill(0,9,$good),$last));reject(fn()=>mod_text_library__research_findings([$good],null));reject(fn()=>mod_text_library__research_findings([$good],['operation'=>$prefix.'catalog','result'=>[]]));
reject(fn()=>mod_text_library__research_plan(['next'=>null,'findings'=>[],'answer'=>'x'],$c,42,null));
ck(mod_text_library__research_plan(['next'=>null,'findings'=>[]],$c,42,null)===['next'=>null,'findings'=>[]]);
// Current nonce is idempotent; an old nonce cannot be reused with a new CAS.
ck(mod_text_library__research_reservation(null,null,'a',null,1,1,false));
foreach(['started','claimed','completed','failed','abandoned','expired','cancelled'] as $phase) {
    ck(!mod_text_library__research_reservation('a',$phase,'a',$phase,7,6,false));
    reject(fn()=>mod_text_library__research_reservation('b','completed','a',$phase,7,7,false));
}
reject(fn()=>mod_text_library__research_reservation('a',null,'a',null,2,2,false));
reject(fn()=>mod_text_library__research_reservation('a','claimed','b',null,2,2,false));
reject(fn()=>mod_text_library__research_reservation('a','started','b',null,2,2,false));
reject(fn()=>mod_text_library__research_reservation('a','completed','b',null,2,1,false));
reject(fn()=>mod_text_library__research_reservation('a','completed','b',null,2,2,true));
ck(mod_text_library__research_reservation('a','completed','b',null,2,2,false));
echo "PASS: $n research protocol and reservation checks.\n";
