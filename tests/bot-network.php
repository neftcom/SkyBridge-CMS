<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/bot-network.php';
$n=0;
function network_check($ok,$label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$attempts=[];
$reply=static function($family) use(&$attempts) {
    $attempts[]=$family;
    return ['family'=>$family,'errno'=>$family==='IPv4'?0:28,'http'=>$family==='IPv4'?200:0,'value'=>['ok'=>true]];
};
network_check(sps_bot_network_run($reply,true)===[200,['ok'=>true]] && $attempts===['auto','IPv4'],'read-only fallback');
$attempts=[];
try {sps_bot_network_run($reply,false);throw new LogicException('mutation timeout accepted');}
catch (RuntimeException $e) {network_check($attempts===['auto'] && str_contains($e->getMessage(),'cURL 28'),'uncertain write not retried');}
network_check(sps_bot_network_retry(7,false) && sps_bot_network_retry(6,false),'pre-connect failure may retry');
network_check(!sps_bot_network_retry(60,true) && !sps_bot_network_retry(77,true),'no bypass of TLS validation');
$attempts=[];
network_check(sps_bot_network_run($reply,false,'IPv4')===[200,['ok'=>true]] && $attempts===['IPv4'],'IPv4 success once');
$report=sps_bot_network_diagnose('telegram',static fn($family)=>['family'=>$family,'errno'=>$family==='IPv6'?7:0,'http'=>$family==='IPv6'?0:302,'value'=>null]);
network_check(count($report)===3 && $report[0]['ok'] && $report[1]['ok'] && !$report[2]['ok'],'independent probe modes');
network_check(str_contains($report[2]['message'],'cURL 7') && str_contains($report[0]['message'],'HTTP 302'),'actionable diagnostic');
try {sps_bot_network_run(static fn($family)=>['family'=>$family,'errno'=>6,'http'=>0,'value'=>null],true);throw new LogicException('DNS failure accepted');}
catch(RuntimeException $e){network_check(str_contains($e->getMessage(),'auto:') && str_contains($e->getMessage(),'IPv4:') && str_contains($e->getMessage(),'cURL 6'),'both failures preserved');}
require_once dirname(__DIR__).'/modules/telegram/assistant-connection.php';
network_check(!function_exists('sps_digest_bot_control'),'assistant independent of news module');
require_once dirname(__DIR__).'/system/telegram-webhook.php';
network_check(sps_tg_webhook_decode('{"update_id":9223372036854775808}')['update_id']==='9223372036854775808','shared webhook preserves large IDs');
foreach(['null','bad','1','[]','[{}]'] as $bad) {try {sps_tg_webhook_decode($bad);throw new LogicException('bad webhook accepted');} catch(JsonException $e) {network_check(true,'invalid webhook rejected');}}
try {sps_tg_webhook_decode(str_repeat('x',SPS_TG_WEBHOOK_BYTES+1));throw new LogicException('oversize accepted');} catch(LengthException $e) {network_check(true,'oversize webhook rejected');}
network_check(sps_tg_bot_checked(static fn()=>['ok'=>true,'result'=>['url'=>'']], '1:fixture','getWebhookInfo')===['url'=>''],'shared API result');
try {sps_tg_bot_checked(static fn()=>['ok'=>false], '1:fixture','getWebhookInfo');throw new LogicException('invalid API result');} catch(RuntimeException $e) {network_check(true,'provider failure rejected');}
network_check(sps_messaging_webhook_decode(' {"id":9223372036854775808} ',32)['id']==='9223372036854775808','MAX shared envelope preserves exact IDs');
try {sps_messaging_webhook_decode(str_repeat('x',SPS_MESSAGING_WEBHOOK_BYTES+1),32);throw new LogicException('oversize accepted');} catch(LengthException $e) {network_check(true,'shared MAX size limit');}
echo "PASS: $n network checks.\n";
