<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require DR.'/system/ai/client.php';
require_once DR.'/system/core/locale.php';
require_once DR.'/system/admin-session.php';
$n=0;function ck($v,string $why): void {global $n;if (!$v) throw new LogicException($why);++$n;}
function reject(callable $fn,string $why): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){ck(true,$why);return;}throw new LogicException('Expected rejection: '.$why);}
foreach(['https://example.org/article','https://www.example.org:443/a?x=1#ref','http://example.org:80/a','https://xn--e1afmkfd.xn--p1ai/статья','https://example.org/'.str_repeat('a',8172)] as $url)
    ck(cms_ai_web_url($url),'public-looking URL '.$url);
foreach(['','//example.org','ftp://example.org','file:///etc/passwd','javascript:alert(1)','data:text/html,test',
    'https://user:pass@example.org','https://user@example.org','https://example.org:8080/a','http://localhost','https://localtest.local/a',
    'http://127.0.0.1','http://127.1','http://2130706433','http://0x7f000001','http://0x7f.0x0.0x0.0x1','http://[::1]',
    'http://10.0.0.1','http://169.254.169.254','http://private','https://x.internal/a','https://x.home.arpa','https://x.onion',
    'https://example.org\\@other.org','https://example.org/%zz x','https://example.org/"x','https://example.org/'.str_repeat('a',8192),null,[]] as $url)
    ck(!cms_ai_web_url($url),'invalid/non-public URL');
$limits=sps_ai_profile_providers()['deepseek']['web_limits'];
foreach(['a','новости site:example.org',str_repeat('я',128),str_repeat('🌐',128)] as $query)
    ck(cms_ai_web_input('web-search',['query'=>$query,'count'=>50],$limits)===['query'=>$query,'count'=>50],'query preserved');
foreach(['','   ',"\u{00a0}",str_repeat('a',129),str_repeat('я',129),"query\nsecret","\xff",[],null] as $query)
    reject(fn()=>cms_ai_web_input('web-search',['query'=>$query,'count'=>10],$limits),'bad query');
foreach([0,51,'10',1.0,null,[]] as $count) reject(fn()=>cms_ai_web_input('web-search',['query'=>'public','count'=>$count],$limits),'bad count');
foreach(['localization','ori_question','need_content','url','key'] as $extra)
    reject(fn()=>cms_ai_web_input('web-search',['query'=>'public','count'=>10,$extra=>'secret'],$limits),'unreviewed data excluded');
reject(fn()=>cms_ai_web_input('article-format',['query'=>'x','count'=>1],$limits),'inference not a web tool');
reject(fn()=>cms_ai_web_input('web-fetch',['url'=>'http://localhost'],[]),'private fetch rejected');
reject(fn()=>cms_ai_web_input('web-fetch',['url'=>'https://example.org','key'=>'secret'],[]),'extra fetch fields rejected');
$c=['url'=>'https://api.deepseek.com/chat/completions','model'=>'deepseek-v4-pro','key'=>'fixture-not-a-real-key','ready'=>true,'verified'=>true,'provider'=>'deepseek'];
$stamp=str_repeat('a',64);$binding=['connection'=>$c,'stamp'=>$stamp];$resolve=static fn()=>$binding;
ck(cms_ai_web_endpoint($c,'web-search')==='https://api.deepseek.com/v1/tools/search','fixed search endpoint');
ck(cms_ai_web_endpoint($c,'web-fetch')==='https://api.deepseek.com/v1/tools/fetch','fixed fetch endpoint');
ck(cms_ai_web_endpoint(array_replace($c,['url'=>'https://api.deepseek.com/v1/chat/completions']),'web-fetch')!==null,'verified v1 endpoint');
foreach([['ready'=>false],['verified'=>false],['provider'=>'openai'],['key'=>''],['url'=>'https://api.openai.com/v1/chat/completions'],['url'=>'https://api.mistral.ai/v1/chat/completions'],['url'=>'https://api.deepseek.com.evil.org/chat/completions'],['url'=>'https://api.deepseek.com/chat/completions?x=1']] as $change) {
    $other=array_replace($c,$change);
    ck(cms_ai_web_access(['connection'=>$other,'stamp'=>$stamp],'web-search')===null,'unsupported/unverified provider unavailable');
    reject(fn()=>cms_ai_web_exchange('web-search',['query'=>'public','count'=>1],$stamp,static fn()=>['connection'=>$other,'stamp'=>$stamp],static function(){throw new LogicException('Unexpected network request');}),'unsupported provider no request');
}
ck(cms_ai_web_access(null,'web-fetch')===null,'no grant');
$access=cms_ai_web_access($binding,'web-search');ck($access===['stamp'=>$stamp,'destination'=>sps_ai_fingerprint($c),'provider'=>'deepseek','limits'=>$limits],'access excludes connection object and key');
$rows=[['url'=>'https://example.org/article','title'=>'<script>test</script>','snippet'=>'<img src=x>','summary'=>'Summary','site_name'=>'Example','date'=>'2026-11-29T00:00:00Z','rerank_score'=>2.4,'authority'=>3,'content'=>'SECRET_RAW','site_icon'=>'https://example.org/icon'],
    ['url'=>'https://example.org/article','title'=>'duplicate'],['url'=>'http://localhost/secret','title'=>'private'],
    ['url'=>'https://example.net/another','title'=>'Other','site_name'=>null,'date'=>null,'authority'=>-1,'rerank_score'=>7]];
$sent=0;$send=static function($conn,$url,$payload) use(&$sent,$c,$rows) {++$sent;ck($conn===$c,'same verified connection');ck($url==='https://api.deepseek.com/v1/tools/search','only fixed search service');ck($payload===['query'=>'public','count'=>4,'need_content'=>false],'only public query, count, no auto-read');return ['results'=>$rows];};
$r=cms_ai_web_exchange('web-search',['query'=>'public','count'=>4],$stamp,$resolve,$send);
ck($sent===1&&count($r['results'])===2&&$r['omitted']===2&&$r['provider']==='deepseek','normalized deduplicated results');
ck(!str_contains(json_encode($r),'SECRET_RAW')&&!str_contains(json_encode($r),'site_icon'),'body/icon omitted');
ck($r['results'][0]['score']===2.4&&$r['results'][0]['authority']===3&&$r['results'][0]['date']===$rows[0]['date'],'source metadata retained');
ck($r['results'][1]['score']===null&&$r['results'][1]['authority']===null,'unknown ratings not invented');
ck(cms_ai_deepseek_web_result('web-search',['results'=>[]],['count'=>10],'deepseek')['results']===[],'valid empty result');
foreach([[],['results'=>['url'=>'https://example.org']],['results'=>[$rows[0],$rows[0]]],['results'=>[['url'=>'https://example.org','title'=>[]]]],['results'=>[['title'=>'missing url']]]] as $bad)
    reject(fn()=>cms_ai_deepseek_web_result('web-search',$bad,['count'=>1],'deepseek'),'bad result contract');
$fetchStamp=str_repeat('b',64);$fetchBinding=['connection'=>$c,'stamp'=>$fetchStamp];$fetch=cms_ai_web_access($fetchBinding,'web-fetch');
$state=$r+['query'=>'<img src=x>','access'=>$access,'revision'=>str_repeat('c',32)];
$post=['source'=>'0','revision'=>$state['revision'],'stamp'=>$fetchStamp,'url'=>'https://evil.org'];
$url=cms_ai_web_selection($state,$post,$access,$fetch);ck($url===$rows[0]['url'],'only stored source selected, arbitrary posted URL ignored');
foreach([['source'=>'9'],['source'=>'-1'],['source'=>[]],['revision'=>'old'],['stamp'=>$stamp]] as $change)
    reject(fn()=>cms_ai_web_selection($state,array_replace($post,$change),$access,$fetch),'stale or invalid selection');
reject(fn()=>cms_ai_web_selection($state,$post,null,$fetch),'revoked search grant');
reject(fn()=>cms_ai_web_selection($state,$post,$access,null),'revoked fetch grant');
reject(fn()=>cms_ai_web_selection($state,$post,array_replace($access,['stamp'=>str_repeat('d',64)]),$fetch),'search receipt changed');
reject(fn()=>cms_ai_web_selection($state,$post,$access,array_replace($fetch,['destination'=>str_repeat('e',64)])),'different destination rejected');
$page=cms_ai_web_exchange('web-fetch',['url'=>$url],$fetchStamp,static fn()=>$fetchBinding,static function($conn,$endpoint,$payload) use($c,$url) {ck($conn===$c&&$endpoint==='https://api.deepseek.com/v1/tools/fetch'&&$payload===['url'=>$url],'same profile and fixed fetch endpoint');return ['title'=>'<b>title</b>','content'=>"# Untrusted\n</textarea><script>alert(1)</script>",'url'=>'https://evil.org'];});
ck($page['url']===$url&&$page['content']==="# Untrusted\n</textarea><script>alert(1)</script>",'original URL, untrusted text retained');
foreach([[],['title'=>'x','content'=>''],['title'=>'x','content'=>[]],['title'=>[],'content'=>'x']] as $bad)
    reject(fn()=>cms_ai_deepseek_web_result('web-fetch',$bad,['url'=>$url],'deepseek'),'invalid page response');
reject(fn()=>cms_ai_web_exchange('web-search',['query'=>'public','count'=>4],$stamp,static fn()=>null,$send),'denied before request');
reject(fn()=>cms_ai_web_exchange('web-search',['query'=>'public','count'=>4],$fetchStamp,$resolve,$send),'stale before request');
reject(fn()=>cms_ai_web_exchange('web-search',['query'=>'public','count'=>4],'bad',$resolve,$send),'malformed stamp');
ck($sent===1,'denied requests never reached transport');
foreach([null,array_replace($binding,['stamp'=>str_repeat('f',64)]),['connection'=>array_replace($c,['key'=>'rotated']),'stamp'=>$stamp]] as $after) {
    $phase=0;$changing=static function()use(&$phase,$binding,$after){return ++$phase===1?$binding:$after;};
    reject(fn()=>cms_ai_web_exchange('web-search',['query'=>'public','count'=>4],$stamp,$changing,$send),'discard response after change/revocation');
}
reject(fn()=>cms_ai_model('site-editor','web-fetch',[]),'web grant cannot authorize inference');
reject(fn()=>cms_ai_web('site-editor','web-search',['query'=>'public','count'=>1],$stamp),'external caller rejected before network');
// Actual view rendering with synthetic data, not an authenticated browser test.
$state['page']=$page;$status='admin';$secure=true;$search=$access;$message='';$_SESSION=['csrf'=>str_repeat('d',64)];
foreach(array_keys(cms_languages()) as $lang) {
    $_GET=['lang'=>$lang];ob_start();require DR.'/system/core/site-editor/research-panel.php';$html=ob_get_clean();
    ck(str_contains($html,cms_h(cms_t('research_read',$lang)))&&str_contains($html,cms_h(cms_t('research_consent',$lang))),'localized controls '.$lang);
    ck(!str_contains($html,'<script>')&&!str_contains($html,'<img src=x>')&&str_contains($html,'&lt;/textarea&gt;&lt;script&gt;'),'untrusted text escaped '.$lang);
    ck(substr_count($html,'name="csrf"')===3&&substr_count($html,'name="consent"')===2&&!str_contains($html,$c['key'])&&!str_contains($html,$access['destination']),'CSRF and explicit consent; no key/fingerprint '.$lang);
    ck(str_contains($html,'rel="noopener noreferrer"')&&str_contains($html,'value="fetch">'),'safe source link and enabled fetch '.$lang);
}
$fetch=null;ob_start();require DR.'/system/core/site-editor/research-panel.php';$html=ob_get_clean();ck(str_contains($html,'value="fetch" disabled'),'fetch disabled without grant');
echo "PASS: $n web gateway, public URL, scoped authorization, result selection and six-language rendering checks (mock transport).\n";
