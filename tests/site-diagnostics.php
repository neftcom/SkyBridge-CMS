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
$r=cms_diag_document_facts(cms_diag_http_probe($o.'/robots.txt','GET',[],static fn()=>$reply(200,['type'=>'text/plain','body'=>"User-agent: *\nDisallow: /\nSitemap: https://example.test/sitemap.xml\n"])), 'robots',[],false);
ck($r['document']['sitemap_directives']===1&&$r['document']['blanket_disallow_candidate']&&$r['status']==='warning'&&!isset($r['body']),'robots evidence only');
$html='<html><head><title>Fixture title</title><meta name="description" content="Description"><link rel="canonical" href="'.$a.'"><script type="application/ld+json">{"@type":"WebPage"}</script></head><body><h1>Heading</h1><a href="'.$bad.'">Link</a><img src="/image.png"><a href="https://outside.test/a">External</a><a href="?token=SECRET">Skip</a></body></html>';
$r=cms_diag_document_facts(cms_diag_http_probe($a,'GET',[],static fn()=>$reply(200,['body'=>$html])), 'page',[],false);
if (class_exists('DOMDocument')) {
    ck($r['html']['title_count']===1&&$r['html']['canonical_matches']&&$r['html']['missing_alt']===1&&$r['html']['jsonld_invalid']===0,'real DOM HTML facts');
    ck(isset($r['html']['links'][$bad])&&!isset($r['html']['links'][$ext])&&$r['html']['skipped_reasons']['unknown_query']===1,'safe discovered targets');
    $xml='<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>'.$a.'</loc></url></urlset>';
    $xmlResult=cms_diag_document_facts(cms_diag_http_probe($o.'/sitemap.xml','GET',[],static fn()=>$reply(200,['body'=>$xml,'type'=>'application/xml'])),'sitemap',[],false);
    ck($xmlResult['document']['xml']===true&&$xmlResult['document']['entries']===1,'real XML parser');
} else ck($r['status']==='unavailable'&&$r['reason']==='html-parser-unavailable','missing parser not a healthy check');
ck(!str_contains(json_encode($r),'SECRET'),'no raw body or unknown query saved');
// Exercise the exact production step on a durable, already validated plan.
$lock=cms_diag_lock();$p=cms_diag_crawl_profile($o);ck($p['interval']===0&&$p['run']===null,'opt-in default');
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
ck(!isset($v['pages'][0]['html']['links'])&&$v['browser']['status']==='unavailable','no copied success links or fake browser metrics');
// Simulate failure after immutable publish but before clearing the checkpoint.
$id=cms_diag_next_id(time(),null);$p['run']['snapshot']=$id;$p['run']['phase']='finish';cms_diag_crawl_save($p);
$snapshot=['schema'=>1,'checked_at'=>time(),'scope'=>'cli','facts'=>['site_crawl'=>$fact],'ai_status'=>'disabled','ai_summary'=>null];cms_diag_publish_snapshot($id,$snapshot);
$p=cms_diag_crawl_finish($p);ck($p['run']===null&&$p['last_snapshot']===$id&&!is_dir($dir)&&cms_diag_history_ids()===[$id],'finish recovery does not duplicate report');
ck(cms_diag_latest_monitor_id()===null&&cms_diag_history_ids('crawl')===[$id],'monitor and crawl history separated');
reject(fn()=>cms_diag_publish_snapshot($id,$snapshot));
ck(mod_site_diagnostics_history($o,'crawl')===[$id]&&mod_site_diagnostics_history('https://other.test','crawl')===[]&&mod_site_diagnostics_history($o,'monitor')===[],'crawl history scoped to origin and type');
ck(!cms_diag_crawl_due($p,time()),'automatic scans disabled');$p['interval']=60;$p['last_finished']=time()-3600;ck(cms_diag_crawl_due($p,time()),'periodic scan due');
fclose($lock);
$report=['schema'=>'cms.site-diagnostics.report','version'=>1,'origin'=>$o,'generated_at'=>time(),'snapshot'=>cms_diag_export_model($id,$snapshot),'kernel_snapshot'=>null,'current_source_page'=>['read_at'=>time(),'sources'=>[],'state'=>'unavailable']];
$csv=mod_site_diagnostics_download($report,'csv');$json=mod_site_diagnostics_download($report,'json');
ck(str_contains($csv['body'],'broken_links')&&str_contains($csv['body'],'no-browser-measurement')&&str_contains($csv['body'],'registered_sources'),'CSV includes coverage and unavailable evidence');
ck(json_decode($json['body'],true,512,JSON_THROW_ON_ERROR)===$report,'JSON exact report');
foreach(['=1+1','  +CMD','-1','@SUM(1)',"\u{FEFF}=1","\tX"] as $value) ck(mod_site_diagnostics_csv_cell($value)==="'".$value,'CSV formula neutralized');
ck(cms_module_admin_download_result($json)===$json,'typed attachment');reject(fn()=>cms_module_admin_download_result(array_replace($json,['filename'=>"bad\r\n.json"])));reject(fn()=>cms_module_admin_download_result(array_replace($json,['content_type'=>'text/html'])));
$package=json_decode(file_get_contents($source.'/modules/sitemap/module.json'),true,32,JSON_THROW_ON_ERROR);
ck(cms_diag_exports_validate($package,$package['diagnostic_exports'])===['summary','observations'],'declared source operations');
$other=$package;$other['provides_operations']['summary']['result']['api_token']='string';reject(fn()=>cms_diag_exports_validate($other,['summary']));
$other=$package;$other['provides_operations']['summary']['access']='public';reject(fn()=>cms_diag_exports_validate($other,['summary']));
reject(fn()=>cms_diag_exports_validate($package,['foreign']));
ck(count(cms_diag_source_catalogue(['sitemap'=>$package]))===2&&cms_diag_source_catalogue([])===[],'core source discovery without mandatory package');
ck(cms_scheduler_system_definition('system.diagnostics.crawl')['module']==='site-diagnostics','common scheduler registration');
echo "PASS: $n diagnostic URL, transport, report, checkpoint, source and export scenarios (mock transport; DOM ".(class_exists('DOMDocument')?'available':'unavailable').").\n";
