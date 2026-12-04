<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/editor-drafts.php';
$n=0;
function ck(bool $ok): void {global $n;if (!$ok) throw new LogicException('Material draft check '.($n+1));++$n;}
function reject(callable $fn): void {try {$fn();} catch (InvalidArgumentException|SpsDraftConflictException $e) {ck(true);return;}ck(false);}
$id='c-'.str_repeat('a',32);
$post=['type_key'=>'forum','entry_id'=>$id,'revision'=>'7','type_revision'=>'3','page'=>['revision'=>'2']];
$c=sps_editor_draft_from_post('material',$post);
ck($c===['kind'=>'material','mode'=>'edit','id'=>'forum:'.$id,'base'=>'3:7:2']);
$new=sps_editor_draft_from_post('material',array_replace($post,['entry_id'=>'','revision'=>'0','page'=>['revision'=>'0']]));
ck($new['id']==='forum:'&&$new['base']==='3:0:0'&&$new['mode']==='new');
ck(sps_editor_draft_key($new)!==sps_editor_draft_key($c));
ck(sps_editor_draft_key($c)===sps_editor_draft_key(array_replace($c,['base'=>'4:8:3'])));
ck(sps_editor_draft_key($c)!==sps_editor_draft_key(array_replace($c,['id'=>'blog:'.$id])));
foreach(['0:7:2','3:0:2','3:7:02','3:7:-1','3:7:','1e2:7:0','999999999999999999999999:7:0'] as $base)
    reject(fn()=>sps_editor_draft_context(array_replace($c,['base'=>$base])));
foreach(['../forum:'.$id,'forum:../x','forum:','forum:'.strtoupper($id),'forum:'.$id.':x'] as $identity)
    reject(fn()=>sps_editor_draft_context(array_replace($c,['id'=>$identity])));
reject(fn()=>sps_editor_draft_context(array_replace($new,['base'=>'3:0:1'])));
reject(fn()=>sps_editor_draft_context(array_replace($c,['mode'=>'copy'])));
$data=['title'=>['Example'],'summary'=>[''],'body'=>['<p>Text</p>'],'discussion_closed'=>[],
    'sets[]'=>['one','two'],'values[photos]'=>['/files/photo.png'],'values[tags][]'=>['','tag1','tag2'],
    'page[slug]'=>['sample'],'page[enabled]'=>['1'],'page[access]'=>['2']];
ck(sps_editor_draft_data($c,$data)===$data);
$many=['sets[]'=>array_map(static fn($n)=>'g'.$n,range(1,801))];ck(sps_editor_draft_data($c,$many)===$many);
foreach(['csrf','revision','draft_revision','entry_id','type_key','page[revision]','page[body]','values[../x]','values[bad][id]','values[Bad]'] as $name)
    reject(fn()=>sps_editor_draft_data($c,[$name=>['malicious']]));
foreach([['title'=>['a','b']],['values[key]'=>['a','b']],['values[key]'=>[false]],['body'=>["\0"]],['sets[]'=>['a'=>'b']]] as $bad)
    reject(fn()=>sps_editor_draft_data($c,$bad));
echo "PASS: $n material draft context, field restrictions, independent identities and complete multi-value checks.\n";
