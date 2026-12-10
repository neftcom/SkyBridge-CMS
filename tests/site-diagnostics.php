<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);$tmp=sys_get_temp_dir().'/cms-site-diag-'.bin2hex(random_bytes(8));
define('DR',$tmp.'/site');mkdir(DR.'/data',0700,true);
register_shutdown_function(static function() use($tmp) {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir($tmp);
});
require $source.'/system/core/diagnostics/crawl.php';
require $source.'/modules/site-diagnostics/report.php';
require_once $source.'/system/core/diagnostics/browser.php';
require_once $source.'/system/core/diagnostics/browser-worker.php';
require $source.'/system/core/module-admin-download.php';
require $source.'/system/core/scheduler-system.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|RuntimeException|DomainException|JsonException $e){ck(true,'rejected');return;}throw new LogicException('Expected rejection');}
$o='https://example.test';$a=$o.'/news/a';$b=$o.'/news/b';$bad=$o.'/missing';$ext='https://outside.test/link';
ck(cms_diag_url('../b#anchor',$a)===$o.'/b','relative path resolution');
ck(cms_diag_url('//EXAMPLE.TEST/news/a',$a)===$a,'canonical host');
foreach(['http://example.test/a','https://user:password@example.test/a','https://127.0.0.1/a','https://localhost/a','https://example.test:444/a','/data/config.dat','/system/core.php','/modules/a/x','/vid/modules.php','/a/%252e%252e','/a/%2f','/a/%00','/a\\b','javascript:alert(1)','mailto:someone@example.test','/x?secret=1'] as $url) ck(cms_diag_url($url,$a)===null,'unsafe target '.$url);
ck(cms_diag_crawl_target('/a?secret=1',$a,[],true)===null,'unregistered query omitted');
ck(cms_diag_crawl_target('/a?lang=de',$a,[$o.'/a?lang=de'=>true],false)===$o.'/a?lang=de','known public query');
ck(cms_diag_crawl_target($ext,$a,[],false)===null&&cms_diag_crawl_target($ext,$a,[],true)===$ext,'external opt in');
ck(cms_diag_crawl_in_scope($a,'/news')&&!cms_diag_crawl_in_scope($o.'/newspaper','/news'),'path boundary');
ck(cms_diag_crawl_scope('/news/')==='/news','scope normalized');reject(fn()=>cms_diag_crawl_scope('/vid'));
$reply=static fn(int $http=200,array $extra=[])=>$extra+['ok'=>true,'errno'=>0,'http'=>$http,'headers'=>[],'bytes'=>0,'body'=>'','type'=>'text/html','redirect'=>''];
$calls=[];$mock=static function($url,$method,$budget)use(&$calls,$reply,$a,$b):array {$calls[]=[$url,$method];ck($budget>0&&$budget<=8000,'request budget');return $url===$a?$reply(301,['redirect'=>$b]):$reply(200,['headers'=>['content-length'=>'42','content-security-policy'=>"require-trusted-types-for 'script'",'x-robots-tag'=>'noindex'],'bytes'=>7,'body'=>'example']);};
$r=cms_diag_http_probe($a,'GET',[$a=>true,$b=>true],$mock);
ck($r['status']==='ok'&&$r['redirects']===[301]&&$r['final_url']===$b&&$r['headers']['trusted_types_declared']&&$r['headers']['robots_noindex']&&$r['declared_bytes']===42,'HTTP header and redirect observations');
ck($calls===[[$a,'GET'],[$b,'GET']],'exact catalogued redirect only');$calls=[];
$r=cms_diag_http_probe($a,'GET',[$a=>true],$mock);ck($r['reason']==='redirect-unverified'&&count($calls)===1,'unknown GET redirect not fetched');
$r=cms_diag_http_probe($a,'HEAD',[],static fn()=>$reply(301,['redirect'=>$a]));ck($r['status']==='error'&&$r['reason']==='redirect-loop','redirect loop');
$r=cms_diag_http_probe($a,'HEAD',[],static fn()=>$reply(301,['redirect'=>$ext]));ck($r['reason']==='redirect-unverified','foreign redirect not followed');
foreach([404=>'error',410=>'error',503=>'error',403=>'unavailable',429=>'unavailable',405=>'unavailable',501=>'unavailable',0=>'unavailable'] as $code=>$expected) ck(cms_diag_http_probe($a,'HEAD',[],static fn()=>$reply($code))['status']===$expected,'HTTP '.$code);
ck(cms_diag_http_probe($a,'GET',[],static fn()=>$reply(0,['ok'=>false,'errno'=>60]))['reason']==='tls','TLS failure');
ck(cms_diag_http_probe($a,'GET',[],static fn()=>$reply(0,['ok'=>false,'errno'=>28]))['reason']==='timeout','timeout');
ck(cms_diag_http_probe($a,'GET',[],static fn()=>$reply(200,['ok'=>false,'errno'=>23,'oversize'=>true]))['reason']==='response-budget','response budget not success');
ck(cms_diag_http_probe($a,'GET',[],static fn()=>throw new RuntimeException('fixture secret'))['reason']==='transport','transport failure redacted');
$image=cms_diag_document_facts(cms_diag_http_probe($o.'/image.png','HEAD',[],static fn()=>$reply(200,['type'=>'image/png','headers'=>['content-length'=>'2048']])), 'image',[],false);
ck($image['document']===['image_mime'=>true,'declared_size_bytes'=>2048]&&$image['bytes']===null,'image declared size is not measured transfer');
$notImage=cms_diag_document_facts(cms_diag_http_probe($o.'/image.png','HEAD',[],static fn()=>$reply(200,['type'=>'text/html'])), 'image',[],false);
ck($notImage['status']==='warning'&&$notImage['reason']==='image-type-mismatch','image MIME mismatch');
$r=cms_diag_document_facts(cms_diag_http_probe($o.'/robots.txt','GET',[],static fn()=>$reply(200,['type'=>'text/plain','body'=>"User-agent: *\nDisallow: /\nSitemap: https://example.test/sitemap.xml\n"])), 'robots',[],false);
ck($r['document']['sitemap_directives']===1&&$r['document']['blanket_disallow_candidate']&&$r['status']==='warning'&&!isset($r['body']),'robots evidence only');
ck(cms_diag_srcset('/a.png 1x, /b.png 2x, data:image/png;base64,abc 3x')['urls']===['/a.png','/b.png','data:image/png;base64,abc'],'srcset URL token parsing');
ck(cms_diag_srcset('/bad.png 0x, /also.png 2w 3x')['invalid']===2,'invalid descriptors not fetched');
$html='<html><head><title>Fixture title</title><meta name="description" content="Description"><link rel="canonical" href="'.$a.'"><script type="application/ld+json">{"@type":"WebPage"}</script></head><body><h1>Heading</h1><a href="'.$bad.'">Link</a><img src="/image.png" srcset="/large.png 2x"><script src="/site.js"></script><link rel="stylesheet" href="/site.css"><a href="https://outside.test/a">External</a><a href="?token=SECRET">Skip</a></body></html>';
$r=cms_diag_document_facts(cms_diag_http_probe($a,'GET',[],static fn()=>$reply(200,['body'=>$html])), 'page',[],false);
if (class_exists('DOMDocument')) {
    ck($r['html']['title_count']===1&&$r['html']['canonical_matches']&&$r['html']['missing_alt']===1&&$r['html']['jsonld_invalid']===0,'real DOM HTML facts');
    ck(isset($r['html']['links'][$bad])&&!isset($r['html']['links'][$ext])&&$r['html']['skipped_reasons']['unknown_query']===1,'safe discovered targets');
    ck(isset($r['html']['assets'][$o.'/site.js'],$r['html']['assets'][$o.'/site.css'])&&isset($r['html']['links'][$o.'/image.png'])&&isset($r['html']['links'][$o.'/large.png'])&&$r['html']['responsive_source_candidates']===1&&$r['html']['responsive_sources_unverified']===0&&$r['html']['images_without_dimensions']===1,'embedded resource evidence');
    $xml='<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>'.$a.'</loc></url></urlset>';
    $xmlResult=cms_diag_document_facts(cms_diag_http_probe($o.'/sitemap.xml','GET',[],static fn()=>$reply(200,['body'=>$xml,'type'=>'application/xml'])),'sitemap',[],false);
    ck($xmlResult['document']['xml']===true&&$xmlResult['document']['entries']===1,'real XML parser');
} else ck($r['status']==='unavailable'&&$r['reason']==='html-parser-unavailable','missing parser not a healthy check');
ck(!str_contains(json_encode($r),'SECRET'),'no raw body or unknown query saved');
// Exercise the exact production step on a durable, already validated plan.
// The same catalogue includes dynamic module resources with exact query
// selectors. Stream the accepted rows and keep only exact known URLs.
$lock=cms_diag_lock();
$planDir=cms_diag_crawl_work(str_repeat('d',32));mkdir($planDir,0700);
$dynamic=$o.'/news/library?tlw_77=1&tle_77=2&tls_77=3';
$visited=0;
$rows=(static function()use($a,$dynamic,$o,&$visited): iterable {
    foreach([$a,$dynamic,$dynamic,$o.'/robots.txt',$o.'/sitemap.xml',$o.'/elsewhere','https://outside.test/news/a',$o.'/vid/private.php'] as $url) {
        ++$visited;yield ['url'=>$url];
    }
})();
$meta=cms_diag_crawl_catalogue_plan($planDir,$rows,$o,'/news',true);
ck($visited===8&&$meta===['page_total'=>4,'omitted'=>2,'catalog_pages'=>2],'streamed authoritative catalogue, scope, dedup and system documents');
ck(cms_diag_crawl_known($planDir,$dynamic)&&!cms_diag_crawl_known($planDir,$dynamic.'&token=private'),'exact dynamic resource, no arbitrary query');
[$first,$offset]=cms_diag_crawl_read_plan($planDir,'pages',0);
[$second,$offset]=cms_diag_crawl_read_plan($planDir,'pages',$offset);
ck($first===['url'=>$a,'kind'=>'page']&&$second===['url'=>$dynamic,'kind'=>'page'],'plan retains canonical resource order');
cms_diag_crawl_work_remove($planDir);
$p=cms_diag_crawl_profile($o);ck($p['interval']===0&&$p['run']===null&&!$p['alerts'],'opt-in default');
$p['revision']=str_repeat('a',32);$run=str_repeat('b',32);$dir=cms_diag_crawl_work($run);mkdir($dir,0700);
$items=[['url'=>$a,'kind'=>'page'],['url'=>$b,'kind'=>'page']];
foreach($items as $item) sps_storage_atomic($dir.'/known-'.hash('sha256',$item['url']),$item['url']);
ck(cms_diag_crawl_write_plan($dir,'pages',$items)===2,'immutable page plan');
[$first,$next]=cms_diag_crawl_read_plan($dir,'pages',0);ck($first===$items[0]&&cms_diag_crawl_read_plan($dir,'pages',$next)[0]===$items[1],'byte cursor');
$p['run']=['id'=>$run,'phase'=>'pages','paused'=>false,'outcome'=>'complete','started'=>time(),'touched'=>time(),'offset'=>0,'page_done'=>0,'link_total'=>0,'link_done'=>0,'snapshot'=>null,'stamp'=>str_repeat('c',64),'page_total'=>2,'catalog_pages'=>2,'omitted'=>0];
cms_diag_crawl_save($p);ck(cms_diag_crawl_profile($o)===$p&&cms_diag_crawl_due($p,time()),'durable checkpoint');
// Synthetic HTML facts represent the persisted result of a completed probe;
// this exercises the recovery, dedup and aggregation even without ext-dom.
$hash=['length'=>5,'hash'=>hash('sha256','same')];
foreach([$a,$b] as $i=>$url) sps_storage_json_write(cms_diag_crawl_result_path($dir,'pages',$i),['url'=>$url,'kind'=>'page','status'=>'ok','http'=>200,'reason'=>'response','checked_at'=>time(),'elapsed_ms'=>1,'html'=>['title'=>$hash,'description'=>$hash,'body'=>$hash,'skipped_links'=>0,'links'=>[$bad=>false,$b=>false]],'document'=>null]);
$never=static fn()=>throw new LogicException('Saved probe replayed');
ck(cms_diag_crawl_step($p,false,$never)['result']['pages']===1,'resume saved first evidence without I/O');
$p=cms_diag_crawl_profile($o);ck(cms_diag_crawl_step($p,false,$never)['result']['pages']===2,'resume saved second evidence');
$p=cms_diag_crawl_profile($o);$sent=0;$probe=static function($url,$method,$budget) use(&$sent,$bad,$reply):array {++$sent;ck($url===$bad&&$method==='HEAD','deduplicated target HEAD');return $reply(404);};
$r=cms_diag_crawl_step($p,false,$probe);ck($r['result']['links']===1&&$sent===1,'phase transition and link measurement');
$p=cms_diag_crawl_profile($o);ck($p['run']['link_total']===1,'known pages not fetched again');
$fact=cms_diag_crawl_report($p);$v=$fact['value'];ck($fact['status']==='error'&&$v['coverage']['complete']&&count($v['broken_links'])===2,'broken relations and exact coverage');
ck(count($v['duplicates']['title'])===1&&count($v['duplicates']['description'])===1&&count($v['duplicates']['body'])===1,'duplicate fingerprints');
ck(isset($v['resources'])&&$v['resources']['targets']===0,'resource summary included');
ck(!isset($v['pages'][0]['html']['links'])&&$v['browser']['status']==='unavailable','no copied success links or fake browser metrics');
// Simulate failure after immutable publish but before clearing the checkpoint.
$id=cms_diag_next_id(time(),null);$p['run']['snapshot']=$id;$p['run']['phase']='finish';cms_diag_crawl_save($p);
$snapshot=['schema'=>1,'checked_at'=>time(),'scope'=>'cli','facts'=>['site_crawl'=>$fact],'ai_status'=>'disabled','ai_summary'=>null];cms_diag_publish_snapshot($id,$snapshot);
$p['alerts']=true;
$notices=[];$notify=static function(string $message,string $color)use(&$notices):bool {$notices[]=[$message,$color];return true;};
cms_diag_crawl_notify($p,$id,$snapshot,$notify);ck(count($notices)===1&&$notices[0][1]==='r'&&!str_contains($notices[0][0],'/missing'),'redacted diagnostic alert');
$same=array_replace($p,['last_snapshot'=>$id]);cms_diag_crawl_notify($same,$id,$snapshot,$notify);ck(count($notices)===1,'unchanged issues suppressed');
$off=array_replace($p,['alerts'=>false]);cms_diag_crawl_notify($off,$id,$snapshot,$notify);ck(count($notices)===1,'alerts disabled');
reject(fn()=>cms_diag_crawl_notify($p,$id,$snapshot,static fn()=>false));
$p['alerts']=false;
$p=cms_diag_crawl_finish($p);ck($p['run']===null&&$p['last_snapshot']===$id&&!is_dir($dir)&&cms_diag_history_ids()===[$id],'finish recovery does not duplicate report');
ck(cms_diag_latest_monitor_id()===null&&cms_diag_history_ids('crawl')===[$id],'monitor and crawl history separated');
reject(fn()=>cms_diag_publish_snapshot($id,$snapshot));
ck(mod_site_diagnostics_history($o,'crawl')===[$id]&&mod_site_diagnostics_history('https://other.test','crawl')===[]&&mod_site_diagnostics_history($o,'monitor')===[],'crawl history scoped to origin and type');
ck(!cms_diag_crawl_due($p,time()),'automatic scans disabled');$p['interval']=60;$p['last_finished']=time()-3600;ck(cms_diag_crawl_due($p,time()),'periodic scan due');
fclose($lock);
$public=cms_diag_crawl_public($v+['raw'=>'PRIVATE']);ck(!str_contains(json_encode($public),'example.test')&&!str_contains(json_encode($public),'PRIVATE')&&$public['broken_links']===2,'allowlisted crawl analysis');
$messages=cms_diag_ai_messages(['site_crawl'=>$fact],'cli');ck(!str_contains($messages[1]['content'],'example.test')&&str_contains($messages[1]['content'],'site_crawl'),'crawl AI uses redacted common payload');
$lhr=['requestedUrl'=>$a,'finalDisplayedUrl'=>$a,'lighthouseVersion'=>'13.0.0','configSettings'=>['formFactor'=>'mobile'],'fetchTime'=>gmdate('Y-m-d\\TH:i:s\\Z'),
    'audits'=>['largest-contentful-paint'=>['numericUnit'=>'millisecond','numericValue'=>1234,'scoreDisplayMode'=>'numeric'],'cumulative-layout-shift'=>['numericUnit'=>'unitless','numericValue'=>0.02,'scoreDisplayMode'=>'numeric'],'total-blocking-time'=>['numericUnit'=>'millisecond','numericValue'=>12,'scoreDisplayMode'=>'numeric'],'unused-javascript'=>['scoreDisplayMode'=>'numeric','score'=>0.42,'description'=>'PRIVATE untrusted source'], 'ignored'=>['raw'=>'PRIVATE']], 'categories'=>['performance'=>['score'=>0.91]]];
$psi=['lighthouseResult'=>$lhr,'loadingExperience'=>['id'=>$a,'metrics'=>['CUMULATIVE_LAYOUT_SHIFT_SCORE'=>['percentile'=>12],'INTERACTION_TO_NEXT_PAINT'=>['percentile'=>220],'LARGEST_CONTENTFUL_PAINT_MS'=>['percentile'=>3100]]],'originLoadingExperience'=>['id'=>'https://other.test','metrics'=>['INTERACTION_TO_NEXT_PAINT'=>['percentile'=>1]]]];
$browserId=cms_diag_browser_import($id,$psi);
$browserSnapshot=cms_diag_snapshot($browserId);$browserValue=$browserSnapshot['facts']['site_browser']['value'];
ck($browserId!==$id&&cms_diag_browser_import($id,$psi)===$browserId&&cms_diag_history_ids('browser')===[$browserId],'immutable deduplicated browser import');
ck($browserValue['field_url']['metrics']['cls']===0.12&&$browserValue['field_origin']===null&&!isset($browserValue['lab']['inp_ms'])&&!str_contains(json_encode($browserValue),'PRIVATE'),'separate lab, field, origin, redacted data');
ck(cms_diag_latest_monitor_id()===null&&cms_diag_history_ids('crawl')===[$id]&&mod_site_diagnostics_history('https://other.test')===[],'browser history scoped and not monitor');
reject(fn()=>cms_diag_browser_import($id,array_replace($lhr,['requestedUrl'=>$o.'/not-crawled'])));
reject(fn()=>cms_diag_browser_import($id,array_replace($lhr,['finalDisplayedUrl'=>'https://other.test/'])));
reject(fn()=>cms_diag_browser_import($id,array_replace($lhr,['runtimeError'=>['code'=>'failure']])));
ck($browserValue['audits']['unused-javascript']===['state'=>'warning','score'=>0.42]&&!str_contains(json_encode($browserValue),'PRIVATE'),'typed audit with no raw prose');
$targets=iterator_to_array(cms_diag_psi_targets($v,'both'),false);
ck(count($targets)===4&&$targets[0]===['url'=>$a,'device'=>'mobile'],'automatic browser targets');
ck(str_starts_with(cms_diag_psi_endpoint($a,'mobile'),'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?'),'fixed PSI endpoint');
reject(fn()=>cms_diag_psi_endpoint($a.'?token=x','mobile'));
$auto=cms_diag_psi_measure($id,$v,$targets[0],static fn()=>$psi);
ck($auto['value']['source']==='pagespeed-api'&&$auto['value']['lab']['lcp_ms']===1234.0,'automated PSI typed observation');
$failed=cms_diag_psi_measure($id,$v,$targets[1],static fn()=>$psi);
ck($failed['status']==='unavailable'&&$failed['value']['reason']==='provider-unavailable','wrong strategy rejected');
$p=cms_diag_crawl_profile($o);$p['browser_mode']='both';$p['browser_job']=['snapshot'=>$id,'mode'=>'both','cursor'=>0,'total'=>4,'pending'=>null];cms_diag_crawl_save($p);
$step=cms_diag_psi_step($p,$v,static fn()=>$psi);$p=cms_diag_crawl_profile($o);ck($step['result']['attempted']===1&&$p['browser_job']['pending']===null,'browser checkpoint advances after publish');
$backoff=cms_diag_psi_step($p,$v,static fn()=>throw new CmsDiagPsiBackoff(120));$p=cms_diag_crawl_profile($o);ck($backoff['result']['outcome']==='browser-backoff'&&$p['browser_job']['cursor']===1&&$p['browser_job']['pending']===null&&$p['browser_job']['not_before']>=time()+110,'confirmed rate limit preserves cursor');
$p['browser_job']['pending']=str_repeat('f',32);cms_diag_crawl_save($p);
$step=cms_diag_psi_step($p,$v,static fn()=>throw new LogicException('interrupted request must not replay'));
ck($step['result']['attempted']===2&&cms_diag_crawl_profile($o)['browser_job']['pending']===null,'interrupted browser request recorded without replay');
$runtime=['schema'=>'cms.browser.runtime/1','url'=>$a,'final_url'=>$a,'device'=>'desktop','browser_version'=>'142.0.0','observed_at'=>gmdate('Y-m-d\\TH:i:s\\Z'),
    'runtime'=>['trusted_types'=>'blocked-string-sink','inline_script'=>'unavailable','webmcp'=>'api-absent','csp_enforced_violations'=>0,'csp_report_only_violations'=>0,'trusted_types_violations'=>0,'blocked_requests'=>2,'navigation_ttfb_ms'=>123,'secret'=>'PRIVATE']];
$redactedBrowser=cms_diag_browser_public($auto['value']);ck(!str_contains(json_encode($redactedBrowser),'example.test')&&isset($redactedBrowser['lab']['lcp_ms']),'browser AI redaction');
$runtimeId=cms_diag_browser_import($id,$runtime);$runtimeFact=cms_diag_snapshot($runtimeId)['facts']['site_browser'];
ck($runtimeFact['status']==='unavailable'&&$runtimeFact['value']['trusted_types']==='blocked-string-sink'&&$runtimeFact['value']['field_url']===null&&!str_contains(json_encode($runtimeFact),'PRIVATE'),'runtime evidence distinct from field and Lighthouse');
reject(fn()=>cms_diag_browser_import($id,array_replace($runtime,['final_url'=>'https://other.test/'])));
reject(fn()=>cms_diag_browser_import($id,array_replace($runtime,['runtime'=>array_replace($runtime['runtime'],['trusted_types'=>'invented'])])));
$emptyDirectives=array_fill_keys(cms_diag_browser_directive_keys(),0);
$directiveDetail=['enforce'=>array_replace($emptyDirectives,['script-src-attr'=>2,'require-trusted-types-for'=>1]),'report'=>array_replace($emptyDirectives,['img-src'=>4,'trusted-types'=>1,'other'=>1])];
$runtime2=$runtime;$runtime2['schema']='cms.browser.runtime/2';
$runtime2['runtime']=array_replace($runtime2['runtime'],['security_directives'=>$directiveDetail,
    'csp_enforced_violations'=>3,'csp_report_only_violations'=>6,'trusted_types_violations'=>2]);
$runtime2Id=cms_diag_browser_import($id,$runtime2);$runtime2Snapshot=cms_diag_snapshot($runtime2Id);
$runtime2Fact=$runtime2Snapshot['facts']['site_browser'];
ck($runtime2Fact['status']==='warning'&&$runtime2Fact['value']['security_directives']===$directiveDetail,'v2 typed ambient counts');
ck(!isset($runtimeFact['value']['security_directives'])&&cms_diag_browser_directive_rows($runtimeFact['value'])===null,'legacy report has no fabricated detail');
$projection2=cms_diag_browser_public($runtime2Fact['value']+['secret'=>'PRIVATE']);
ck($projection2['security_directives']===$directiveDetail&&!str_contains(json_encode($projection2),'PRIVATE')&&!str_contains(json_encode($projection2),'example.test'),'numeric-only AI projection');
ck(cms_diag_browser_directive_rows($runtime2Fact['value'])===['script-src-attr'=>['enforce'=>2,'report'=>0],'img-src'=>['enforce'=>0,'report'=>4],
    'require-trusted-types-for'=>['enforce'=>1,'report'=>0],'trusted-types'=>['enforce'=>0,'report'=>1],'other'=>['enforce'=>0,'report'=>1]],'nonzero directive table');
foreach(['missing','unknown','negative','string','mismatch','total','tt'] as $bad) {
    $candidate=$runtime2;$d=&$candidate['runtime']['security_directives'];
    switch($bad) {
        case 'missing':unset($d['enforce']['script-src']);break;
        case 'unknown':$d['report']['https://example.test/PRIVATE']=0;break;
        case 'negative':$d['enforce']['script-src']=-1;break;
        case 'string':$d['enforce']['script-src']='0';break;
        case 'mismatch':$d['enforce']['script-src']=1;break;
        case 'total':$candidate['runtime']['csp_enforced_violations']=PHP_INT_MAX;break;
        case 'tt':$candidate['runtime']['trusted_types_violations']=0;break;
    }
    unset($d);reject(fn()=>cms_diag_browser_import($id,$candidate));
}
$badProjection=$runtime2Fact['value'];$badProjection['security_directives']['report']['PRIVATE']=0;
ck(!isset(cms_diag_browser_public($badProjection)['security_directives']),'invalid stored detail not passed to AI');
$page=mod_site_diagnostics_rows($v,'all','page',1,1);ck($page['total']===2&&count($page['items'])===1&&$page['pages']===2&&count($page['refs'])===1&&str_starts_with($page['refs'][0],'p-'),'bounded report page with original snapshot reference');
$selected=mod_site_diagnostics_selection(['snapshot'=>cms_diag_export_model($id,$snapshot)],'all','page',1);ck($selected['selection']['returned']===2&&$selected['snapshot']['facts']['site_crawl']['value']['links']===[],'explicit filtered export');
$fixture=['snapshot'=>['facts'=>['site_crawl'=>['value'=>['pages'=>[['kind'=>'sitemap','status'=>'ok','url'=>$o.'/sitemap.xml']],'links'=>[['kind'=>'sitemap','status'=>'error','url'=>$o.'/sitemap.xml?part=2']],'broken_links'=>[],'unverified_links'=>[],'duplicates'=>[]]]]]];
$selected=mod_site_diagnostics_selection($fixture,'all','sitemap',1);
$groups=$selected['snapshot']['facts']['site_crawl']['value'];
ck($selected['selection']['references']===['p-0','l-0']&&count($groups['pages'])===1&&count($groups['links'])===1&&str_ends_with($groups['links'][0]['url'],'part=2'),'filtered export preserves original evidence group and references');
$clamped=mod_site_diagnostics_rows($v,'all','page',999,1);
ck($clamped['number']===2&&$clamped['total']===2&&$clamped['refs']===['p-1'],'out-of-range page uses exact final slice');
$empty=mod_site_diagnostics_rows($v,'error','robots',999,1);
ck($empty===['items'=>[],'refs'=>[],'number'=>1,'pages'=>1,'total'=>0],'empty filtered page');

$large=['pages'=>[],'links'=>[]];for($i=0;$i<50000;++$i) $large['pages'][]=['kind'=>'page','status'=>$i%2===0?'ok':'error','url'=>$o.'/page-'.$i];
$lastPage=mod_site_diagnostics_rows($large,'error','page',1000,25);ck($lastPage['total']===25000&&count($lastPage['items'])===25&&$lastPage['items'][24]['url']===$o.'/page-49999','large report selection');unset($large,$lastPage);
$catalog=cms_diag_browser_text_catalog();$translated=cms_diag_browser_translation_decode(json_encode($catalog,JSON_THROW_ON_ERROR));ck($translated===$catalog,'exact translation keys and plain text');
reject(fn()=>cms_diag_browser_translation_decode(json_encode($catalog+['unexpected'=>'untrusted'])));
reject(fn()=>cms_diag_browser_translation_decode(json_encode(array_replace($catalog,['metric.cls'=>'<script>bad</script>']))));
$msg=cms_diag_browser_translation_messages('ru');ck(!str_contains($msg[1]['content'],'PRIVATE')&&!str_contains($msg[1]['content'],'example.test')&&str_contains($msg[1]['content'],'metric.cls'),'translation only uses public fixed catalogue');
$projection=cms_diag_browser_translation_projection($browserValue,'en');ck($projection['state']==='source'&&isset($projection['text']['finding.unused-javascript'])&&!isset($projection['text']['finding.image-alt']),'only present audit labels exported');
$missing=cms_diag_browser_translation_read('ru');ck($missing['state']==='unavailable'&&$missing['text']===$catalog,'offline source fallback');
sps_storage_json_write(cms_diag_browser_translation_path('ru'),['schema'=>1,'language'=>'ru','text'=>$catalog]);
ck(cms_diag_browser_translation_read('ru')['state']==='ok'&&cms_diag_browser_translate('ru')['state']==='ok','cache hit needs no AI call');
// Exercise the real common journal receipt without creating another log.
require_once $source.'/system/classes/System.dat';require_once $source.'/system/core/runtime-utilities.php';
if(!is_dir(sps_data_path('logs'))) mkdir(sps_data_path('logs'),0700,true);
ck(System::notification('Site Diagnostics: fixture receipt','r',true)&&System::notification('Site Diagnostics: fixture receipt','r',true),'common journal retry');
ck(substr_count(file_get_contents(sps_data_path('logs/notifications.dat')),'Site Diagnostics: fixture receipt')===1,'single journal receipt');
$report=['schema'=>'cms.site-diagnostics.report','version'=>1,'origin'=>$o,'generated_at'=>time(),'snapshot'=>cms_diag_export_model($id,$snapshot),'kernel_snapshot'=>null,'current_source_page'=>['read_at'=>time(),'sources'=>[],'state'=>'unavailable']];
$csv=mod_site_diagnostics_download($report,'csv');$json=mod_site_diagnostics_download($report,'json');
ck(str_contains($csv['body'],'broken_links')&&str_contains($csv['body'],'no-browser-measurement')&&str_contains($csv['body'],'registered_sources'),'CSV includes coverage and unavailable evidence');
ck(json_decode($json['body'],true,512,JSON_THROW_ON_ERROR)===$report,'JSON exact report');
foreach(['=1+1','  +CMD','-1','@SUM(1)',"\u{FEFF}=1","\tX"] as $value) ck(mod_site_diagnostics_csv_cell($value)==="'".$value,'CSV formula neutralized');
$browserReport=array_replace($report,['snapshot'=>cms_diag_export_model($browserId,$browserSnapshot),'browser_translation'=>$projection]);
$browserCsv=mod_site_diagnostics_csv($browserReport);ck(str_contains($browserCsv,'browser_lab')&&str_contains($browserCsv,'field_url')&&str_contains($browserCsv,'browser_translation')&&str_contains($browserCsv,'browser_audit')&&!str_contains($browserCsv,'PRIVATE'),'browser CSV projection');
$runtimeReport=array_replace($report,['snapshot'=>cms_diag_export_model($runtime2Id,$runtime2Snapshot)]);
$runtimeCsv=mod_site_diagnostics_csv($runtimeReport);
ck(str_contains($runtimeCsv,'browser_csp')&&str_contains($runtimeCsv,'script-src-attr,enforce,2')&&!str_contains($runtimeCsv,'PRIVATE'),'directive CSV rows');
ck(cms_module_admin_download_result($json)===$json,'typed attachment');reject(fn()=>cms_module_admin_download_result(array_replace($json,['filename'=>"bad\r\n.json"])));reject(fn()=>cms_module_admin_download_result(array_replace($json,['content_type'=>'text/html'])));
$package=json_decode(file_get_contents($source.'/modules/sitemap/module.json'),true,32,JSON_THROW_ON_ERROR);
ck(cms_diag_exports_validate($package,$package['diagnostic_exports'])===['summary','observations'],'declared source operations');
$other=$package;$other['provides_operations']['summary']['result']['api_token']='string';reject(fn()=>cms_diag_exports_validate($other,['summary']));
$other=$package;$other['provides_operations']['summary']['access']='public';reject(fn()=>cms_diag_exports_validate($other,['summary']));
reject(fn()=>cms_diag_exports_validate($package,['foreign']));
ck(count(cms_diag_source_catalogue(['sitemap'=>$package]))===2&&cms_diag_source_catalogue([])===[],'core source discovery without mandatory package');
ck(cms_scheduler_system_definition('system.diagnostics.crawl')['module']==='site-diagnostics'&&cms_scheduler_system_definition('system.diagnostics.browser')['module']==='site-diagnostics','common scheduler registration');
echo "PASS: $n diagnostic URL, transport, report, checkpoint, source and export scenarios (mock transport; DOM ".(class_exists('DOMDocument')?'available':'unavailable').").\n";
