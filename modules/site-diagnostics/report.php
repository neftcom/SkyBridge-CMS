<?php
// This module composes reports from the kernel's existing evidence, never
// collects network data while exporting or copies another provider's journal.
require_once dirname(__DIR__,2).'/system/core/diagnostics/browser-translation.php';
require_once dirname(__DIR__,2).'/system/core/diagnostics/module-sources.php';
require_once dirname(__DIR__,2).'/system/core/output-format.php';
require_once __DIR__.'/feedback.php';
function mod_site_diagnostics_rows(array $crawl,string $state,string $kind,int $page,int $size=25): array {
    if(!in_array($state,['all','ok','warning','error','unavailable'],true)||!in_array($kind,['all','page','robots','sitemap','image','asset','link'],true)) throw new InvalidArgumentException('Invalid diagnostic result filter.');
    if($size<1) throw new InvalidArgumentException('Invalid report page size.');
    $rows=(static function()use($crawl,$state,$kind): iterable {
        foreach(['pages','links'] as $group) foreach($crawl[$group] as $index=>$row) {
            if(($state!=='all'&&$row['status']!==$state)||($kind!=='all'&&($row['kind']??null)!==$kind)) continue;
            yield ['row'=>$row,'ref'=>($group==='pages'?'p-':'l-').$index];
        }
    })();
    $total=0;$slice=cms_iterable_pages($rows,[['number'=>max(1,$page),'size'=>$size]],$total)[0];
    return ['items'=>array_column($slice['items'],'row'),'refs'=>array_column($slice['items'],'ref'),
        'number'=>$slice['number'],'pages'=>$slice['pages'],'total'=>$total];
}
function mod_site_diagnostics_selection(array $report,string $state,string $kind,int $page): array {
    $crawl=$report['snapshot']['facts']['site_crawl']['value']??null;
    if(!is_array($crawl)) throw new InvalidArgumentException('A crawl report is required for filtered export.');
    $pg=mod_site_diagnostics_rows($crawl,$state,$kind,$page);
    // Keep global counts explicitly marked as full-crawl coverage, but do
    // not imply the selected rows include all findings.
    $report['selection']=['state'=>$state,'kind'=>$kind,'page'=>$pg['number'],'pages'=>$pg['pages'],'matched'=>$pg['total'],'returned'=>count($pg['items']),'coverage'=>'selected-page'];
    $report['snapshot']['facts']['site_crawl']['value']['pages']=[];
    $report['snapshot']['facts']['site_crawl']['value']['links']=[];
    // A sitemap part may have been discovered in the links phase. Preserve
    // the actual immutable evidence group, not a guessed group from its kind.
    foreach($pg['items'] as $i=>$r) {
        $group=str_starts_with($pg['refs'][$i],'p-')?'pages':'links';
        $report['snapshot']['facts']['site_crawl']['value'][$group][]=$r;
    }
    $report['selection']['references']=$pg['refs'];
    foreach(['broken_links','unverified_links','duplicates'] as $key) $report['snapshot']['facts']['site_crawl']['value'][$key]=[];
    return $report;
}
function mod_site_diagnostics_history(string $origin,?string $kind=null): array {
    $ids=[];foreach(cms_diag_history_ids() as $id) {
        try {$r=cms_diag_snapshot($id);$kindOfSnapshot=cms_diag_snapshot_kind($r);
            if (($kind===null||$kind===$kindOfSnapshot)&&($kindOfSnapshot==='monitor'||cms_diag_snapshot_origin($r)===$origin)) $ids[]=$id;
        } catch(Throwable) {} // corrupted snapshot is not silently healthy
    }
    return $ids;
}
function mod_site_diagnostics_report(PDO $db,string $id,string $origin,int $number=1,int $size=25,?string $language=null): array {
    $r=cms_diag_snapshot($id);$isSite=cms_diag_snapshot_kind($r)!=='monitor';
    if ($isSite&&cms_diag_snapshot_origin($r)!==$origin) throw new DomainException('Snapshot origin mismatch.');
    $kernel=null;
    if (!$isSite) $kernel=cms_diag_export_model($id,$r);
    else foreach(cms_diag_history_ids('monitor') as $other) {
        try {$candidate=cms_diag_snapshot($other);if ($candidate['checked_at']>$r['checked_at']) continue;$kernel=cms_diag_export_model($other,$candidate);break;}catch(Throwable){}
    }
    try {$sources=cms_diag_module_observations($db,$origin,$number,$size);}
    catch(Throwable) {$sources=['origin'=>$origin,'read_at'=>time(),'requested_page'=>$number,'page_size'=>$size,'sources'=>[],'state'=>'unavailable'];}
    $result=['schema'=>'cms.site-diagnostics.report','version'=>1,'generated_at'=>time(),'origin'=>$origin,
        'snapshot'=>cms_diag_export_model($id,$r),'kernel_snapshot'=>$isSite?$kernel:null,'current_source_page'=>$sources];
    if(isset($r['facts']['site_browser'])) $result['browser_translation']=cms_diag_browser_translation_projection($r['facts']['site_browser']['value'],$language??cms_diag_language());
    return $result;
}
function mod_site_diagnostics_csv_cell($v): string {
    $s=$v===null?'':(is_bool($v)?($v?'true':'false'):(is_scalar($v)?(string)$v:json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)));
    // Prevent spreadsheet formula interpretation, including after whitespace.
    return preg_match('/^(?:[\t\r\n]|[\p{Z}\p{Cf}\s]*[=+@-])/u',$s)?"'".$s:$s;
}
function mod_site_diagnostics_csv(array $report): string {
    $fp=fopen('php://temp/maxmemory:1048576','w+b');if (!$fp) throw new RuntimeException('Cannot stage report.');
    $write=static function(array $row) use($fp): void {
        if (fputcsv($fp,array_map('mod_site_diagnostics_csv_cell',$row),',','"','',"\r\n")===false) throw new RuntimeException('Cannot write report.');
    };
    try {
        $write(['section','origin','observed_at_utc','subject','check','state','value']);
        $origin=$report['origin'];$snapshot=$report['snapshot'];$at=gmdate('c',$snapshot['checked_at']);
        $write(['report',$origin,gmdate('c',$report['generated_at']),$snapshot['snapshot'],'schema','',$report['schema'].'/'.$report['version']]);
        if(isset($report['selection'])) $write(['report',$origin,$at,$snapshot['snapshot'],'selection','selected-page',$report['selection']]);
        foreach([$snapshot,$report['kernel_snapshot']] as $s) if ($s!==null) {
            $write(['analysis',$origin,gmdate('c',$s['checked_at']),$s['snapshot'],'ai_summary',$s['ai_status'],$s['ai_summary']]);
            foreach($s['facts'] as $key=>$fact) {
            if (in_array($key,['site_crawl','site_browser'],true)) continue;
            $write(['kernel',$origin,gmdate('c',$s['checked_at']),$s['snapshot'],$key,$fact['status'],$fact['value']]);
        }}
        $crawl=$snapshot['facts']['site_crawl']['value']??null;
        if ($crawl!==null) {
            $write(['crawl',$origin,$at,$crawl['run_id'],'coverage',$crawl['outcome'],$crawl['coverage']]);
            foreach($crawl['resources']??[] as $key=>$value) $write(['resources',$origin,$at,$crawl['run_id'],$key,'',$value]);
            foreach(['pages','links'] as $group) foreach($crawl[$group] as $row) {
                $when=gmdate('c',$row['checked_at']);$detail=array_diff_key($row,array_fill_keys(['url','checked_at','status','html','document'],true));
                $write([$group,$origin,$when,$row['url'],'http',$row['status'],$detail]);
                foreach(['html','document'] as $k) if (is_array($row[$k])) foreach($row[$k] as $name=>$value) $write([$group,$origin,$when,$row['url'],$k.'.'.$name,'',$value]);
            }
            foreach($crawl['duplicates'] as $kind=>$groups) foreach($groups as $urls) $write(['duplicates',$origin,$at,$kind,'duplicate','warning',$urls]);
            foreach(['broken_links','unverified_links'] as $kind) foreach($crawl[$kind] as $row) $write([$kind,$origin,$at,$row['source'],$row['target'],$kind==='broken_links'?'error':'unavailable',array_diff_key($row,['source'=>true,'target'=>true])]);
            $write(['browser',$origin,$at,'','browser_measurement',$crawl['browser']['status'],$crawl['browser']['reason']]);
        }
        $browser=$snapshot['facts']['site_browser']['value']??null;
        if($browser!==null) {
            $when=gmdate('c',$browser['observed_at']);$url=$browser['url'];
            foreach(array_diff_key($browser,array_fill_keys(['lab','field_url','field_origin','security','security_directives','audits'],true)) as $key=>$value) $write(['browser',$origin,$when,$url,$key,'',$value]);
            foreach($browser['lab'] as $key=>$value) $write(['browser_lab',$origin,$when,$url,$key,'',$value]);
            foreach(['field_url','field_origin'] as $kind) {
                $field=$browser[$kind];if($field===null) {$write([$kind,$origin,$when,$url,'coverage','unavailable',null]);continue;}
                $write([$kind,$origin,$when,$kind==='field_origin'?$origin:$url,'coverage',$field['coverage'],'p75']);
                foreach($field['metrics'] as $key=>$value) $write([$kind,$origin,$when,$kind==='field_origin'?$origin:$url,$key,'',$value]);
            }
            foreach($browser['security'] as $key=>$value) $write(['browser_security',$origin,$when,$url,$key,'',$value]);
            if(($browser['source']??'')==='owner-imported-chromium') {
                $detail=cms_diag_browser_directive_counts($browser['security_directives']??null,$browser['security']??null);
                $write(['browser_csp',$origin,$when,$url,'coverage',$detail===null?'unavailable':'observed',null]);
                if($detail!==null) foreach($detail as $mode=>$counts) foreach($counts as $directive=>$n)
                    $write(['browser_csp',$origin,$when,$url,$directive,$mode,$n]);
            }
            foreach($browser['audits']??[] as $key=>$audit) $write(['browser_audit',$origin,$when,$url,$key,$audit['state'],$audit['score']]);
            $translated=$report['browser_translation']??null;
            if($translated!==null) {
                $write(['browser_translation',$origin,$when,$url,'language',$translated['state'],$translated['language']]);
                foreach($translated['text'] as $key=>$text) $write(['browser_translation',$origin,$when,$url,$key,$translated['state'],$text]);
            }
        }
        $sources=$report['current_source_page'];$read=gmdate('c',$sources['read_at']);
        if (!$sources['sources']) $write(['sources',$origin,$read,'','registered_sources',$sources['state']??'unavailable',null]);
        foreach($sources['sources'] as $source) {
            $subject=$source['source'].'.'.$source['name'];$data=$source['data'];
            if (!$source['paged']||!is_array($data)) {$write(['sources',$origin,$read,$subject,'summary',$source['state'],$data]);continue;}
            $write(['sources',$origin,$read,$subject,'coverage',$source['state'],array_diff_key($data,['items'=>true])]);
            foreach($data['items'] as $row) $write(['sources',$origin,is_int($row['completed_at']??null)?gmdate('c',$row['completed_at']):'', $subject,'observation',$row['execution_state']??'',$row]);
        }
        rewind($fp);$out=stream_get_contents($fp);if (!is_string($out)) throw new RuntimeException('Cannot read staged report.');return $out;
    } finally {fclose($fp);}
}
function mod_site_diagnostics_download(array $report,string $format): array {
    if (!in_array($format,['json','csv'],true)) throw new InvalidArgumentException('Invalid diagnostic report format.');
    return ['filename'=>'site-diagnostics-'.$report['snapshot']['snapshot'].'.'.$format,'content_type'=>$format==='json'?'application/json':'text/csv',
        'body'=>$format==='json'?json_encode($report,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT)."\n":mod_site_diagnostics_csv($report)];
}
