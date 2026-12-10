<?php
require_once __DIR__.'/database-policy.php';
require_once __DIR__.'/media-audit.php';
require_once __DIR__.'/browser-directives.php';
// Operational diagnostics: a closed vocabulary of measured facts. No raw
// request, log, exception, credential, hostname or filesystem path is sent.
function cms_diag_settings_format(array $raw): array {
    $v=$raw+['enabled'=>false,'ai'=>false,'nvd'=>false,'source'=>false,'backup'=>false,'interval'=>60,'db_optimize_load'=>0.0,'db_optimize_interval'=>1440,'db_full_interval'=>1440,'revision'=>''];
    if (array_diff(array_keys($v),['enabled','ai','nvd','source','backup','interval','db_optimize_load','db_optimize_interval','db_full_interval','revision'])
        ||!is_bool($v['enabled'])||!is_bool($v['ai'])||!is_bool($v['nvd'])||!is_bool($v['source'])||!is_bool($v['backup'])||!is_int($v['interval'])
        ||$v['interval']<1||$v['interval']>intdiv(PHP_INT_MAX,60)
        ||(!is_float($v['db_optimize_load'])&&!is_int($v['db_optimize_load']))||!is_finite((float)$v['db_optimize_load'])||$v['db_optimize_load']<0
        ||!is_int($v['db_optimize_interval'])||$v['db_optimize_interval']<1||$v['db_optimize_interval']>intdiv(PHP_INT_MAX,60)
        ||!is_int($v['db_full_interval'])||$v['db_full_interval']<0||$v['db_full_interval']>intdiv(PHP_INT_MAX,60)
        ||!is_string($v['revision'])||($v['revision']!==''&&!preg_match('/^[a-f0-9]{32}$/D',$v['revision'])))
        throw new RuntimeException('Invalid diagnostic settings.');
    $v['db_optimize_load']=(float)$v['db_optimize_load'];return $v;
}
function cms_diag_due(array $settings,?int $last,int $now): bool {
    return $settings['enabled']&&($last===null||$now<$last||$now-$last>=$settings['interval']*60);
}
function cms_diag_optimize_due(array $settings,?int $last,int $now): bool {
    return $settings['enabled']&&$settings['db_optimize_load']>0&&
        ($last===null||$now<$last||$now-$last>=$settings['db_optimize_interval']*60);
}
// IDs order observations by publication, including multiple checks in one
// second and a backwards wall-clock adjustment. checked_at remains the actual time.
function cms_diag_next_id(int $now,?string $latest): string {
    $prefix=gmdate('YmdHis',$now);
    if ($latest===null||strcmp($prefix,substr($latest,0,14))>0) return $prefix.'-'.str_repeat('0',16);
    $digits=substr($latest,15);$hex='0123456789abcdef';
    for ($i=15;$i>=0;--$i) {
        $n=strpos($hex,$digits[$i]);
        if ($n===false) throw new RuntimeException('Invalid diagnostic ID.');
        if ($n<15) {$digits[$i]=$hex[$n+1];return substr($latest,0,15).$digits;}
        $digits[$i]='0';
    }
    throw new RuntimeException('Diagnostic sequence exhausted; wait for the next timestamp.');
}
function cms_diag_log_counts(string $sample,bool $partial=false): array {
    if ($partial) {$line=strpos($sample,"\n");$sample=$line===false?'':substr($sample,$line+1);}
    $counts=['fatal'=>0,'warning'=>0,'notice'=>0,'deprecated'=>0];
    foreach(explode("\n",$sample) as $line) {
        if (preg_match('/PHP (?:Fatal error|Parse error):/i',$line)) ++$counts['fatal'];
        elseif (preg_match('/PHP Warning:/i',$line)) ++$counts['warning'];
        elseif (preg_match('/PHP Notice:/i',$line)) ++$counts['notice'];
        elseif (preg_match('/PHP Deprecated:/i',$line)) ++$counts['deprecated'];
    }
    return $counts;
}
// Report export uses the stored observation, not a new scan. Internal
// AI permission stamps and any future snapshot metadata are not exported.
function cms_diag_export_model(string $id,array $snapshot): array {
    if (!preg_match('/^[0-9]{14}-[a-f0-9]{16}$/D',$id)) throw new InvalidArgumentException('Invalid diagnostic snapshot.');
    return ['schema'=>'cms.diagnostic.report','version'=>1,'snapshot'=>$id]+
        array_intersect_key($snapshot,array_fill_keys(['checked_at','scope','facts','ai_status','ai_summary'],true));
}
function cms_diag_fact(string $status,$value=null): array {
    if (!in_array($status,['ok','warning','error','unavailable'],true)) throw new LogicException('Invalid diagnostic status.');
    return ['status'=>$status,'value'=>$value];
}
function cms_diag_version($value): ?string {
    return is_string($value)&&preg_match('/^\d+\.\d+\.\d+/D',$value,$m)?$m[0]:null;
}
// Explicit allowlist: no URLs, fingerprints, HTML, paths, headers or source/provider text.
function cms_diag_crawl_public($value): ?array {
    if(!is_array($value)) return null;
    $out=[];
    if(in_array($value['outcome']??null,['complete','cancelled','catalog-changed','origin-unavailable'],true)) $out['outcome']=$value['outcome'];
    foreach(['counts'=>['ok','warning','error','unavailable'],'coverage'=>['catalog_pages','pages_planned','pages_attempted','links_planned','links_attempted','html_parsed','link_references','omitted','unverified_links'],'resources'=>['targets','images','other_assets','image_sizes_known','image_sizes_unknown','responsive_source_candidates','responsive_sources_unverified','images_without_dimensions','broken']] as $group=>$keys) foreach($keys as $key) if(is_int($value[$group][$key]??null)&&$value[$group][$key]>=0) $out[$group][$key]=$value[$group][$key];
    if(is_bool($value['coverage']['complete']??null)) $out['coverage']['complete']=$value['coverage']['complete'];
    if(in_array($value['browser']['status']??null,['ok','warning','error','unavailable'],true)) $out['browser_status']=$value['browser']['status'];
    foreach(['broken_links','unverified_links'] as $key) if(is_array($value[$key]??null)) $out[$key]=count($value[$key]);
    return $out;
}
function cms_diag_browser_public($value): ?array {
    if(!is_array($value)) return null;
    $out=[];
    foreach(['lab','field_url','field_origin'] as $group) {
        $raw=$group==='lab'?($value[$group]??[]):($value[$group]['metrics']??[]);
        foreach(['lcp_ms','fcp_ms','cls','tbt_ms','inp_ms','speed_index_ms','performance_score','navigation_ttfb_ms','navigation_dom_ms','navigation_load_ms'] as $key) {
            $n=$raw[$key]??null;if((is_int($n)||is_float($n))&&is_finite((float)$n)&&$n>=0) $out[$group][$key]=$n;
        }
    }
    foreach(['csp_enforced_violations','csp_report_only_violations','trusted_types_violations','blocked_requests'] as $key) if(is_int($value['security'][$key]??null)&&$value['security'][$key]>=0) $out['security'][$key]=$value['security'][$key];
    if(is_bool($value['security']['csp_audit_passed']??null)) $out['security']['csp_audit_passed']=$value['security']['csp_audit_passed'];
    if(in_array($value['security']['inline_script']??null,['blocked-inline','allowed-inline','unavailable'],true)) $out['security']['inline_script']=$value['security']['inline_script'];
    $directives=cms_diag_browser_directive_counts($value['security_directives']??null,$value['security']??null);
    if($directives!==null) $out['security_directives']=$directives;
    foreach(['lab_coverage'=>['complete','partial'],'trusted_types'=>['blocked-string-sink','allowed-string-sink','api-unavailable','unavailable'],'webmcp'=>['api-present','api-absent','unavailable']] as $key=>$allowed) if(in_array($value[$key]??null,$allowed,true)) $out[$key]=$value[$key];
    return $out;
}
require_once __DIR__.'/ai-facts.php';

// Advisory input and model data share the same strict, fixed-field format.
function cms_diag_nvd_public($raw): array {
    $out=[];
    if (!is_array($raw)) return $out;
    foreach(['php','sqlite'] as $component) {
        $r=$raw[$component]??null;
        if (!is_array($r)||!in_array($r['state']??null,['complete','partial','unavailable'],true)) continue;
        $version=cms_diag_version($r['version']??null);
        $total=$r['total']??null;$ids=[];
        if (is_array($r['ids']??null)) foreach($r['ids'] as $id)
            if (is_string($id)&&preg_match('/^CVE-[0-9]{4}-[0-9]{4,}$/D',$id)) $ids[$id]=true;
        $state=$r['state'];$ids=array_keys($ids);sort($ids,SORT_STRING);
        if ($state==='unavailable') {$total=null;$ids=[];}
        elseif ($version===null||!is_int($total)||$total<0||($state==='complete'&&$total!==count($ids))
            ||($state==='partial'&&$total<=count($ids))) continue;
        $out[$component]=['state'=>$state,'version'=>$version,'total'=>$total,'ids'=>$ids];
    }
    return $out;
}
function cms_diag_nvd_url(string $component,string $version): string {
    if (!in_array($component,['php','sqlite'],true)||!preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D',$version))
        throw new InvalidArgumentException('Invalid NVD component.');
    $cpe='cpe:2.3:a:'.$component.':'.$component.':'.$version.':*:*:*:*:*:*:*';
    return 'https://services.nvd.nist.gov/rest/json/cves/2.0?cpeName='.rawurlencode($cpe).'&isVulnerable&resultsPerPage=50&startIndex=0';
}
function cms_diag_nvd_parse(array $v,string $version): array {
    $total=$v['totalResults']??null;$rows=$v['vulnerabilities']??null;$ids=[];
    if (($v['startIndex']??null)!==0||!is_int($total)||$total<0||!is_array($rows)||!array_is_list($rows)
        ||count($rows)!==min(50,$total))
        throw new RuntimeException('Invalid NVD response.');
    foreach($rows as $row) {
        $id=$row['cve']['id']??null;
        if (!is_string($id)||!preg_match('/^CVE-[0-9]{4}-[0-9]{4,}$/D',$id)||isset($ids[$id]))
            throw new RuntimeException('Invalid NVD CVE identifier.');
        $ids[$id]=true;
    }
    $ids=array_keys($ids);sort($ids,SORT_STRING);
    return ['state'=>$total>count($ids)?'partial':'complete','version'=>$version,'total'=>$total,'ids'=>$ids];
}

// Only counts leave the server; path lists stay local.
function cms_diag_source_counts($value): ?array {
    if (!is_array($value)||!is_int($value['checked']??null)||$value['checked']<0) return null;
    $out=['checked'=>$value['checked']];
    foreach(['changed','missing','unexpected','unreadable'] as $key) {
        if (!is_array($value[$key]??null)) return null;
        $out[$key]=count($value[$key]);
    }
    return $out;
}
function cms_diag_status_counts(array $facts): array {
    $counts=['ok'=>0,'warning'=>0,'error'=>0,'unavailable'=>0];
    foreach($facts as $row) {
        $status=is_array($row)?($row['status']??null):null;
        ++$counts[is_string($status)&&isset($counts[$status])?$status:'unavailable'];
    }
    return $counts;
}

function cms_diag_should_analyze(bool $manual,?array $last,string $scope,string $signature,string $stamp,string $language): bool {
    return $manual||!$last||$scope!==$last['scope']||$signature!==cms_diag_issue_signature($last['facts'])
        ||$stamp!==($last['ai_stamp']??null)||$language!==($last['ai_language']??null)
        ||!in_array($last['ai_status'],['ok','unchanged'],true);
}
