<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/site-diagnostics/feedback.php';
$n=0;function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function denied(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){ck(true,'rejected');return;}throw new LogicException('Invalid feedback accepted.');}
$id='20261207000000-0000000000000000';$origin='https://private-fixture.test';$secret='PRIVATE-FIXTURE-SECRET';
$page=['kind'=>'page','status'=>'warning','checked_at'=>123,'url'=>$origin.'/page?token='.$secret,'final_url'=>$origin.'/redirect',
    'http'=>200,'tls'=>true,'reason'=>'response','elapsed_ms'=>12,'body'=>$secret,'type'=>$secret,
    'headers'=>['robots_noindex'=>true,'cookie'=>$secret,'csp_present'=>true,'trusted_types_declared'=>false,'trusted_types_report_only'=>true,'hsts_present'=>$secret],
    'html'=>['title_count'=>0,'title'=>['length'=>0,'hash'=>$secret],'description_count'=>1,'description'=>['length'=>12,'hash'=>$secret],
        'canonical_matches'=>false,'noindex'=>false,'missing_alt'=>2,'jsonld_invalid'=>1,'base_unverified'=>true,'links'=>[$secret],
        'body'=>['length'=>12,'hash'=>$secret],'hreflang_invalid'=>$secret,'skipped_links'=>-5],
    'document'=>['root'=>$secret],'raw'=>$secret];
$link=['kind'=>'link','status'=>'unavailable','checked_at'=>124,'url'=>$origin.'/link','http'=>429,'reason'=>'access-or-rate','tls'=>true];
$robots=['kind'=>'robots','status'=>'warning','checked_at'=>125,'url'=>$origin.'/robots.txt','http'=>200,'reason'=>'response',
    'document'=>['sitemap_directives'=>2,'blanket_disallow_candidate'=>true,'parts'=>[$secret]]];
$map=['kind'=>'sitemap','status'=>'error','checked_at'=>126,'http'=>200,'reason'=>'response','document'=>['xml'=>false,'root'=>'urlset','entries'=>3,'invalid_locations'=>2,'parts'=>[$secret]]];
$healthy=array_replace($page,['status'=>'ok']);$image=['kind'=>'image','status'=>'warning','checked_at'=>127,'http'=>200,'reason'=>'image-type-mismatch','document'=>['image_mime'=>false,'declared_size_bytes'=>12]];
$snapshot=['schema'=>1,'scope'=>$secret,'checked_at'=>128,'ai_summary'=>$secret,'facts'=>['site_crawl'=>['status'=>'warning','value'=>[
    'origin'=>$origin,'scope'=>$secret,'outcome'=>'catalog-changed','coverage'=>['complete'=>false,'omitted'=>10],
    'pages'=>[$page,$healthy,$robots,$map],'links'=>[$link,$image],'duplicates'=>[$secret],'broken_links'=>[$secret]]],
    'other'=>['value'=>$secret]]];
$body=mod_site_diagnostics_feedback_body($id,$origin,$snapshot,['p-0','l-0']);
$packet=json_decode($body,true,32,JSON_THROW_ON_ERROR);$f=$packet['findings'];
ck($packet['schema']==='cms.site-diagnostics.feedback'&&$packet['snapshot']===$id&&$packet['observed_at']===128,'snapshot identity');
ck($packet['coverage']==='selected-findings'&&$packet['crawl_complete']===false&&$packet['crawl_outcome']==='catalog-changed','honest partial coverage');
ck(count($f)===2&&array_column($f,'reference')===['p-0','l-0'],'only selected immutable rows');
ck(!str_contains($body,$secret)&&!str_contains($body,$origin)&&!str_contains($body,'https://')&&!str_contains($body,'ai_summary'),'no raw text, origins, URLs, hashes or AI output');
ck($f[0]['html']['title_length']===0&&$f[0]['html']['missing_alt']===2&&!isset($f[0]['html']['hreflang_invalid'],$f[0]['html']['skipped_links']),'typed count allowlist');
ck($f[0]['headers']===['csp_present'=>true,'trusted_types_declared'=>false,'trusted_types_report_only'=>true,'robots_noindex'=>true]&&$f[0]['document']===[],'typed header and kind-specific facts');
ck($f[0]['next_checks']===['review-page-metadata','verify-indexing-directives','review-structured-data-and-language-links','review-image-markup','verify-base-address'],'concrete review checks without duplicates');
ck($f[1]['state']==='unavailable'&&$f[1]['measurement']['http']===429&&in_array('repeat-or-complete-measurement',$f[1]['next_checks'],true)&&in_array('review-access-and-rate-policy',$f[1]['next_checks'],true),'unavailable is not a confirmed failure');
$doc=json_decode(mod_site_diagnostics_feedback_body($id,$origin,$snapshot,['p-2','p-3','l-1']),true,32,JSON_THROW_ON_ERROR)['findings'];
ck($doc[0]['document']===['sitemap_directives'=>2,'blanket_disallow_candidate'=>true]&&in_array('review-robots-policy',$doc[0]['next_checks'],true),'robots projection');
ck($doc[1]['document']===['entries'=>3,'invalid_locations'=>2,'xml'=>false,'root'=>'urlset']&&in_array('validate-sitemap-document',$doc[1]['next_checks'],true),'sitemap projection without part URLs');
ck($doc[2]['document']===['declared_size_bytes'=>12,'image_mime'=>false]&&in_array('verify-image-response',$doc[2]['next_checks'],true),'image projection');
$unknown=mod_site_diagnostics_feedback_finding(array_replace($link,['http'=>999,'reason'=>$secret]),'l-0','links');
ck($unknown['measurement']['http']===null&&$unknown['measurement']['reason']===null,'unknown measurement not fabricated');
$tls=mod_site_diagnostics_feedback_finding(array_replace($link,['status'=>'error','reason'=>'tls','tls'=>false,'http'=>null]),'l-0','links');
ck(in_array('verify-tls-chain',$tls['next_checks'],true),'TLS verification suggestion');
foreach([null,[],['p-0','p-0'],['p-00'],['p--1'],['x-0'],[0],['p-99999999999999999999999999'],['p-0'=>true],array_fill(0,26,'p-0')] as $bad) denied(fn()=>mod_site_diagnostics_feedback_refs($bad));
foreach([['p-1'],['p-99'],['l-2']] as $bad) denied(fn()=>mod_site_diagnostics_feedback_body($id,$origin,$snapshot,$bad));
denied(fn()=>mod_site_diagnostics_feedback_body('bad',$origin,$snapshot,['p-0']));
denied(fn()=>mod_site_diagnostics_feedback_body($id,'https://other.test',$snapshot,['p-0']));
denied(fn()=>mod_site_diagnostics_feedback_body($id,$origin,['checked_at'=>1,'facts'=>[]],['p-0']));
denied(fn()=>mod_site_diagnostics_feedback_finding($page,'l-0','links'));
ck($body===mod_site_diagnostics_feedback_body($id,$origin,$snapshot,['p-0','l-0']),'stable preview bytes');
$hash=hash('sha256',$body);$download=mod_site_diagnostics_feedback_download($id,$body,$hash);
ck($download===['filename'=>'site-diagnostics-feedback-'.$id.'.json','content_type'=>'application/json','body'=>$body],'exact reviewed attachment');
foreach([null,str_repeat('0',64),strtoupper($hash)] as $digest) denied(fn()=>mod_site_diagnostics_feedback_download($id,$body,$digest));
denied(fn()=>mod_site_diagnostics_feedback_download($id,$body.' ',$hash));
echo "PASS: $n selected diagnostic feedback, redaction, evidence and exact preview checks.\n";
