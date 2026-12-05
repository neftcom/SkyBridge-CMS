<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/network/transport.php';
$n=0;
function nt_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function nt_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){nt_check(true,'rejected');return;}throw new LogicException('Invalid transport accepted.');}
$url='https://public.example/feed';$policy=['connect_ms'=>4000,'timeout_ms'=>2500,'limit'=>8];
$p=cms_net_plan($url,'GET',[],null,$policy);
nt_check($p['protocol']==='https'&&$p['connect_ms']===2500&&$p['timeout_ms']===2500&&!$p['direct']&&$p['resolve']===[],'common HTTPS policy');
foreach(['http://public.example/','ftp://public.example/','https://user:pass@public.example/','https://public.example/#x','https://public.example/a b',"https://public.example/\r\nX",'https://public.example\\@other.example/'] as $bad) nt_reject(fn()=>cms_net_plan($bad,'GET',[],null,$policy));
foreach(['follow'=>true,'proxy'=>'http://local','curl_options'=>[],'verify'=>false] as $k=>$v) nt_reject(fn()=>cms_net_plan($url,'GET',[],null,$policy+[$k=>$v]));
foreach([['timeout_ms'=>0],['connect_ms'=>-1],['limit'=>null],['limit'=>-1],['limit'=>'8'],['family'=>'any'],['trust'=>'arbitrary'],['capture'=>['set-cookie']],['ips'=>['8.8.8.8']],['decode'=>1]] as $bad) nt_reject(fn()=>cms_net_plan($url,'GET',[],null,array_replace($policy,$bad)));
foreach(["Authorization: x\r\nHost: evil",'Host: other.example','Transfer-Encoding: chunked','Proxy-Authorization: secret','Content-Length: 1','Connection: upgrade','Malformed'] as $h) nt_reject(fn()=>cms_net_plan($url,'POST',[$h],'{}',$policy));
nt_reject(fn()=>cms_net_plan($url,'GET',[],'body',$policy));
nt_check(cms_net_plan($url,'HEAD',[],null,$policy)['protocol']==='https','HEAD uses same transport policy');
nt_reject(fn()=>cms_net_plan($url,'HEAD',[],'body',$policy));
nt_reject(fn()=>cms_net_plan($url,'TRACE',[],null,$policy));
foreach(['127.0.0.1','10.0.0.1','169.254.169.254','100.64.0.1','192.0.2.1','224.0.0.1','::1','::ffff:8.8.8.8','64:ff9b::a9fe:a9fe','fc00::1','fe80::1','ff02::1'] as $ip) {
    nt_check(!cms_net_public_ip($ip),'nonpublic IP');
    nt_reject(fn()=>cms_net_pin($url,['8.8.8.8',$ip]));
}
$public=$policy+['trust'=>'public-dns','ips'=>['8.8.8.8','2001:4860:4860::8888','8.8.8.8']];
$p=cms_net_plan($url,'GET',[],null,$public);
nt_check($p['direct']&&$p['resolve']===['public.example:443:8.8.8.8,[2001:4860:4860::8888]'],'validated addresses pinned, proxy off');
nt_reject(fn()=>cms_net_plan($url,'GET',[],null,$policy+['trust'=>'public-dns']));
nt_reject(fn()=>cms_net_plan('https://public.example:444/feed','GET',[],null,$public));
nt_reject(fn()=>cms_net_plan($url,'GET',[],null,$public+['family'=>'IPv4']));
nt_reject(fn()=>cms_net_plan('https://8.8.8.8/','GET',[],null,$public));
nt_check(cms_net_public_dns($url,static fn($h,$t)=>[['type'=>'CNAME'],['ip'=>'8.8.8.8'],['ipv6'=>'2001:4860:4860::8888']])===['8.8.8.8','2001:4860:4860::8888'],'DNS records normalized');
foreach([false,[],[['ip'=>'8.8.8.8'],['ip'=>'127.0.0.1']]] as $records) nt_reject(fn()=>cms_net_public_dns($url,static fn()=>$records));
$local=cms_net_plan('http://localhost:8080/v1/models','GET',[],null,$policy+['trust'=>'operator']);
nt_check($local['direct']&&$local['protocol']==='http'&&$local['resolve']===['localhost:8080:127.0.0.1,[::1]'],'explicit operator loopback');
nt_reject(fn()=>cms_net_plan('http://localhost:8080/','GET',[],null,$policy));
nt_reject(fn()=>cms_net_plan('http://10.0.0.1/','GET',[],null,$policy+['trust'=>'operator']));
$p=cms_net_plan($url,'GET',[],null,$policy+['capture'=>['retry-after','x-msh-track-id']]);$r=new CmsNetResponse($p);
nt_check($r->write('abc')===3&&$r->write('defgh')===5&&$r->write('i')===0&&$r->write('')===0,'bounded buffer refuses all later bytes');
$r->header("HTTP/1.1 200 Connection established\r\n");$r->header("Retry-After: 500\r\n");$r->header("HTTP/2 200\r\n");
$r->header("X-Msh-Track-Id: final\r\n");$r->header("Set-Cookie: secret\r\n");$r->header("Retry-After: 2\r\n");
nt_check($r->result()===['body'=>'abcdefgh','bytes'=>8,'oversize'=>true,'headers'=>['x-msh-track-id'=>'final','retry-after'=>'2']],'only selected final response headers');
$written='';$sink=new CmsNetResponse(cms_net_plan($url,'GET',[],null,$policy+['response'=>'sink']),static function($part)use(&$written){$written.=$part;});
nt_check($sink->write('1234')===4&&$sink->write('56789')===0&&$written==='1234'&&$sink->result()['body']==='','streamed sink does not receive oversize');
$discard=new CmsNetResponse(cms_net_plan($url,'GET',[],null,array_replace($policy,['response'=>'discard','limit'=>null])));
nt_check($discard->write(str_repeat('x',100))===100&&$discard->result()['body']===''&&$discard->result()['bytes']===100,'discard retains no response body');
nt_reject(fn()=>new CmsNetResponse($p,static fn()=>null));
nt_reject(fn()=>new CmsNetResponse(cms_net_plan($url,'GET',[],null,$policy+['response'=>'sink'])));
foreach([5,6,7,28,55,56] as $errno) nt_check(cms_net_retryable(0,$errno,true,false,[5,6,7,28,55,56]),'read retry');
foreach([28,35,52,55,56] as $errno) nt_check(!cms_net_retryable(0,$errno,false,false,[28,35,52,55,56],true,true),'uncertain write not replayed');
foreach([6,7] as $errno) nt_check(cms_net_retryable(0,$errno,false,false,[],true)&&!cms_net_retryable(200,$errno,false,false,[],true),'preconnect retry only without HTTP response');
foreach([429,500,503] as $status) nt_check(cms_net_retryable($status,0,true,false,[],false,true)&&!cms_net_retryable($status,0,false,false,[],false,true),'HTTP backoff read only');
nt_check(!cms_net_retryable(429,23,true,true,[23],true,true)&&!cms_net_retryable(0,60,true,false,[7,28],true,true),'oversize and TLS not replayed');
echo "PASS: $n common network policy, DNS, response and retry checks.\n";
