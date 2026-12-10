<?php
// Owner-imported measurements, not attested by CMS. No browser process, HTTP,
// raw Lighthouse report, screenshots, traces, audit text or secrets stored.
require_once __DIR__.'/monitor.php';
require_once __DIR__.'/http.php';

function cms_diag_browser_number($value,float $max): ?float {
    return (is_int($value)||is_float($value))&&is_finite((float)$value)&&$value>=0&&$value<=$max ? (float)$value : null;
}
function cms_diag_browser_time($value,int $now): int {
    if(!is_string($value)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?Z$/D',$value)) throw new InvalidArgumentException('Invalid browser observation time.');
    $dt=new DateTimeImmutable($value);$errors=DateTimeImmutable::getLastErrors();
    if($errors!==false&&($errors['warning_count']||$errors['error_count'])) throw new InvalidArgumentException('Invalid browser observation time.');
    $at=$dt->getTimestamp();
    if($at<1||$at>$now+60) throw new InvalidArgumentException('Future browser observation.');
    return $at;
}
function cms_diag_browser_field($raw,string $expected,bool $origin): ?array {
    if(!is_array($raw)||!is_string($raw['id']??null)||!is_array($raw['metrics']??null)) return null;
    if($raw['id']!==$expected&&(!$origin||$raw['id']!==$expected.'/')) return null;
    $out=[];
    foreach(['LARGEST_CONTENTFUL_PAINT_MS'=>['lcp_ms',1,600000],
        'INTERACTION_TO_NEXT_PAINT'=>['inp_ms',1,600000],
        'CUMULATIVE_LAYOUT_SHIFT_SCORE'=>['cls',100,10000]] as $key=>[$name,$divisor,$limit]) {
        $p=cms_diag_browser_number($raw['metrics'][$key]['percentile']??null,$limit);
        if($p!==null) $out[$name]=$p/$divisor;
    }
    return $out?['scope'=>$origin?'origin':'url','percentile'=>75,'metrics'=>$out,'coverage'=>count($out)===3?'complete':'partial']:null;
}
// Known Lighthouse audit IDs with canonical CMS-owned, public text. Do not
// copy arbitrary title/description/details strings supplied by a report.
function cms_diag_browser_audit_catalog(): array {
    return [
        'csp-xss'=>'Content Security Policy assessment; this audit does not prove browser enforcement.',
        'render-blocking-resources'=>'Resources that delay the initial rendering of the page.',
        'render-blocking-insight'=>'Requests that block initial rendering.',
        'unused-javascript'=>'JavaScript delivered but not used during the measured navigation.',
        'unused-css-rules'=>'CSS rules not used during the measured navigation.',
        'uses-responsive-images'=>'Image sizes relative to the rendered dimensions.',
        'image-delivery-insight'=>'Potential improvements to image delivery.',
        'image-size-responsive'=>'Image intrinsic size relative to display size.',
        'modern-image-formats'=>'Potential savings from modern image formats.',
        'document-title'=>'Presence of a document title.',
        'meta-description'=>'Presence of a meta description.',
        'is-crawlable'=>'Potential restrictions on search engine crawling.',
        'image-alt'=>'Alternative text for images.',
        'link-text'=>'Descriptive text for links.',
        'errors-in-console'=>'Browser console errors observed during the audit.',
        'uses-https'=>'Use of HTTPS for page resources.',
        'network-dependency-tree-insight'=>'Dependencies in the network request chain.'
    ];
}
function cms_diag_browser_audit_facts(array $audits): array {
    $out=[];
    foreach(cms_diag_browser_audit_catalog() as $key=>$unused) {
        $row=$audits[$key]??null;
        if(!is_array($row)) continue;
        $mode=$row['scoreDisplayMode']??null;
        $score=cms_diag_browser_number($row['score']??null,1);
        $state=match($mode) {
            'notApplicable'=>'not-applicable','manual'=>'manual','error'=>'unavailable','informative'=>'informative',
            'binary','numeric'=>$score===null?'unavailable':($score>=0.9?'ok':'warning'),
            default=>'unavailable'
        };
        $out[$key]=['state'=>$state,'score'=>in_array($mode,['numeric','binary'],true)?$score:null];
    }
    return $out;
}
function cms_diag_browser_lighthouse(array $raw,string $crawlId,array $crawl,int $now): array {
    $lhr=$raw['lighthouseResult']??$raw;
    if(!is_array($lhr)||!empty($lhr['runtimeError'])) throw new InvalidArgumentException('Lighthouse run failed.');
    $origin=$crawl['origin']??null;$url=$lhr['requestedUrl']??null;$final=$lhr['finalDisplayedUrl']??$lhr['finalUrl']??null;
    if(!is_string($origin)||!is_string($url)||!is_string($final)||cms_diag_url($url,$origin,true)!==$url||cms_diag_url($final,$origin,true)!==$final||
       cms_security_origin($url,true)!==$origin||cms_security_origin($final,true)!==$origin) throw new InvalidArgumentException('Browser origin mismatch.');
    // Only public pages in the selected crawl, not arbitrary supplied URLs.
    $known=[];foreach($crawl['pages'] as $row) if(($row['kind']??null)==='page') $known[$row['url']]=true;
    if(!isset($known[$url],$known[$final])) throw new InvalidArgumentException('Browser page is outside the crawl evidence.');
    $version=cms_diag_version($lhr['lighthouseVersion']??null);$device=$lhr['configSettings']['formFactor']??null;
    if($version===null||!in_array($device,['mobile','desktop'],true)||!is_array($lhr['audits']??null)) throw new InvalidArgumentException('Invalid Lighthouse report.');
    $at=cms_diag_browser_time($lhr['fetchTime']??null,$now);$lab=[];
    foreach(['largest-contentful-paint'=>['lcp_ms','millisecond',600000],
        'first-contentful-paint'=>['fcp_ms','millisecond',600000],
        'total-blocking-time'=>['tbt_ms','millisecond',600000],
        'speed-index'=>['speed_index_ms','millisecond',600000],
        'cumulative-layout-shift'=>['cls','unitless',100]] as $key=>[$name,$unit,$limit]) {
        $audit=$lhr['audits'][$key]??null;
        if(!is_array($audit)||($audit['numericUnit']??null)!==$unit||!in_array($audit['scoreDisplayMode']??null,['numeric','binary'],true)) continue;
        $n=cms_diag_browser_number($audit['numericValue']??null,$limit);
        if($n!==null) $lab[$name]=$n;
    }
    $score=cms_diag_browser_number($lhr['categories']['performance']['score']??null,1);
    if($score!==null) $lab['performance_score']=$score;
    if(!$lab) throw new InvalidArgumentException('No usable Lighthouse metrics.');
    $security=[];$csp=$lhr['audits']['csp-xss']??null;
    if(is_array($csp)&&($csp['scoreDisplayMode']??null)==='binary'&&in_array($csp['score']??null,[0,0.0,1,1.0],true))
        $security['csp_audit_passed']=(float)$csp['score']===1.0;
    $value=['version'=>1,'source'=>'owner-imported-lighthouse','origin'=>$origin,'crawl_snapshot'=>$crawlId,'url'=>$url,'final_url'=>$final,
        'observed_at'=>$at,'device'=>$device,'lighthouse_version'=>$version,'lab'=>$lab,'lab_coverage'=>isset($lab['lcp_ms'],$lab['cls'],$lab['tbt_ms'])?'complete':'partial',
        'field_url'=>cms_diag_browser_field($raw['loadingExperience']??null,$url,false),'field_origin'=>cms_diag_browser_field($raw['originLoadingExperience']??null,$origin,true),
        'security'=>$security,'audits'=>cms_diag_browser_audit_facts($lhr['audits']),'trusted_types'=>'unavailable','webmcp'=>'unavailable'];
    $bad=($security['csp_audit_passed']??null)===false;
    foreach($value['audits'] as $audit) if($audit['state']==='warning') $bad=true;
    foreach([$lab,$value['field_url']['metrics']??[],$value['field_origin']['metrics']??[]] as $metrics)
        $bad=$bad||($metrics['lcp_ms']??0)>2500||($metrics['cls']??0)>0.1||($metrics['inp_ms']??0)>200;
    return cms_diag_fact($bad?'warning':($value['lab_coverage']==='complete'?'ok':'unavailable'),$value);
}
// A separately collected Chromium runtime observation. The source is not
// an attestation; retain only a bounded typed projection of the probe.
function cms_diag_browser_runtime(array $raw,string $crawlId,array $crawl,int $now): array {
    $origin=$crawl['origin'];$url=$raw['url']??null;$final=$raw['final_url']??null;
    $device=$raw['device']??null;$version=cms_diag_version($raw['browser_version']??null);
    $schema=$raw['schema']??null;
    if(!in_array($schema,['cms.browser.runtime/1','cms.browser.runtime/2'],true)||!is_string($url)||!is_string($final)||
        cms_diag_url($url,$origin)!==$url||cms_diag_url($final,$origin)!==$final||
        cms_security_origin($url,true)!==$origin||cms_security_origin($final,true)!==$origin||
        !in_array($device,['mobile','desktop'],true)||$version===null)
        throw new InvalidArgumentException('Invalid browser runtime observation.');
    $known=[];foreach($crawl['pages'] as $row) if(($row['kind']??null)==='page') $known[$row['url']]=true;
    if(!isset($known[$url],$known[$final])) throw new InvalidArgumentException('Browser page is outside the crawl evidence.');
    $at=cms_diag_browser_time($raw['observed_at']??null,$now);$runtime=$raw['runtime']??null;
    if(!is_array($runtime)) throw new InvalidArgumentException('Missing runtime evidence.');
    $tt=$runtime['trusted_types']??null;$csp=$runtime['inline_script']??null;$webmcp=$runtime['webmcp']??null;
    if(!in_array($tt,['blocked-string-sink','allowed-string-sink','api-unavailable','unavailable'],true)||
        !in_array($csp,['blocked-inline','allowed-inline','unavailable'],true)||
        !in_array($webmcp,['api-present','api-absent','unavailable'],true)) throw new InvalidArgumentException('Invalid runtime evidence.');
    $security=['inline_script'=>$csp];
    foreach(['csp_enforced_violations','csp_report_only_violations','trusted_types_violations','blocked_requests'] as $key) {
        $n=$runtime[$key]??null;
        if(!is_int($n)||$n<0) throw new InvalidArgumentException('Invalid runtime counter.');
        $security[$key]=$n;
    }
    $detail=null;
    if ($schema==='cms.browser.runtime/2') {
        $detail=cms_diag_browser_directive_counts($runtime['security_directives']??null,$security);
        if ($detail===null) throw new InvalidArgumentException('Invalid directive-level runtime evidence.');
    }
    $lab=[];
    foreach(['navigation_ttfb_ms','navigation_dom_ms','navigation_load_ms'] as $key) {
        $value=cms_diag_browser_number($runtime[$key]??null,600000);
        if($value!==null) $lab[$key]=$value;
    }
    $bad=$tt==='allowed-string-sink'||$csp==='allowed-inline'||$security['csp_enforced_violations']>0||$security['csp_report_only_violations']>0;
    $status=$bad?'warning':($tt==='blocked-string-sink'&&$csp==='blocked-inline'?'ok':'unavailable');
    return cms_diag_fact($status,['version'=>1,'source'=>'owner-imported-chromium','origin'=>$origin,'crawl_snapshot'=>$crawlId,
        'url'=>$url,'final_url'=>$final,'observed_at'=>$at,'device'=>$device,'lighthouse_version'=>null,'browser_version'=>$version,
        'lab'=>$lab,'lab_coverage'=>'partial','field_url'=>null,'field_origin'=>null,'security'=>$security,'audits'=>[],
        'trusted_types'=>$tt,'webmcp'=>$webmcp]+($detail===null?[]:['security_directives'=>$detail]));
}
// Independent immutable snapshot; the original crawl is never rewritten.
function cms_diag_browser_store(array $fact,?string $attempt=null): string {
    $digest=hash('sha256',json_encode($fact,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));
    if($attempt===null) foreach(cms_diag_history_ids('browser') as $id) {
        $saved=cms_diag_snapshot($id);
        if(($saved['browser_digest']??null)===$digest) return $id;
    }
    $id=cms_diag_next_id(time(),cms_diag_latest_id());
    $r=['schema'=>1,'checked_at'=>$fact['value']['observed_at'],'scope'=>'cli','facts'=>['site_browser'=>$fact],
        'ai_status'=>'disabled','ai_summary'=>null,'browser_digest'=>$digest];
    if($attempt!==null) $r['browser_attempt']=$attempt;
    else try {cms_diag_analyze($r,cms_diag_settings(),null,true);}catch(Throwable){$r['ai_status']='failed';$r['ai_summary']=null;}
    cms_diag_publish_snapshot($id,$r);return $id;
}
function cms_diag_browser_import(string $crawlId,array $raw): string {
    if(PHP_SAPI!=='cli') throw new DomainException('CLI owner import required.');
    $lock=cms_diag_lock();
    try {
        $snapshot=cms_diag_snapshot($crawlId);$crawl=$snapshot['facts']['site_crawl']['value']??null;
        if(!is_array($crawl)) throw new InvalidArgumentException('A crawl snapshot is required.');
        $now=time();$fact=in_array($raw['schema']??null,['cms.browser.runtime/1','cms.browser.runtime/2'],true)?cms_diag_browser_runtime($raw,$crawlId,$crawl,$now):cms_diag_browser_lighthouse($raw,$crawlId,$crawl,$now);
        return cms_diag_browser_store($fact);
    } finally {fclose($lock);}
}
