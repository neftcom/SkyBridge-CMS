<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/content-history-view.php';
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('History comparison check '.($n+1));++$n;}
$id='c-'.str_repeat('a',32);
$a=['entry'=>['entry_id'=>$id,'revision'=>1,'updated_at'=>100,'created_at'=>90,'title'=>'old','body'=>'<script>alert(1)</script>','state'=>'draft','author_id'=>null],
    'sets'=>['b','a'],'values'=>['old'=>'','same'=>'1','null'=>null],'translations'=>['en'=>['title'=>'Old','body'=>'Text','values'=>['x'=>'one']]]];
$b=$a;$b['entry']=array_replace($a['entry'],['revision'=>2,'updated_at'=>200,'title'=>'new','state'=>'published','author_id'=>1]);
$b['sets']=['a','b'];$b['values']=['new'=>'','same'=>'1'];$b['translations']['en']['values']['x']='two';$b['translations']['de']=['title'=>'Neu','values'=>[]];
$raw=json_encode($a,JSON_THROW_ON_ERROR);ck(cms_content_history_decode($raw,$id,1)===$a);ck(cms_content_history_decode($raw,'c-'.str_repeat('b',32),1)===null);ck(cms_content_history_decode($raw,$id,2)===null);
foreach(['entry','sets','values','translations'] as $key) {$bad=$a;unset($bad[$key]);ck(cms_content_history_decode(json_encode($bad),$id,1)===null);}
ck(cms_content_history_changes($a,$a)===[]);
$changes=cms_content_history_changes($a,$b);$keys=array_column($changes,'key');
ck($keys===['author_id','state','title','new','null','old','de / title','en / values / x']);
$rows=array_column($changes,null,'key');ck($rows['new']['has_before']===false&&$rows['new']['after']==='');ck($rows['null']['has_before']&&$rows['null']['before']===null&&!$rows['null']['has_after']);ck($rows['author_id']['before']===null&&$rows['author_id']['after']===1);
ck(cms_content_history_display(null,true)==='null'&&cms_content_history_display(null,false)==='—'&&cms_content_history_display('',true)==='');
ck(cms_content_history_display($a['entry']['body'],true)===$a['entry']['body']);
ck(cms_content_history_changes($b,$a)[0]['after']===null);
$b['sets']=['a'];ck(in_array('groups',array_column(cms_content_history_changes($a,$b),'section'),true));
ck($a['entry']['revision']===1&&$b['entry']['revision']===2);
$stageEntry=['entry_id'=>$id,'type_key'=>'forum','locale'=>'en','revision'=>2,'state'=>'archived'];
$stage=['entry'=>['entry_id'=>$id,'type_key'=>'forum','locale'=>'en','revision'=>1,'state'=>'published'],
    'sets'=>['b','a','a'],'values'=>['same'=>'historical','archived'=>'ignore','reference'=>'c-'.str_repeat('c',32)],'translations'=>[]];
$fields=['same'=>['archived'=>0],'new'=>['archived'=>0],'archived'=>['archived'=>1],'reference'=>['archived'=>0]];
$sets=['a'=>[],'b'=>[]];
$staged=cms_content_history_stage_fields($stage,$stageEntry,$fields,$sets);
ck($staged===['values'=>['same'=>'historical','new'=>'','reference'=>'c-'.str_repeat('c',32)],'members'=>['b','a']]);
ck($stageEntry['state']==='archived'&&$stageEntry['revision']===2&&!isset($staged['state'],$staged['translations']));
function rejected_stage(callable $fn): void {try {$fn();} catch(DomainException|InvalidArgumentException $e) {ck(true);return;}ck(false);}
foreach(['entry_id'=>'c-'.str_repeat('b',32),'type_key'=>'blog','locale'=>'fr'] as $key=>$value)
    rejected_stage(fn()=>cms_content_history_stage_fields($stage,array_replace($stageEntry,[$key=>$value]),$fields,$sets));
rejected_stage(fn()=>cms_content_history_stage_fields($stage,$stageEntry,$fields,['a'=>[]]));
rejected_stage(fn()=>cms_content_history_stage_fields(array_replace($stage,['sets'=>['x'=>'a']]),$stageEntry,$fields,$sets));
foreach([null,[],42] as $bad) rejected_stage(fn()=>cms_content_history_stage_fields(array_replace($stage,['values'=>['same'=>$bad]]),$stageEntry,$fields,$sets));
echo "PASS: $n snapshot identity, comparison, staging and immutable projection checks.\n";
