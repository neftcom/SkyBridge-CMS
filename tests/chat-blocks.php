<?php
if(PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/conversation-blocks.php';
require_once dirname(__DIR__).'/system/core/block-actions.php';
require_once dirname(__DIR__).'/modules/ai-chat/message-store.php';
$n=0;function ck(bool $ok,string $label): void {global $n;if(!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|JsonException $e){ck(true,'rejected');return;}throw new LogicException('Expected invalid block');}
$o='https://example.test';$request=['e'=>['operation'=>'search.evidence','version'=>1],'d'=>['operation'=>'content.placement.read','version'=>1], 'x'=>['operation'=>'scheduler.metadata','version'=>1]];
$result=['e'=>['sources'=>[['title'=>'<script>x</script>','url'=>'/service','text'=>'SECRET raw excerpt'],['title'=>'duplicate','url'=>$o.'/service'],['title'=>'foreign','url'=>'https://evil.test/'],['title'=>'bad','url'=>'javascript:alert(1)']]],
 'd'=>['available'=>true,'items'=>[['href'=>'/service/1','title'=>'Service','summary'=>'Description','body'=>'PRIVATE BODY','fields'=>[['title'=>'Term','value'=>'30 days'],['title'=>'Large','value'=>str_repeat('x',8193)]]]]], 'x'=>['jobs'=>[['private'=>'SECRET']]]];
$public=cms_conversation_blocks_from_reads($request,$result,$o);
ck(count($public)===1&&$public[0]['partial']&&$public[0]['items']===[['title'=>'<script>x</script>','url'=>$o.'/service']],'public only, deduplicated safe same-origin reference');
$full=cms_conversation_blocks_from_reads($request,$result,$o,['content.placement.read']);
ck(count($full)===2&&$full[1]['kind']==='details'&&$full[1]['partial']&&$full[1]['items'][0]['fields']===[['label'=>'Term','value'=>'30 days']],'authorized detail projection and partial field');
$json=json_encode($full,JSON_THROW_ON_ERROR);ck(!str_contains($json,'SECRET')&&!str_contains($json,'PRIVATE BODY'),'no unrelated or raw content');
ck(cms_conversation_blocks_decode($json)===$full,'typed round trip');
foreach(['//example.test/x','https://evil.test/x','http://example.test/x','https://u@example.test/x','https://example.test/%252f','javascript:alert(1)','/../x','/a%00','/a\\b','/a x'] as $url) ck(cms_conversation_block_link($url,$o)===null,'unsafe link');
foreach(['/service?lang=ru#block-2',$o.'/service'] as $url) ck(cms_conversation_block_link($url,$o)!==null,'safe same-origin link');
foreach([array_replace($full[0],['kind'=>'checkout']),array_replace($full[0],['version'=>2]),$full[0]+['html'=>'<script>'],array_replace($full[0],['items'=>[['title'=>'x','url'=>'https://evil.test/']]]),array_replace($full[1],['items'=>[['title'=>'x','url'=>$o.'/x','summary'=>'x','fields'=>[['label'=>'pay','value'=>'x','action'=>'charge']]]]])] as $bad) reject(fn()=>cms_conversation_blocks_validate([$bad]));
reject(fn()=>cms_conversation_blocks_decode('{}')); // empty JSON object is not a list
ck(cms_block_chat_response_requested(['act'=>'chat_send','chat_response'=>'json'])&&!cms_block_chat_response_requested(['act'=>'chat_clear','chat_response'=>'json']),'only send receipt negotiation');
$accepted=cms_chat_message_receipt(['id'=>17,'status'=>'pending'],[],'error');$receipt=cms_block_chat_response_model($accepted,'/chat#block-1');
ck($receipt===['result'=>'error','accepted'=>true,'message_id'=>17,'return_url'=>'/chat#block-1'],'saved question, failed answer distinct');
ck(cms_block_chat_response_model(cms_chat_message_receipt(['id'=>0,'status'=>'pending']),'/chat')['accepted']===false,'busy before append not accepted');
ck(cms_block_chat_response_model(['result'=>'limit','secret'=>'x'],'/chat')===['result'=>'limit','accepted'=>false,'message_id'=>null,'return_url'=>'/chat'],'closed receipt projection');
echo "PASS: $n conversation block projection, validation and send receipt checks.\n";
