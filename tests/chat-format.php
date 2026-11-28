<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/ai-chat/format.php';
$n=0;function ck($v): void {global $n;if (!$v) throw new LogicException('Chat format check '.($n+1));++$n;}
function rejected(callable $fn): void {try {$fn();}catch(InvalidArgumentException $e){ck(true);return;}throw new LogicException('Invalid chat input accepted.');}
$id=str_repeat('a',32);ck(cms_chat_id($id)===$id);
foreach(['../x','',[],str_repeat('z',32),str_repeat('a',33)] as $bad) rejected(fn()=>cms_chat_id($bad));
foreach(['ai','direct','group','mixed'] as $kind) ck(cms_chat_kind($kind)===$kind&&cms_chat_mode_allowed('all',$kind));
rejected(fn()=>cms_chat_kind('public'));
ck(cms_chat_mode_allowed('users','direct')&&cms_chat_mode_allowed('users','group'));
ck(!cms_chat_mode_allowed('users','mixed')&&!cms_chat_mode_allowed('users','ai'));
ck(cms_chat_mode_allowed('ai','ai')&&!cms_chat_mode_allowed('ai','group')&&!cms_chat_mode_allowed('bad','ai'));
ck(cms_chat_pair(2,1)==='1:2'&&cms_chat_pair(1,2)==='1:2');
rejected(fn()=>cms_chat_pair(1,1));rejected(fn()=>cms_chat_pair(0,1));
$history=[['kind'=>'assistant','body'=>'latest'],['kind'=>'user','body'=>'earlier']];
$prompt=['text'=>'fixture contract'];
$private=cms_chat_ai_input('ai',$history,'my question',$prompt,100);
$data=json_decode($private[1]['content'],true,16,JSON_THROW_ON_ERROR);
ck($private[0]===['role'=>'system','content'=>'fixture contract']);
ck($data['history']===[['role'=>'user','content'=>'earlier'],['role'=>'assistant','content'=>'latest']]);
ck($data['question']==='my question');
$secret=(static function(): iterable {throw new LogicException('Mixed history must never be read.');yield [];})();
$mixed=cms_chat_ai_input('mixed',$secret,'my message',$prompt,100);
ck(json_decode($mixed[1]['content'],true,16,JSON_THROW_ON_ERROR)===['history'=>[],'question'=>'my message']);
$small=cms_chat_ai_input('ai',$history,'q',$prompt,7);
ck(json_decode($small[1]['content'],true,16,JSON_THROW_ON_ERROR)['history']===[['role'=>'assistant','content'=>'latest']]);
rejected(fn()=>cms_chat_ai_input('direct',[],'q',$prompt,100));
rejected(fn()=>cms_chat_ai_input('mixed',[],'long',$prompt,3));
rejected(fn()=>cms_chat_ai_input('ai',[['kind'=>'system','body'=>'x']],'q',$prompt,100));
echo "PASS: $n conversation identity, mode and AI privacy checks.\n";
