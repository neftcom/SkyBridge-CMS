<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/news-digest/feeds.php';
require_once dirname(__DIR__).'/modules/news-digest/source-read.php';
require_once dirname(__DIR__).'/modules/news-digest/relevance.php';
$n=0;
function network_check($ok,$name) {global $n;if (!$ok) throw new LogicException($name);++$n;}
function network_reject(callable $fn) {
    try {$fn();}catch (RuntimeException|InvalidArgumentException|DomainException $e) {return;}
    throw new LogicException('Unexpected successful request');
}
foreach (['127.0.0.1','10.0.0.1','169.254.169.254','172.16.0.1','192.168.0.1','100.64.0.1','192.0.2.10','198.18.0.1','203.0.113.1','224.0.0.1','255.255.255.255','::1','not-an-ip'] as $ip)
    network_check(!cms_net_public_ip($ip,'IPv4'),'not public '.$ip);
network_check(cms_net_public_ips(['8.8.8.8','1.1.1.1','8.8.8.8'],'IPv4')===['8.8.8.8','1.1.1.1'],'deduplicated DNS');
network_reject(fn()=>cms_net_public_ips(['8.8.8.8','127.0.0.1'],'IPv4'));++$n;
network_reject(fn()=>cms_net_public_ips([],'IPv4'));++$n;
foreach ([7,28,52,55,56] as $errno) network_check(cms_net_retryable(0,$errno,true,false,[7,28,52,55,56]),'retry network '.$errno);
foreach ([[403,7,false],[429,28,false],[200,56,false],[0,60,false],[0,35,false],[0,28,true]] as $args)
    network_check(!cms_net_retryable($args[0],$args[1],true,$args[2],[7,28,52,55,56]),'no unsafe retry');
$first='https://source.example/feed';$next='https://redirect.example/feed';
$ok=['ok'=>true,'http'=>200,'errno'=>0,'redirect'=>'','type'=>'application/rss+xml','body'=>'fixture','oversize'=>false];
$bad=array_replace($ok,['ok'=>false,'http'=>0,'errno'=>7,'body'=>'']);
$resolve=static fn($host)=>['8.8.8.8','1.1.1.1'];
$seen=[];
$result=sps_digest_network_fetch($first,false,$resolve,static function($url,$host,$ip,$timeout) use(&$seen,$ok,$bad,$next) {
    $seen[]=[$host,$ip,$timeout];
    if ($host==='source.example' && $ip==='8.8.8.8') return $bad;
    if ($host==='source.example') return array_replace($ok,['http'=>302,'redirect'=>$next]);
    return $ok;
},static fn()=>0);
network_check($result['url']===$next && $result['body']==='fixture','redirect returns actual address');
network_check(array_column($seen,0)===['source.example','source.example','redirect.example'] && array_column($seen,1)===['8.8.8.8','1.1.1.1','8.8.8.8'],'DNS per hop and alternate address');
$attempts=0;
$forbidden=static function() use(&$attempts,$ok){++$attempts;return array_replace($ok,['http'=>403]);};
network_reject(fn()=>sps_digest_network_fetch($first,false,$resolve,$forbidden,static fn()=>0));++$n;
network_check($attempts===1,'HTTP 403 not retried');
$attempts=0;
$redirect=static function() use(&$attempts,$ok,$next){++$attempts;return array_replace($ok,['http'=>302,'redirect'=>$next]);};
network_reject(fn()=>sps_digest_network_fetch($first,false,static fn($host)=>$host==='source.example'?['8.8.8.8']:['127.0.0.1'],
    $redirect,static fn()=>0));++$n;
network_check($attempts===1,'private redirect blocked before transport');
network_reject(fn()=>sps_digest_network_fetch($first,false,$resolve,static fn()=>array_replace($ok,['http'=>302,'redirect'=>'http://source.example/feed']),static fn()=>0));++$n;
$clock=0;
network_reject(fn()=>sps_digest_network_fetch($first,false,$resolve,static function() use(&$clock,$bad){$clock=18001;return $bad;},static function() use(&$clock){return $clock;}));++$n;
// Generic reader, independent of digest format or source classification.
$identity=static fn(string $url): string=>$url;$attempts=0;
network_reject(static function()use($first,$identity,&$attempts,$ok) {
    cms_net_public_read($first,$identity,100,100,'fixture','auto',static fn($host)=>['8.8.8.8'],
        static function()use(&$attempts,$ok,$first){++$attempts;return array_replace($ok,['http'=>302,'redirect'=>$first]);},static fn()=>0);
});++$n;
network_check($attempts===1,'redirect loop stopped before a second request');
$t=0;
network_reject(static function()use($first,$identity,&$t,$ok) {
    cms_net_public_read($first,$identity,100,100,'fixture','auto',static fn($host)=>['8.8.8.8'],
        static function()use(&$t,$ok){$t=101;return $ok;},static function()use(&$t){return $t;});
});++$n;
$result=cms_net_public_read($first,$identity,100,100,'fixture','auto',static fn($host)=>['2606:4700:4700::1111'],
    static function($url,$host,$ip,$timeout)use($ok){network_check($ip==='2606:4700:4700::1111','public IPv6');return $ok;},static fn()=>0);
network_check($result['body']==='fixture','core reader can read IPv6');
$pravo='https://publication.pravo.gov.ru/documents/block/foiv090';
foreach (['foiv090','foiv098','foiv274','foiv325'] as $block) {
    $source='https://publication.pravo.gov.ru/documents/block/'.$block;
    $url=sps_digest_pravo_fallback($source,'page',20);
    network_check($url==='https://publication.pravo.gov.ru/api/Rss?block='.$block.'&pageSize=30','exact agency and size');
    network_check(sps_digest_pravo_response_url($url,$source),'valid response route');
    network_check(!sps_digest_pravo_response_url(str_replace('block='.$block,'block=government',$url),$source),'unfiltered redirect refused');
}
network_check(sps_digest_pravo_fallback($pravo,'page',null)==='https://publication.pravo.gov.ru/api/Rss?block=foiv090&pageSize=100','all available RSS entries');
network_check(sps_digest_pravo_fallback('https://publication.pravo.gov.ru/documents/block/foiv999','page',10)===null,'not an approved alternative');
network_check(sps_digest_pravo_fallback($pravo,'json',10)===null,'custom format preserved');
network_check(!sps_digest_pravo_response_url('https://user@publication.pravo.gov.ru/api/Rss?block=foiv090',$pravo),'credentials refused');
$row=['url'=>'http://publication.pravo.gov.ru/File/Pdf?eoNumber=0001202611250001','title'=>'Правила инженерных изысканий','source'=>$pravo,'date'=>'2026-11-25','kind'=>'rss','excerpt'=>'Требования к инженерным изысканиям','source_text'=>'Требования к инженерным изысканиям'];
$records=sps_digest_pravo_records([$row,array_replace($row,['url'=>'https://publication.pravo.gov.ru/Document/View/0001202611250001'])],$pravo);
network_check(count($records)===1 && $records[0]['url']==='https://publication.pravo.gov.ru/document/0001202611250001','canonical publication and deduplication');
network_check($records[0]['retrieval']==='pravo-rss' && $records[0]['source']===$pravo,'attribution preserved');
network_reject(fn()=>sps_digest_pravo_records([array_replace($row,['url'=>'https://foreign.example/document/0001202611250001'])],$pravo));++$n;
foreach (['https://regulation.gov.ru/api/public/Rss/','https://protect.gost.ru/',$pravo,'https://www.minstroyrf.gov.ru/docs/'] as $source) {
    $item=['source'=>$source,'title'=>'Общие правила','excerpt'=>'','source_text'=>''];
    $context=sps_digest_source_context($item);
    $item['excerpt']=$item['source_text']=$context.' Условия назначения выплат.';
    $input=sps_digest_selection_input($item);
    network_check($input['source_text']==='Условия назначения выплат.' && $input['excerpt']===$input['source_text'],'legacy notice stripped');
    network_check(!sps_digest_evidence_supported($input,$context),'editorial notice is not source evidence');
}
if (class_exists('DOMDocument')) {
    $rss='<rss version="2.0"><channel><title>Ведомство</title><item><title>Правила изысканий</title><link>https://publication.pravo.gov.ru/document/0001202611250001</link><description>Требования к инженерным изысканиям.</description></item></channel></rss>';
    $checked=sps_digest_read_source($pravo,'page',10,static function($url) use($pravo,$rss) {
        if ($url===$pravo) throw new RuntimeException('page unavailable');
        return ['url'=>$url,'body'=>$rss];
    });
    network_check($checked['fallback']==='Официальный RSS' && count($checked['lists'][0])===1 && count($checked['warnings'])===1 && !$checked['errors'],'actual XML fallback');
    $reg=sps_digest_parse($rss,'https://regulation.gov.ru/api/public/Rss/')[0];
    network_check($reg['source_text']==='Требования к инженерным изысканиям.','no fabricated evidence in RSS');
} else echo "SKIP: DOM/XML adapter integration.\n";
echo "PASS: $n source network, fallback and evidence checks.\n";
