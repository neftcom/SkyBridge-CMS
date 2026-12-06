<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/sitemap/providers.php';
$n=0;function smp_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function smp_fixture(array $responses,array &$calls): Closure {
    return static function($url,$method,$headers,$body)use(&$responses,&$calls) {
        $calls[]=[$url,$method,$headers,$body];
        if (!$responses) throw new LogicException('Unexpected network request.');
        [$status,$payload]=$responses[0];array_shift($responses);
        return ['http'=>$status,'ok'=>true,'body'=>$payload===null?'':json_encode($payload,JSON_THROW_ON_ERROR)];
    };
}
$o='https://example.test';$map=$o.'/sitemap.xml';
$g=['client_id'=>'client','client_secret'=>'secret','refresh_token'=>'refresh'];
$y=['access_token'=>'secret-y'];$b=['api_key'=>'secret-b'];
foreach(['google','yandex','bing'] as $p) smp_check(mod_sitemap__property($p,$o)===$o.'/','default exact origin');
smp_check(mod_sitemap__property('google','https://sub.example.test','sc-domain:example.test')==='sc-domain:example.test','domain property covers host');
foreach(['https://evil.test/','sc-domain:ample.test','https://example.test/a','sc-domain:evil.test'] as $v) {
    try {mod_sitemap__property('google',$o,$v);throw new LogicException('foreign property accepted');}
    catch(InvalidArgumentException $e) {smp_check(true,'foreign property rejected');}
}
$c=[];$r=mod_sitemap__execute('google',$o,'',$g,'submit',smp_fixture([[200,['access_token'=>'secret-access']],[204,null]],$c));
smp_check($r['state']==='accepted'&&count($c)===2&&$c[1][1]==='PUT','Google submit');
smp_check($c[0][0]==='https://oauth2.googleapis.com/token'&&str_contains($c[0][3],'grant_type=refresh_token')&&$c[1][0]==='https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode($o.'/').'/sitemaps/'.rawurlencode($map),'Google fixed endpoints');
smp_check(in_array('Authorization: Bearer secret-access',$c[1][2],true)&&$c[1][3]===null,'Google header');
$c=[];$r=mod_sitemap__execute('google',$o,'',$g,'monitor',smp_fixture([[200,['access_token'=>'secret-access']],[200,['path'=>$map,'contents'=>[['type'=>'web','submitted'=>'17','indexed'=>'99']],'errors'=>'2','warnings'=>'3','isPending'=>false,'lastDownloaded'=>'2026-12-05T12:00:00Z']]],$c));
smp_check($r['state']==='observed'&&$r['discovered']===17&&$r['errors']===2&&$r['warnings']===3&&$r['site_indexed']===null&&$r['pending']===false,'Google deprecated index count ignored');
smp_check($r['downloaded_at']==='2026-12-05T12:00:00+00:00'&&!str_contains(json_encode($r),'secret'),'Google normalized evidence');
$c=[];$r=mod_sitemap__execute('google',$o,'',$g,'monitor',smp_fixture([[400,['error'=>'invalid_grant']]],$c));smp_check($r['state']==='authorization'&&count($c)===1,'refresh revoked');
$c=[];$r=mod_sitemap__execute('google',$o,'',$g,'submit',smp_fixture([[200,['access_token'=>'ok']],[503,null]],$c));smp_check($r['state']==='unknown','ambiguous submit');
$c=[];$r=mod_sitemap__execute('google',$o,'',$g,'submit',smp_fixture([[200,['access_token'=>'ok']],[408,null]],$c));smp_check($r['state']==='unknown','HTTP request timeout is not confirmed rejection');
$c=[];$r=mod_sitemap__execute('bing',$o,'',$b,'monitor',smp_fixture([[408,null]],$c));smp_check($r['state']==='unavailable','timed-out read is unavailable');
foreach(['2026-02-30T12:00:00Z','2026-12-05T24:00:00Z','2026-12-05T12:00:00+2460','2026-12-05T12:00:60Z'] as $date)
    smp_check(mod_sitemap__date($date)===null,'invalid provider date not normalized');
smp_check(mod_sitemap__date('2024-02-29T12:00:00Z')==='2024-02-29T12:00:00+00:00','valid leap date retained');
$c=[];$r=mod_sitemap__execute('yandex',$o,'',$y,'submit',smp_fixture([[200,['user_id'=>123]],[201,['sitemap_id'=>'1']]],$c));
smp_check($r['state']==='accepted'&&$c[1][0]==='https://api.webmaster.yandex.net/v4/user/123/hosts/https%3Aexample.test%3A443/user-added-sitemaps'&&json_decode($c[1][3],true)===['url'=>$map],'Yandex submit');
$c=[];$r=mod_sitemap__execute('yandex',$o,'',$y,'submit',smp_fixture([[200,['user_id'=>123]],[409,['error_code'=>'SITEMAP_ALREADY_ADDED']]],$c));smp_check($r['state']==='accepted','Yandex already added');
$c=[];$r=mod_sitemap__execute('yandex',$o,'',$y,'monitor',smp_fixture([[200,['user_id'=>123]],[200,['searchable_pages_count'=>23,'excluded_pages_count'=>4]],[200,['sitemaps'=>[['sitemap_url'=>$map,'urls_count'=>15,'errors_count'=>0,'children_count'=>2,'last_access_date'=>'2026-12-05T12:00:00,000+0300']]]]],$c));
smp_check($r['state']==='observed'&&$r['discovered']===15&&$r['site_indexed']===23&&$r['site_excluded']===4&&$r['downloaded_at']==='2026-12-05T09:00:00+00:00','Yandex separates site index from map');
$rows=[];for($i=0;$i<100;$i++)$rows[]=['sitemap_id'=>(string)$i,'sitemap_url'=>$o.'/other'.$i.'.xml'];
$c=[];$r=mod_sitemap__execute('yandex',$o,'',$y,'monitor',smp_fixture([[200,['user_id'=>123]],[200,[]],[200,['sitemaps'=>$rows]],[200,['sitemaps'=>[['sitemap_url'=>$map,'urls_count'=>3]]]]],$c));
smp_check($r['discovered']===3&&str_contains($c[3][0],'from=99'),'Yandex pagination');
$c=[];$r=mod_sitemap__execute('bing',$o,'',$b,'submit',smp_fixture([[200,['d'=>null]]],$c));
smp_check($r['state']==='accepted'&&str_starts_with($c[0][0],'https://ssl.bing.com/webmaster/api.svc/json/SubmitFeed?')&&json_decode($c[0][3],true)===['siteUrl'=>$o.'/','feedUrl'=>$map],'Bing REST submit');
$c=[];$r=mod_sitemap__execute('bing',$o,'',$b,'monitor',smp_fixture([[200,['d'=>[['Url'=>$map,'UrlCount'=>12,'Status'=>'Success','LastCrawled'=>'/Date(1000000000+0000)/']]]]],$c));
smp_check($r['state']==='observed'&&$r['discovered']===12&&$r['processing']==='success'&&$r['site_indexed']===null,'Bing REST monitor');
smp_check($r['downloaded_at']==='1970-01-12T13:46:40+00:00'&&!str_contains(json_encode($r),'secret'),'Bing date and no credentials');
$c=[];$r=mod_sitemap__execute('bing',$o,'',$b,'monitor',smp_fixture([[200,['d'=>[]]]],$c));smp_check($r['state']==='not_found'&&$r['discovered']===null,'absence is not zero');
$c=[];$r=mod_sitemap__execute('bing',$o,'',$b,'submit',smp_fixture([[200,['unexpected'=>'secret']]],$c));smp_check($r['state']==='unknown','unexpected successful HTTP is not submission proof');
$c=[];$r=mod_sitemap__execute('bing',$o,'',$b,'monitor',smp_fixture([[429,null]],$c));smp_check($r['state']==='quota','quota distinguished');
$c=[];$r=mod_sitemap__execute('bing',$o,'',$b,'submit',static fn()=>throw new RuntimeException('secret'));smp_check($r['state']==='unknown'&&!str_contains(json_encode($r),'secret'),'transport exception redacted');
smp_check(mod_sitemap__count('9223372036854775808')===null&&mod_sitemap__count(-1)===null&&mod_sitemap__count('0')===0,'safe count conversion');

$url=$o.'/page?a=1';
$c=[];$r=mod_sitemap__execute('google',$o,'',$g,'inspect',smp_fixture([[200,['access_token'=>'secret-access']],[200,['inspectionResult'=>['indexStatusResult'=>[
    'verdict'=>'PASS','lastCrawlTime'=>'2026-12-05T12:00:00Z','robotsTxtState'=>'ALLOWED','pageFetchState'=>'SUCCESSFUL','coverageState'=>'secret-free-text']]]]],$c),$url);
smp_check($r['state']==='observed'&&$r['index_status']==='indexed'&&$r['crawl_at']==='2026-12-05T12:00:00+00:00'&&!str_contains(json_encode($r),'secret'),'Google index observation and no raw data');
smp_check($c[1][0]==='https://searchconsole.googleapis.com/v1/urlInspection/index:inspect'&&$c[1][1]==='POST'&&json_decode($c[1][3],true)['inspectionUrl']===$url,'Google URL is a body argument');
$c=[];$r=mod_sitemap__execute('yandex',$o,'',$y,'inspect',smp_fixture([[200,['user_id'=>123]],[200,['urls'=>[['url'=>$url,'search_status'=>['searchable'=>false,'excluded_url_status'=>'NO_INDEX'],'indexing_status'=>['http_code'=>200,'access_date'=>'2026-12-05T12:00:00+0300']]]]]],$c),$url);
smp_check($r['index_status']==='excluded'&&$r['reason']==='NO_INDEX'&&$r['page_http']===200&&str_ends_with($c[1][0],'/important-urls'),'Yandex selected page observation');
$c=[];$r=mod_sitemap__execute('yandex',$o,'',$y,'inspect',smp_fixture([[200,['user_id'=>123]],[200,['urls'=>[]]]],$c),$url);
smp_check($r['state']==='not_found'&&$r['index_status']==='unknown','Yandex absence is not non-indexing');
$c=[];$r=mod_sitemap__execute('bing',$o,'',$b,'inspect',smp_fixture([[200,['d'=>['Url'=>$url,'IsPage'=>true,'HttpStatus'=>200,'LastCrawledDate'=>'/Date(1000000000+0000)/']]]],$c),$url);
smp_check($r['state']==='observed'&&$r['index_status']==='unknown'&&$r['page_http']===200&&str_contains($c[0][0],'GetUrlInfo?'),'Bing crawl evidence is not indexing proof');
foreach(['https://evil.test/page',$o.'/page#fragment',$o.'/bad path',$o.'/\\bad'] as $bad) {
    try {mod_sitemap__execute('google',$o,'',$g,'inspect',static fn()=>throw new LogicException('unexpected I/O'),$bad);throw new LogicException('Invalid URL accepted');}
    catch(InvalidArgumentException $e){smp_check(true,'unsafe URL rejected before I/O');}
}
$key=str_repeat('a',32);
foreach([[200,'accepted'],[202,'accepted'],[400,'rejected'],[403,'authorization'],[408,'unknown'],[429,'quota'],[503,'unknown']] as [$code,$expected]) {
    $calls=[];$r=mod_sitemap__execute('indexnow',$o,'',['key'=>$key],'notify',smp_fixture([[$code,null]],$calls),$url);
    smp_check($r['state']===$expected&&$r['index_status']===null,'IndexNow acceptance does not prove indexing');
    $parts=parse_url($calls[0][0]);parse_str($parts['query'],$query);
    smp_check($parts['host']==='api.indexnow.org'&&$parts['path']==='/indexnow'&&$calls[0][1]==='GET'&&$query===['url'=>$url,'key'=>$key,'keyLocation'=>$o.'/'.$key.'.txt'],'fixed endpoint and exact key location');
}
foreach(['monitor','inspect','submit'] as $action) {
    try {mod_sitemap__execute('indexnow',$o,'',['key'=>$key],$action,static fn()=>throw new LogicException('unexpected I/O'),$action==='inspect'?$url:'');throw new LogicException('Invalid action accepted');}
    catch(InvalidArgumentException $e) {smp_check(true,'unsupported IndexNow action rejected');}
}
echo "PASS: $n sitemap provider protocol and observation checks.\n";
