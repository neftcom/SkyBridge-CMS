<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/network-curl-fixture.php';
$root=dirname(__DIR__);define('DR',$root);
require_once $root.'/system/ai/client.php';
require_once $root.'/system/bot-network.php';
require_once $root.'/modules/news-digest/feeds.php';
require_once $root.'/modules/sitemap/providers.php';
require_once $root.'/system/admin-release.php';
require_once $root.'/system/core/diagnostics/advisories.php';
require_once $root.'/system/core/diagnostics/browser-worker.php';
$n=0;
function na_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function na_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|RuntimeException|DomainException $e){na_check(true,'rejected');return;}throw new LogicException('Unsafe network operation accepted.');}
function na_queue(array ...$rows): void {if ($GLOBALS['net_fixture']) throw new LogicException('Unconsumed mock response.');$GLOBALS['net_fixture']=$rows;}
function na_last(): CmsFixtureCurl {return $GLOBALS['net_calls'][array_key_last($GLOBALS['net_calls'])];}
function na_options(string $scheme='https'): array {$ch=na_last();$o=$ch->options;na_check($ch->closed&&$o[CURLOPT_FOLLOWLOCATION]===false&&$o[CURLOPT_SSL_VERIFYPEER]===true&&$o[CURLOPT_SSL_VERIFYHOST]===2,'closed handle, no redirect, TLS enforced');na_check(($o[CURLOPT_PROTOCOLS_STR]??($o[CURLOPT_PROTOCOLS]===CURLPROTO_HTTPS?'https':'http'))===$scheme,'scheme pinned');return $o;}
$c=['provider'=>'deepseek','url'=>'https://api.deepseek.com/chat/completions','key'=>'fixture-secret','model'=>'deepseek-flash','server_key'=>false];
na_queue(['headers'=>["HTTP/2 200\r\n","X-Msh-Track-Id: trace\r\n","Retry-After: 5\r\n"],'parts'=>['{"ok":','true}']]);
na_check(cms_ai_request_once($c,$c['url'],['model'=>'test'],10)===[200,'{"ok":true}',0,'trace',5],'AI actual adapter result');
$o=na_options();na_check($o[CURLOPT_CUSTOMREQUEST]==='POST'&&$o[CURLOPT_POSTFIELDS]==='{"model":"test"}'&&in_array('Authorization: Bearer fixture-secret',$o[CURLOPT_HTTPHEADER],true),'AI JSON and bearer preserved');
$local=array_replace($c,['provider'=>'compatible','url'=>'http://localhost:8080/v1/chat/completions','server_key'=>true]);
na_queue(['parts'=>['{}']]);cms_ai_request_once($local,cms_ai_models_endpoint($local),null,5);
$o=na_options('http');na_check($o[CURLOPT_PROXY]===''&&$o[CURLOPT_RESOLVE]===['localhost:8080:127.0.0.1,[::1]']&&$o[CURLOPT_CUSTOMREQUEST]==='GET','operator local AI with direct loopback');
na_reject(fn()=>cms_ai_request_once(array_replace($local,['server_key'=>false]),$local['url'],[],5));
na_reject(fn()=>cms_ai_request_once($c,'https://foreign.example/chat/completions',[],5));
$claude=array_replace($c,['provider'=>'claude','url'=>'https://api.anthropic.com/v1/messages']);na_queue(['parts'=>['{}']]);cms_ai_request_once($claude,$claude['url'],[],5);$o=na_options();
na_check(in_array('anthropic-version: 2023-06-01',$o[CURLOPT_HTTPHEADER],true)&&in_array('x-api-key: fixture-secret',$o[CURLOPT_HTTPHEADER],true),'Claude native headers');
na_queue(['parts'=>[str_repeat('x',262145)]]);$a=cms_ai_request_once($c,$c['url'],[],5);na_check($a[2]===23&&$a[1]==='','AI response budget');na_options();
na_queue(['parts'=>['{"update_id":9223372036854775808}']]);$r=sps_bot_network_attempt('https://api.telegram.org/botfixture/test','POST',[], '{}','IPv4');
na_check($r['value']['update_id']==='9223372036854775808'&&$r['errno']===0,'bot big integer JSON');$o=na_options();na_check($o[CURLOPT_IPRESOLVE]===CURL_IPRESOLVE_V4,'bot address family');
na_reject(fn()=>sps_bot_network_attempt('https://other.example/','GET',[],null,'auto'));
na_queue(['http'=>200,'errno'=>28]);$before=count($GLOBALS['net_calls']);na_reject(fn()=>sps_bot_http('https://api.telegram.org/botfixture/test','POST',[], '{}',false));na_check(count($GLOBALS['net_calls'])===$before+1,'ambiguous bot response not repeated');
na_queue(['http'=>302,'redirect'=>'https://next.example/feed'],['type'=>'application/rss+xml','parts'=>['fixture']]);
$resolved=[];$feed=sps_digest_fetch_document('https://source.example/feed',false,static function($host)use(&$resolved){$resolved[]=$host;return ['8.8.8.8'];});
$o=na_options();na_check($feed['url']==='https://next.example/feed'&&$feed['body']==='fixture'&&$resolved===['source.example','next.example'],'feed redirects resolved explicitly');
na_check($o[CURLOPT_RESOLVE]===['next.example:443:8.8.8.8']&&$o[CURLOPT_PROXY]===''&&$o[CURLOPT_ENCODING]===''&&$o[CURLOPT_IPRESOLVE]===CURL_IPRESOLVE_V4,'feed pin and decoding');
na_queue(['http'=>302,'redirect'=>'https://private.example/feed']);$before=count($GLOBALS['net_calls']);na_reject(fn()=>sps_digest_fetch_document('https://source.example/feed',false,static fn($host)=>$host==='source.example'?['8.8.8.8']:['127.0.0.1']));na_check(count($GLOBALS['net_calls'])===$before+1,'private redirect refused before curl');
na_queue(['parts'=>[str_repeat('x',2097153)]]);na_reject(fn()=>sps_digest_fetch_document('https://source.example/feed',false,static fn()=>['8.8.8.8']));na_options();
na_queue(['parts'=>['{"totalResults":0}']]);na_check(cms_diag_nvd_request('https://services.nvd.nist.gov/rest/json/cves/2.0?fixture=1')===['totalResults'=>0],'NVD adapter');na_options();
na_reject(fn()=>cms_diag_nvd_request('https://foreign.example/rest/json/cves/2.0'));
$indexnowKey=str_repeat('a',32);
na_reject(fn()=>mod_sitemap__execute('indexnow','https://example.test','',['key'=>$indexnowKey],'notify',null,'https://foreign.example/a'));
na_reject(fn()=>sps_release_fetch('../other',8,static fn()=>null));
if (!sps_runtime_feature_missing('transport')) {
    na_queue(['http'=>202,'parts'=>['discarded']]);na_check(mod_sitemap__execute('indexnow','https://example.test','',['key'=>$indexnowKey],'notify',null,'https://example.test/a')['state']==='accepted','IndexNow fixed endpoint');na_options();
    na_queue(['parts'=>['ab','cd']]);$written='';sps_release_fetch('channel.json',4,static function($bytes)use(&$written){$written.=$bytes;});na_check($written==='abcd','release sink');na_options();
} else {
    na_check(mod_sitemap__execute('indexnow','https://example.test','',['key'=>$indexnowKey],'notify',null,'https://example.test/a')['state']==='unknown','missing transport fails closed');
    na_reject(fn()=>sps_release_fetch('channel.json',4,static fn()=>throw new LogicException('Unexpected write')));
    echo "SKIP: successful IndexNow/release adapters require loaded cURL feature.\n";
}
// PageSpeed sends only a canonical, query-free target to one fixed endpoint.
// DNS results are supplied by a trusted fixture, but the actual adapter
// must still construct the pinned, anonymous, non-redirecting request.
$psiTarget='https://public.example/article';
$psiDns=static function($host,$types): array {
    na_check($host==='www.googleapis.com','PageSpeed fixed DNS host');
    return [['type'=>'A','ip'=>'8.8.8.8']];
};
na_queue(['parts'=>['{"fixture":true}']]);
na_check(cms_diag_psi_request($psiTarget,'mobile',$psiDns)===['fixture'=>true],'PageSpeed object response');
$o=na_options();$ch=na_last();
na_check($ch->url===cms_diag_psi_endpoint($psiTarget,'mobile')&&$o[CURLOPT_RESOLVE]===['www.googleapis.com:443:8.8.8.8']&&
    $o[CURLOPT_PROXY]===''&&$o[CURLOPT_HTTPHEADER]===['Accept: application/json']&&$o[CURLOPT_TIMEOUT_MS]===40000,
    'PageSpeed pinned anonymous HTTPS and bounded timeout');
$before=count($GLOBALS['net_calls']);
na_reject(fn()=>cms_diag_psi_request($psiTarget.'?token=private','mobile',$psiDns));
na_reject(fn()=>cms_diag_psi_request('https://public.example/data/private/x','mobile',$psiDns));
na_reject(fn()=>cms_diag_psi_request($psiTarget,'mobile',static fn()=>[['type'=>'A','ip'=>'127.0.0.1']]));
na_check(count($GLOBALS['net_calls'])===$before,'unsafe PageSpeed inputs refused before curl');
na_queue(['http'=>429,'headers'=>["HTTP/2 429\r\n","Retry-After: 120\r\n"]]);
try {cms_diag_psi_request($psiTarget,'desktop',$psiDns);throw new LogicException('Expected PageSpeed backoff');}
catch(CmsDiagPsiBackoff $e) {na_check($e->seconds===120,'PageSpeed bounded retry-after');}
na_options();
na_queue(['http'=>302,'redirect'=>'https://foreign.example/']);
na_reject(fn()=>cms_diag_psi_request($psiTarget,'mobile',$psiDns));na_options();
na_queue(['parts'=>['[]']]);
na_reject(fn()=>cms_diag_psi_request($psiTarget,'mobile',$psiDns));na_options();
// Anonymous HEAD measurements use the same pinned transport, without a body.
na_queue(['headers'=>["HTTP/2 200\r\n","Content-Length: 8192\r\n","Set-Cookie: fixture-secret\r\n"]]);
$r=cms_net_attempt('https://public.example/image.png','HEAD',['Accept: */*'],null,['trust'=>'public-dns','ips'=>['8.8.8.8'],'connect_ms'=>5,'timeout_ms'=>5,'limit'=>8,'capture'=>['content-length']]);
$o=na_options();na_check($o[CURLOPT_NOBODY]===true&&$o[CURLOPT_CUSTOMREQUEST]==='HEAD'&&!isset($o[CURLOPT_POSTFIELDS])&&$r['headers']===['content-length'=>'8192']&&$r['body']==='','HEAD verified, private headers omitted');
// Transport failures must release the handle, including writer exceptions.
na_queue(['setup'=>false]);na_reject(fn()=>cms_net_attempt('https://fixed.example/','GET',[],null,['connect_ms'=>5,'timeout_ms'=>5,'limit'=>8]));
na_check(na_last()->closed,'failed setup releases handle');
na_queue(['parts'=>['abc']]);na_reject(fn()=>cms_net_attempt('https://fixed.example/','GET',[],null,['connect_ms'=>5,'timeout_ms'=>5,'limit'=>8,'response'=>'sink'],static fn($part)=>throw new RuntimeException('fixture sink failed')));
na_check(na_last()->closed,'failed sink releases handle');
na_check($GLOBALS['net_fixture']===[],'all mock responses consumed');
foreach($GLOBALS['net_calls'] as $ch) na_check($ch->closed,'every handle released');
echo "PASS: $n actual adapter and cURL fixture checks (no live network).\n";
