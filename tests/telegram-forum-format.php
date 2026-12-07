<?php
if(PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/system/core/discussion-bridge-format.php';
require dirname(__DIR__).'/modules/telegram/forum-format.php';
$n=0;
function ck(bool $b): void {global $n;if(!$b) throw new RuntimeException('check '.($n+1));++$n;}
function reject(callable $f): void {try {$f();}catch(InvalidArgumentException|DomainException $e){ck(true);return;}throw new RuntimeException('Expected rejection');}
$bot=str_repeat('a',64);$chat='-1001234567890';$route=cms_discussion_bridge_route($chat,'12');
ck(strlen($route)===64&&$route!==cms_discussion_bridge_route($chat,'13'));
ck($route!==cms_discussion_bridge_route('-1001234567891','12'));
ck(cms_discussion_bridge_message($chat,'42')!==cms_discussion_bridge_message('-1001234567891','42'));
ck(cms_discussion_bridge_key('telegram',$bot,'map',$route)==='discussion-bridge/telegram/'.$bot.'/map/'.$route.'.json');
ck(cms_discussion_bridge_key('telegram',$bot,'in',$route)!==cms_discussion_bridge_key('max',$bot,'in',$route));
foreach(['../x','x/../y','x//y','x\\y','x.json',''] as $bad) reject(fn()=>cms_discussion_bridge_key('telegram',$bot,'out',$bad));
reject(fn()=>cms_discussion_bridge_key('telegram','x','map',$route));
reject(fn()=>cms_discussion_bridge_key('telegram',$bot,'secret',$route));
foreach(['0','01','-1','1e3','1.2','9999999999999999999',1.0,[],null] as $bad) reject(fn()=>sps_tg_forum_id($bad));
foreach(['123','@group','-42','-100','-1001x'] as $bad) reject(fn()=>sps_tg_forum_id($bad,true));
ck(sps_tg_forum_id(123)==='123'&&sps_tg_forum_id($chat,true)===$chat);
$m=['chat'=>['id'=>$chat,'type'=>'supergroup'],'from'=>['id'=>7,'is_bot'=>false],'is_topic_message'=>true,'message_thread_id'=>12,'message_id'=>42,'date'=>100,'text'=>' Ответ '];
$event=static fn(array $m)=>sps_tg_forum_event(['message'=>$m]);
$expected=['kind'=>'reply','actor'=>'7','chat'=>$chat,'thread'=>'12','message'=>'42','parent'=>null,'text'=>'Ответ','date'=>100];
ck($event($m)===$expected);
$parent=['chat'=>$m['chat'],'message_id'=>23,'message_thread_id'=>12];
ck($event($m+['reply_to_message'=>$parent])===array_replace($expected,['parent'=>'23']));
ck($event($m+['reply_to_message'=>['chat'=>$m['chat'],'message_id'=>12]])===$expected);
foreach([['from'=>['id'=>7,'is_bot'=>true]],['sender_chat'=>['id'=>$chat]],['forward_origin'=>[]],['is_automatic_forward'=>true],['via_bot'=>[]],['text'=>'/command'],['text'=>''],['text'=>str_repeat('a',16385)],['is_topic_message'=>false],['message_thread_id'=>1],['date'=>0],['date'=>'100'],['external_reply'=>[]],['quote'=>[]],['reply_to_message'=>array_replace($parent,['message_thread_id'=>13])],['reply_to_message'=>array_replace($parent,['message_id'=>42])],['reply_to_message'=>array_replace($parent,['chat'=>['type'=>'supergroup','id'=>'-1001234567891']])],['chat'=>['id'=>$chat,'type'=>'channel']]] as $bad) ck($event(array_replace($m,$bad))===null);
ck(sps_tg_forum_event(['edited_message'=>$m])===null);
$private=['chat'=>['id'=>7,'type'=>'private'],'from'=>['id'=>7,'is_bot'=>false],'message_id'=>55,'date'=>100,'text'=>'/forumlink '.str_repeat('a',48)];
ck($event($private)===['kind'=>'pair','actor'=>'7','message'=>'55','date'=>100,'code'=>str_repeat('a',48)]);
ck($event(array_replace($private,['text'=>'/forumunlink']))===['kind'=>'unlink','actor'=>'7','message'=>'55','date'=>100]);
ck($event(array_replace($private,['chat'=>['id'=>8,'type'=>'private']]))===null);
ck($event(array_replace($private,['date'=>0]))===null);
ck($event(array_replace($private,['date'=>'100']))===null);
ck(sps_tg_forum_reserved_command(['message'=>['text'=>' /forumlink@bot wrong']])&&sps_tg_forum_reserved_command(['message'=>['text'=>'/FORUMUNLINK']]));
ck(!sps_tg_forum_reserved_command(['message'=>['text'=>'/search forumlink']]));
$link='https://example.test/forum?pi_1=c-123#block-1-comment-7';$body=cms_discussion_bridge_body(str_repeat('🙂',1700),$link);
ck(preg_match('//u',$body)===1&&str_ends_with($body,'…' . "\n\n".$link));
ck(cms_discussion_bridge_body('hello',$link)==='hello' . "\n\n".$link);
reject(fn()=>cms_discussion_bridge_body('x','http://example.test/'));
reject(fn()=>cms_discussion_bridge_body('x','https://example.test/'.str_repeat('x',520)));
$job=['chat'=>$chat,'thread'=>'12','parent'=>'23','text'=>$body];$params=sps_tg_forum_send_params($job);
ck($params['chat_id']===$chat&&$params['message_thread_id']===12&&$params['reply_parameters']===['message_id'=>23,'allow_sending_without_reply'=>false]&&!isset($params['parse_mode']));
ck(!isset(sps_tg_forum_send_params(array_replace($job,['parent'=>null]))['reply_parameters']));
reject(fn()=>sps_tg_forum_send_params(array_replace($job,['thread'=>'1'])));
$confirmed=['ok'=>true,'result'=>['chat'=>['id'=>$chat],'message_thread_id'=>12,'message_id'=>42]];
ck(sps_tg_forum_confirmation($job,$confirmed)==='42');
ck(sps_tg_forum_confirmation($job,['ok'=>false])===null);
foreach([null,[],['ok'=>true],['ok'=>'false'],array_replace_recursive($confirmed,['result'=>['chat'=>['id'=>'-1001234567891']]]),array_replace_recursive($confirmed,['result'=>['message_thread_id'=>13]]),array_replace_recursive($confirmed,['result'=>['message_id'=>0]])] as $bad) {
    try {sps_tg_forum_confirmation($job,$bad);throw new LogicException('Ambiguous delivery accepted');}
    catch(InvalidArgumentException|RuntimeException $e) {ck(true);}
}
echo "PASS: $n bridge identity, routing, command isolation and text projection checks.\n";
